<?php

use App\Models\TournamentRegistration;
use App\Models\TournamentSlot;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Configura cupos sin horarios y sus columnas para probar el flujo real de persistencia. */
function registrationCapacityFixture(?int $limit, bool $mayExceed = false): \App\Models\Tournament
{
    Schema::table('tournaments', function (Blueprint $table): void {
        $table->unsignedInteger('registration_capacity')->nullable();
        $table->boolean('registration_selects_slot')->default(false);
        $table->boolean('is_payment_enabled')->default(false);
    });
    Schema::table('tournament_registrations', function (Blueprint $table): void {
        $table->boolean('is_waitlisted')->default(false);
        $table->string('payment_status')->nullable();
    });
    DB::table('tournaments')->where('id', 1)->update(['registration_capacity' => $limit]);
    $policy = Mockery::mock(\App\Services\TournamentRegistrationCapacity::class)->makePartial();
    $policy->shouldReceive('mayExceed')->andReturn($mayExceed);
    app()->instance(\App\Services\TournamentRegistrationCapacity::class, $policy);

    return \App\Models\Tournament::findOrFail(1);
}

it('approves unlimited unpaid registrations without selecting a time', function () {
    $tournament = registrationCapacityFixture(null);
    foreach ([1, 2, 3] as $playerId) {
        $registration = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'player_ids' => [$playerId]]);
        expect($registration->status)->toBe('aprobado')->and($registration->fresh()->is_waitlisted)->toBeFalse();
    }
    expect($tournament->registrationDefaultStatus(null))->toBe('aprobado');
});

it('blocks unprivileged overflow even when the submitted status is approved', function () {
    $tournament = registrationCapacityFixture(1);
    TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'player_ids' => [1]]);
    expect($tournament->registrationDefaultStatus(null))->toBe('pendiente');
    expect(fn () => TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'player_ids' => [2], 'status' => 'aprobado']))
        ->toThrow(ValidationException::class);
    expect(TournamentRegistration::count())->toBe(1);
});

it('keeps authorized overflow pending and does not reserve capacity for the waiting list', function () {
    $tournament = registrationCapacityFixture(1, true);
    $first = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'player_ids' => [1]]);
    $waiting = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'player_ids' => [2], 'status' => 'aprobado']);
    expect($waiting->status)->toBe('pendiente')->and($waiting->fresh()->is_waitlisted)->toBeTrue();
    $first->update(['status' => 'rechazado']);
    expect($tournament->registrationDefaultStatus(null))->toBe('aprobado');
    $waiting->update(['status' => 'aprobado']);
    expect($waiting->fresh()->status)->toBe('aprobado')->and($waiting->is_waitlisted)->toBeFalse();
});

it('reserves a place while awaiting payment and approves only after payment is credited', function () {
    $tournament = registrationCapacityFixture(1, true);
    DB::table('tournaments')->where('id', $tournament->id)->update(['is_payment_enabled' => true]);
    $registration = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'player_ids' => [1], 'status' => 'aprobado']);
    expect($registration->status)->toBe('pendiente')->and($registration->fresh()->is_waitlisted)->toBeFalse();
    $waiting = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'player_ids' => [2]]);
    expect($waiting->is_waitlisted)->toBeTrue();
    $registration->update(['payment_status' => 'paid', 'status' => 'aprobado']);
    expect($registration->fresh()->status)->toBe('aprobado');
    $waiting->update(['payment_status' => 'paid', 'status' => 'aprobado']);
    expect($waiting->fresh()->status)->toBe('pendiente');
});

it('requires the overflow permission in the discipline of the selected tournament', function () {
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->shouldReceive('canGloballyOrForDiscipline')->with('RegisterBeyondCapacityTournament', 7)->once()->andReturn(false);
    $tournament = (new \App\Models\Tournament)->forceFill(['discipline_id' => 7]);
    expect((new \App\Services\TournamentRegistrationCapacity)->mayExceed($tournament, $user))->toBeFalse();
});

beforeEach(function () {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
    $payments = Mockery::mock(\App\Services\BankTransferService::class);
    $payments->shouldReceive('createTournamentRegistrationOrder')->andReturnNull();
    app()->instance(\App\Services\BankTransferService::class, $payments);
    foreach (['tournament_registration_participants', 'tournament_registrations', 'tournament_slots', 'tournament_modalities', 'discipline_modalities', 'tournaments', 'tournament_types', 'general_rankings', 'players', 'categories'] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('categories', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code');
    });
    Schema::create('players', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('category_id');
        $table->string('first_name');
        $table->string('last_name');
        $table->boolean('is_enabled_to_compete')->default(true);
    });
    Schema::create('general_rankings', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('player_id');
        $table->string('category');
    });
    Schema::create('tournament_types', fn (Blueprint $table) => $table->id());
    Schema::create('tournaments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('tournament_type_id');
        $table->json('categories');
    });
    Schema::create('discipline_modalities', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->unsignedSmallInteger('players_per_registration')->default(1);
    });
    Schema::create('tournament_modalities', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('tournament_id');
        $table->foreignId('discipline_modality_id');
        $table->json('categories');
        $table->timestamps();
    });
    Schema::create('tournament_slots', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('tournament_id');
        $table->foreignId('tournament_modality_id');
        $table->unsignedInteger('max_players')->nullable();
        $table->timestamps();
    });
    Schema::create('tournament_registrations', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('tournament_id');
        $table->foreignId('tournament_modality_id');
        $table->foreignId('tournament_slot_id')->nullable();
        $table->foreignId('player_id');
        $table->foreignId('partner_player_id')->nullable();
        $table->json('player_ids')->nullable();
        $table->string('status')->default('pendiente');
        $table->decimal('points', 8, 2)->nullable();
        $table->timestamps();
    });
    Schema::create('tournament_registration_participants', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('tournament_registration_id');
        $table->foreignId('player_id');
        $table->unsignedSmallInteger('position');
        $table->timestamps();
    });

    DB::table('categories')->insert(['id' => 1, 'name' => 'Tercera', 'code' => 'T']);
    DB::table('players')->insert([
        ['id' => 1, 'category_id' => 1, 'first_name' => 'Ana', 'last_name' => 'Uno', 'is_enabled_to_compete' => true],
        ['id' => 2, 'category_id' => 1, 'first_name' => 'Beto', 'last_name' => 'Dos', 'is_enabled_to_compete' => true],
        ['id' => 3, 'category_id' => 1, 'first_name' => 'Carla', 'last_name' => 'Tres', 'is_enabled_to_compete' => true],
    ]);
    DB::table('tournament_types')->insert(['id' => 1]);
    DB::table('tournaments')->insert(['id' => 1, 'tournament_type_id' => 1, 'categories' => json_encode([1])]);
    DB::table('discipline_modalities')->insert([
        ['id' => 1, 'name' => 'Parejas', 'players_per_registration' => 2],
        ['id' => 2, 'name' => 'Bola 9', 'players_per_registration' => 1],
    ]);
    DB::table('tournament_modalities')->insert([
        ['id' => 1, 'tournament_id' => 1, 'discipline_modality_id' => 1, 'categories' => json_encode([1]), 'created_at' => now(), 'updated_at' => now()],
        ['id' => 2, 'tournament_id' => 1, 'discipline_modality_id' => 2, 'categories' => json_encode([1]), 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('tournament_slots')->insert(['id' => 1, 'tournament_id' => 1, 'tournament_modality_id' => 1, 'max_players' => 4, 'created_at' => now(), 'updated_at' => now()]);
});

function teamCompetitionFixture(int $count = 6): array
{
    (require database_path('migrations/2026_12_06_140000_add_team_name_to_tournament_registrations.php'))->up();
    Schema::table('tournaments', fn (Blueprint $table) => $table->string('name')->default('Torneo por equipos'));
    Schema::table('tournament_slots', function (Blueprint $table) {
        $table->string('name')->default('Turno'); $table->dateTime('starts_at')->nullable(); $table->boolean('is_active')->default(true);
    });
    DB::table('discipline_modalities')->insert(['id' => 3, 'name' => 'Equipos 4', 'players_per_registration' => 4]);
    DB::table('tournament_modalities')->insert(['id' => 3, 'tournament_id' => 1, 'discipline_modality_id' => 3, 'categories' => '[1]']);
    for ($id = 4; $id <= $count * 4 + 4; $id++) DB::table('players')->insert(['id' => $id, 'category_id' => 1, 'first_name' => 'Jugador', 'last_name' => (string) $id]);
    $modality = \App\Models\TournamentModality::with('modality')->findOrFail(3);
    $teams = collect(range(1, $count))->map(fn ($n) => TournamentRegistration::create([
        'tournament_id' => 1, 'tournament_modality_id' => 3, 'team_name' => 'Equipo '.$n,
        'player_ids' => range(($n - 1) * 4 + 1, $n * 4), 'status' => 'aprobado',
    ]));
    $slot = TournamentSlot::create(['tournament_modality_id' => 3, 'name' => 'Sábado 10:00', 'starts_at' => '2027-04-17 10:00:00', 'max_players' => $count, 'is_active' => true]);
    return [$modality, $teams, $slot];
}

it('preserves configurable phase distances and planning through zone creation and results', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(2);
    $service = app(\App\Services\TeamCompetitionService::class);
    $targets = ['single_1' => 60, 'single_2' => 70, 'double' => 80, 'relay' => 120];
    $service->saveConfiguration($modality, ['zones' => ['targets' => $targets, 'tables' => 2, 'estimated_minutes' => 45, 'rest_minutes' => 15, 'starts_at' => '2027-04-17 10:00:00']]);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->pluck('id')->all()]]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    $match = $competition->state['matches'][0];
    expect($match['targets'])->toBe($targets)
        ->and($service->suggestedSchedule($competition->state, $match))->toBe([
            'single_1' => ['starts_at' => '2027-04-17 10:00:00'],
            'single_2' => ['starts_at' => '2027-04-17 10:00:00'],
            'double' => ['starts_at' => '2027-04-17 11:00:00'],
            'relay' => ['starts_at' => '2027-04-17 12:00:00'],
        ]);
    $lines = $teams->map(function ($team) { $ids = $team->participantIds(); return [...$ids, ...$ids]; })->all();
    $service->saveResult($modality, $match['id'], ['single_1' => [60, 20], 'single_2' => [70, 30], 'double' => [40, 80], 'relay' => [120, 90]], $lines);
    expect($competition->fresh()->state['matches'][0]['result']['sets'])->toBe([4, 1]);
    expect(fn () => $service->saveConfiguration($modality, ['zones' => ['targets' => ['single_1' => 100]]]))->toThrow(ValidationException::class);
});

it('rejects a relay distance that cannot be split between four players', function () {
    [$modality] = teamCompetitionFixture(2);
    expect(fn () => app(\App\Services\TeamCompetitionService::class)->saveConfiguration($modality, ['zones' => ['targets' => ['relay' => 123]]]))->toThrow(ValidationException::class);
});

function saveTeamMatch($modality, array $match, bool $ko = false): void
{
    $teams = TournamentRegistration::whereKey($match['teams'])->get()->keyBy('id');
    $lines = [];
    foreach ($match['teams'] as $id) { $four = $teams[$id]->participantIds(); $lines[] = [...$four, ...$four]; }
    $target = $ko ? 120 : 100;
    $scores = ['single_1' => [$target, 70], 'single_2' => [$target, 80], 'double' => [$target, 90], 'relay' => $ko ? [null,null] : [160,120]];
    app(\App\Services\TeamCompetitionService::class)->saveResult($modality, $match['id'], $scores, $lines);
}

it('shows each team member ranking category before affiliation using player identity', function () {
    [$modality, $teams] = teamCompetitionFixture(1);
    DB::table('categories')->insert([['id' => 2, 'code' => 'M', 'name' => 'Master'], ['id' => 3, 'code' => 'N', 'name' => 'Nacional'], ['id' => 4, 'code' => 'P', 'name' => 'Primera']]);
    DB::table('tournament_modalities')->where('id', $modality->id)->update(['categories' => '[1,2,3,4]']);
    DB::table('general_rankings')->insert([['player_id' => 1, 'category' => 'M'], ['player_id' => 2, 'category' => 'N'], ['player_id' => 3, 'category' => ' p ']]);
    expect($teams[0]->competitionCategories())->toBe([1 => 'M', 2 => 'N', 3 => 'P', 4 => 'T']);
    $options = \App\Filament\Resources\TournamentRegistrations\Schemas\TournamentRegistrationForm::eligiblePlayers($modality->id);
    expect($options[1])->toContain('(M)')->and($options[2])->toContain('(N)')->and($options[3])->toContain('(P)')->and($options[4])->toContain('(T)');
    DB::table('general_rankings')->where('player_id', 2)->update(['category' => '  ']);
    expect($teams[0]->fresh()->competitionCategories()[2])->toBe('T');
});

it('rejects a ranked team member whose affiliation alone would allow registration including reserves', function () {
    [$modality, $teams] = teamCompetitionFixture(1);
    DB::table('general_rankings')->insert([['player_id' => 6, 'category' => 'M']]);
    $form = \App\Filament\Resources\TournamentRegistrations\Schemas\TournamentRegistrationForm::class;
    expect($form::eligiblePlayers($modality->id))->not->toHaveKey(6);
    expect(fn () => TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => $modality->id, 'team_name' => 'Otro equipo', 'player_ids' => [5,6,7,8]]))->toThrow(ValidationException::class);
    expect(fn () => $teams[0]->update(['reserve_player_ids' => [6]]))->toThrow(ValidationException::class);
    DB::table('categories')->insert(['id' => 2, 'code' => 'M', 'name' => 'Master']);
    DB::table('tournament_modalities')->where('id', $modality->id)->update(['categories' => '[1,2]']);
    $registration = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => $modality->id, 'team_name' => 'Otro equipo', 'player_ids' => [5,6,7,8]]);
    expect($registration->competitionCategories())->toBe([5 => 'T', 6 => 'M', 7 => 'T', 8 => 'T']);
});

it('renders every rubber and encounter points in the zone grid from either team perspective', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(2); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->pluck('id')->all()]]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    $match = $competition->state['matches'][0];
    $pending = preg_replace('/\s+/', '', strip_tags(view('partials.team-zone-results', ['encounter' => $match, 'teamId' => $match['teams'][0]])->render()));
    expect($pending)->toContain('PF·PC—–—')->toContain('IndividualA:—–—');
    saveTeamMatch($modality, $match);
    $match = $competition->fresh()->state['matches'][0];
    foreach ([0,1] as $side) {
        $html = preg_replace('/\s+/', '', strip_tags(view('partials.team-zone-results', ['encounter' => $match, 'teamId' => $match['teams'][$side]])->render()));
        expect($html)->toContain($side === 0 ? 'IndividualA:100–70' : 'IndividualA:70–100')
            ->toContain($side === 0 ? 'IndividualB:100–80' : 'IndividualB:80–100')
            ->toContain($side === 0 ? 'Parejas:100–90' : 'Parejas:90–100')
            ->toContain($side === 0 ? 'Relevo:160–120' : 'Relevo:120–160')
            ->toContain($side === 0 ? 'PF·PC5–0' : 'PF·PC0–5');
    }
    $competition->fresh()->update(['is_public' => true]);
    $this->get(route('team-competition.public', $competition->public_slug))->assertOk()->assertSee('vs. Equipo 1')->assertSee('vs. Equipo 2')->assertSee('Individual A:');
});

function teamMarkerFixture(): array
{
    [$modality, $teams, $slot] = teamCompetitionFixture(3);
    foreach (['2026_11_09_000000_create_marker_tournament_links.php', '2026_11_09_010000_add_marker_username_to_tournament_links.php'] as $migration) (require database_path('migrations/'.$migration))->up();
    config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32)), 'marker.url' => 'https://markers.example.test']);
    \App\Models\MarkerTournamentLink::create(['tournament_id' => 1, 'external_id' => (string) \Illuminate\Support\Str::uuid(), 'club_code' => 'club', 'club_name' => 'Club', 'token' => 'test-token', 'expires_at' => now()->addDay()]);
    $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->pluck('id')->all()]]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    $match = $competition->state['matches'][0]; $lines = [];
    foreach ($match['teams'] as $id) { $ids = $teams->keyBy('id')[$id]->participantIds(); $lines[] = [...$ids, ...array_reverse($ids)]; }
    $service->saveResult($modality, $match['id'], [], $lines);
    $service->saveSchedule($modality, $match['id'], ['single_1' => ['table' => 1, 'starts_at' => '2027-04-17 10:00:00'], 'double' => ['table' => 2, 'starts_at' => '2027-04-17 11:00:00'], 'relay' => ['table' => 2, 'starts_at' => '2027-04-17 12:00:00']]);
    return [$modality, $competition, $match, $lines];
}

class TeamCompetitionPageRenderHarness extends \App\Filament\Resources\Tournaments\Pages\ManageTeamCompetition
{
    public static function canAccess(array $parameters = []): bool { return true; }
    public function mountCanAuthorizeResourceAccess(): void {}
    public function mount(int|string $record): void
    {
        $this->record = \App\Models\Tournament::findOrFail($record);
        $this->modalityId = 3;
    }

    public function render(): \Illuminate\Contracts\View\View
    {
        return view()->file(__DIR__.'/fixtures/team-competition-page.blade.php', $this->getViewData());
    }

    public function headerActionNamesForTest(): array
    {
        return array_map(fn ($action) => $action->getName(), $this->getHeaderActions());
    }
}

it('renders the administrator team match actions rather than only the public scoreboard', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['tables' => [['number' => 1, 'linked' => true, 'available' => true]]])]);
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $component = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->assertOk()->assertSee('Llamar')->assertSee('Cargar / editar resultado')->assertSee('Formación')
        ->assertSee('Configurar vista pública')->assertDontSee('Importar resultados del marcador');
    expect($component->instance()->headerActionNamesForTest())->toBe(['connectTeamMarkers', 'configureTeamPublic', 'teamModality']);
    expect(\App\Filament\Resources\Tournaments\Pages\ManageTeamCompetition::getNavigationLabel())->toBe('Competencia');
    $component->call('mountAction', 'teamGroups')->assertOk()->assertSet('mountedActions.0.data.count', 4);
    $component->call('unmountAction');
    $component->call('mountAction', 'teamResult', ['match' => $match['id']])->assertOk()->assertSet('mountedActions.0.data.line_0_0', 1);
    $component->call('unmountAction')->call('mountAction', 'recordTeamRubber', ['match' => $match['id'], 'rubber' => 'single_1'])->assertOk()->assertSet('mountedActions.0.data.one', null);
    $component->call('unmountAction')->call('mountAction', 'callTeamRubber', ['match' => $match['id'], 'rubber' => 'single_1'])->assertOk()->assertSet('mountedActions.0.data.table', 1);
    $planned = app(\App\Services\TeamCompetitionService::class)->knockoutDisplay($competition->fresh()->state)[0];
    $component->call('unmountAction')->call('mountAction', 'teamSchedule', ['match' => $planned['id']])->assertOk()->assertSet('mountedActions.0.data.single_1_table', null);
    $component->call('unmountAction')->call('mountAction', 'teamSchedule', ['match' => $match['id'], 'rubber' => 'single_2'])->assertOk();
    $scheduleFields = $component->instance()->getSchema($component->instance()->getMountedActionSchemaName())->getFlatFields();
    expect(collect($scheduleFields)->map(fn ($field) => $field->getName())->values()->all())->toBe(['single_2_starts_at']);
    $component->call('unmountAction')->call('mountAction', 'configureTeamPublic')->assertOk()->assertSet('mountedActions.0.data.web_enabled', false);
    $instance = $component->instance();
    $fields = collect($instance->getSchema($instance->getMountedActionSchemaName())->getComponents(withHidden:true))->map(fn ($field) => $field->getName())->all();
    expect($fields)->toContain('web_enabled','enabled','web_phase_ids','web_zone_slot_keys','rotation_seconds');
});

it('hides teams selected in another zone and restores them when removed or the zone is deleted', function () {
    [$modality, $teams] = teamCompetitionFixture(4);
    app(\App\Services\TeamCompetitionService::class)->saveGroups($modality, [['name' => 'Zona A', 'teams' => []], ['name' => 'Zona B', 'teams' => []]]);
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $page = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->call('mountAction', 'teamGroups')->assertOk();
    $keys = array_keys($page->get('mountedActions')[0]['data']['groups']);
    $options = function ($zone) use ($page): array {
        $instance = $page->instance();
        $field = collect($instance->getSchema($instance->getMountedActionSchemaName())->getFlatFields(withHidden: true))
            ->first(fn ($field) => str_ends_with($field->getStatePath(), '.'.$zone.'.teams'));
        return $field->getOptions();
    };
    expect($options($keys[1]))->toHaveKey($teams[0]->id);
    $page->set('mountedActions.0.data.groups.'.$keys[0].'.teams', [$teams[0]->id])->assertOk();
    expect($options($keys[1]))->not->toHaveKey($teams[0]->id)->toHaveKey($teams[1]->id);
    expect($options($keys[0]))->toHaveKey($teams[0]->id);
    $page->set('mountedActions.0.data.groups.'.$keys[1].'.teams', [$teams[1]->id])->assertOk();
    expect($options($keys[0]))->not->toHaveKey($teams[1]->id);
    $page->set('mountedActions.0.data.groups.'.$keys[0].'.teams', [])->assertOk();
    expect($options($keys[1]))->toHaveKey($teams[0]->id);
    $page->set('mountedActions.0.data.groups.'.$keys[0].'.teams', [$teams[0]->id])->assertOk();
    $rows = $page->get('mountedActions')[0]['data']['groups'];
    unset($rows[$keys[0]]);
    $page->set('mountedActions.0.data.groups', $rows)->assertOk();
    expect($options($keys[1]))->toHaveKey($teams[0]->id)->toHaveKey($teams[1]->id);
});

it('filters the formation and relay independently so each player appears once in each block', function () {
    [$modality, $competition, $match, $lineups] = teamMarkerFixture();
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $page = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->call('mountAction', 'teamResult', ['match' => $match['id']])->assertOk();
    $data = [];
    foreach ([0, 1] as $side) foreach (range(0, 7) as $position) $data['line_'.$side.'_'.$position] = null;
    $page->set('mountedActions.0.data', $data)->assertOk();
    $options = function ($name) use ($page): array {
        $instance = $page->instance();
        return collect($instance->getSchema($instance->getMountedActionSchemaName())->getFlatFields(withHidden: true))
            ->first(fn ($field) => $field->getName() === $name)->getOptions();
    };
    $player = $lineups[0][0];
    $partner = $lineups[0][1];
    $page->set('mountedActions.0.data.line_0_0', $player)->assertOk();
    foreach (range(1, 3) as $position) expect($options('line_0_'.$position))->not->toHaveKey($player);
    expect($options('line_0_0'))->toHaveKey($player);
    foreach (range(4, 7) as $position) expect($options('line_0_'.$position))->toHaveKey($player);
    $page->set('mountedActions.0.data.line_0_2', $partner)->assertOk();
    expect($options('line_0_3'))->not->toHaveKey($partner);
    $page->set('mountedActions.0.data.line_0_4', $player)->assertOk();
    foreach (range(5, 7) as $position) expect($options('line_0_'.$position))->not->toHaveKey($player);
    expect($options('line_0_4'))->toHaveKey($player);
    $page->set('mountedActions.0.data.line_0_0', null)->assertOk();
    expect($options('line_0_1'))->toHaveKey($player);
    $page->set('mountedActions.0.data.line_0_4', null)->assertOk();
    expect($options('line_0_5'))->toHaveKey($player);
    expect($options('line_1_0'))->toHaveKey($lineups[1][0]);
});

it('keeps individual call controls visible before the encounter formation is defined', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    app(\App\Services\TeamCompetitionService::class)->change($modality, function (&$state) { unset($state['matches'][0]['lineups']); });
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->assertOk()
        ->assertSee('Llamar')->assertDontSee('Definir la formación de ambos equipos.')
        ->assertSee('Sin horario')->assertSee('17/04 10:00');
});

it('publishes selected team phases and schedules on the web and OBS with separate controls', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(4); $service = app(\App\Services\TeamCompetitionService::class);
    $second = TournamentSlot::create(['tournament_modality_id'=>$modality->id,'name'=>'Segundo horario','starts_at'=>'2027-04-18 10:00:00','max_players'=>4,'is_active'=>true]);
    $competition = $service->saveGroups($modality, [['name'=>'Zona 1','teams'=>$teams->take(2)->pluck('id')->all()],['name'=>'Zona 2','teams'=>$teams->skip(2)->pluck('id')->all()]]);
    $service->confirmGroups($modality, [$competition->state['groups'][0]['id']], $slot->id);
    $service->confirmGroups($modality, [$competition->state['groups'][1]['id']], $second->id);
    $publisher = app(\App\Services\TeamCompetitionPublication::class);
    $settings = ['web_enabled'=>true,'web_phase_ids'=>['zones'],'web_zone_slot_keys'=>['slot_'.$slot->id], 'show_final_standings'=>false,
        'enabled'=>true,'all_phases'=>true,'all_zone_slots'=>true,'final_sections'=>'grid','rotation_seconds'=>6];
    $publisher->save($modality,$settings);
    $this->get(route('team-competition.public',$competition->public_slug))->assertOk()->assertSee('Zona 1')->assertSee('Equipo 1')->assertDontSee('Zona 2')->assertDontSee('Equipo 3')->assertDontSee('data-team-phase="knockout"',false);
    $this->get(route('team-competition.broadcast',$competition->public_slug))->assertOk()->assertSee('team-public-root')->assertSee('Equipo 1')->assertDontSee('Equipo 3');
    $this->getJson(route('team-competition.broadcast-live',$competition->public_slug))->assertOk()->assertJsonPath('rotationSeconds',6);
    expect(fn () => $publisher->save($modality,[...$settings,'all_phases'=>false,'phase_ids'=>['knockout']]))->toThrow(ValidationException::class);
    expect(fn () => $publisher->save($modality,[...$settings,'all_zone_slots'=>false,'zone_slot_keys'=>['slot_'.$second->id]]))->toThrow(ValidationException::class);
    expect(fn () => $publisher->save($modality,[...$settings,'web_enabled'=>false]))->toThrow(ValidationException::class);
    $publisher->save($modality,[...$settings,'web_enabled'=>false,'enabled'=>false]);
    $this->get(route('team-competition.public',$competition->public_slug))->assertNotFound();
    $this->get(route('team-competition.broadcast',$competition->public_slug))->assertNotFound();
    $this->getJson(route('team-competition.live',$competition->public_slug))->assertNotFound();
});

it('finds the published team competition for the public calendar and displays its saved results', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $service = app(\App\Services\TeamCompetitionService::class);
    $service->recordRubber($modality, $match['id'], 'single_1', [100, 73]);
    $competition->fresh()->update(['is_public' => true]);
    $tournament = \App\Models\Tournament::findOrFail($modality->tournament_id);
    $tournament->load(['teamCompetitions:team_competitions.id,team_competitions.tournament_modality_id,team_competitions.public_slug,team_competitions.is_public']);
    $tournament->setRelation('fiveQuillasCompetition', null);
    expect($tournament->publishedCompetition()?->id)->toBe($competition->id);
    $url = route('team-competition.public', $tournament->publishedCompetition()->public_slug);
    $this->get($url)->assertOk()->assertSee('100')->assertSee('73')->assertSee('Finalizado');
    $competition->fresh()->update(['is_public' => false]);
    $tournament->unsetRelation('teamCompetitions');
    expect($tournament->publishedCompetition())->toBeNull();
    $this->get($url)->assertNotFound();
});

it('uses the same public tournament shell for individual and team results', function () {
    [$modality, $competition] = teamMarkerFixture();
    $competition->fresh()->update(['is_public' => true]);
    $response = $this->get(route('team-competition.public', $competition->public_slug))->assertOk()
        ->assertSee('class="hero"', false)->assertSee('class="tournament-info"', false)->assertSee('public-team')
        ->assertSee('data-team-phase="positions"', false)->assertSee('data-team-phase-panel="positions"', false);
    $info = app(\App\Services\CompetitionPublicPresentation::class)->tournamentInfo($modality->tournament);
    $individual = view('public.five-quillas-competition', [
        'competition' => (object) ['tournament' => $modality->tournament], 'tournamentInfo' => $info,
        'jsonUrl' => '/results', 'pdfBaseUrl' => '/pdf', 'viewVersion' => 'test',
    ])->render();
    foreach (['/<header class="hero">.*?<\/header>/s', '/<section class="tournament-info">.*?<\/section>/s', '/<footer>.*?<\/footer>/s'] as $pattern) {
        preg_match($pattern, $individual, $singleBlock);
        preg_match($pattern, $response->getContent(), $teamBlock);
        expect($teamBlock)->not->toBeEmpty()->and($teamBlock)->toBe($singleBlock);
    }
    expect($response->getContent())->not->toContain('max-width:1400px;margin:24px auto');
    expect($response->getContent())->toContain('window.fabTeamCompetitionTabs')->toContain("setInterval(refresh, 2000)")
        ->not->toMatch('/<script[^>]+src="[^\"]*fab-team-/');
    $this->getJson(route('team-competition.live', $competition->public_slug))->assertOk();
    expect($this->getJson(route('team-competition.live', $competition->public_slug))->json('html'))->not->toContain('<script');
});

it('automatically synchronizes live and completed marker scores for public viewers without an operator import', function () {
    [$modality,$competition,$match] = teamMarkerFixture(); $mode='live'; $id=null;
    \Illuminate\Support\Facades\Http::fake(function ($request) use (&$mode,&$id) {
        if(str_contains($request->url(),'/tables')) return \Illuminate\Support\Facades\Http::response(['tables'=>[['number'=>1,'linked'=>true,'available'=>true]]]);
        if($request->method()==='POST'){$id=$request['id'];return \Illuminate\Support\Facades\Http::response([]);}
        return \Illuminate\Support\Facades\Http::response(['matches'=>[['id'=>$id,'table'=>1,'status'=>$mode==='live'?'in_progress':'completed','points'=>[46,25],'sets'=>$mode==='live'?[]:[[100,70]]]]]);
    });
    $service = app(\App\Services\TeamCompetitionService::class);
    app(\App\Services\TeamMarkerService::class)->call($modality,$match['id'],'single_1',1,'2027-04-17 10:00:00',$service::revision($competition->fresh()->state['matches'][0]));
    $competition->fresh()->update(['is_public'=>true]);
    $response=$this->getJson(route('team-competition.live',$competition->public_slug))->assertOk();
    expect($response->json('html'))->toContain('46')->toContain('En juego')->not->toContain('test-token');
    expect($competition->fresh()->state['matches'][0]['result']['scores']['single_1'])->toBe([null,null]);
    $mode='completed';
    $response=$this->getJson(route('team-competition.live',$competition->public_slug))->assertOk();
    expect($competition->fresh()->state['matches'][0]['result']['scores']['single_1'])->toBe([100,70]);
    expect($response->json('html'))->toContain('Finalizado')->not->toContain('Importar resultados');
});

it('switches administrator zone and knockout tabs through Livewire and preserves the choice during polling', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(4); $service = app(\App\Services\TeamCompetitionService::class);
    $rows = $teams->chunk(2)->map(fn ($pair,$i) => ['name' => 'Zona '.($i+1), 'teams' => $pair->pluck('id')->all()])->values()->all();
    $competition = $service->saveGroups($modality, $rows);
    $ids = array_column($competition->state['groups'],'id');
    $service->confirmGroups($modality, $ids, $slot->id);
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id' => 12]);
    $user->shouldReceive('canAccessTournament')->with('ManageTournamentCompetition', Mockery::type(\App\Models\Tournament::class))->andReturn(true);
    $this->actingAs($user);
    $component = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->assertOk();
    $component->assertSee("selectTeamZone('".$ids[1]."')", false)->assertDontSee('fab-team-competition.js');
    $component->call('selectTeamZone', $ids[1])->assertOk()->assertSet('teamZone', $ids[1])->assertSet('teamPhase','zones');
    $html = $component->html();
    preg_match('/<section[^>]*data-team-zone-panel="'.preg_quote($ids[1],'/').'"[^>]*>/', $html, $zonePanel);
    expect($zonePanel)->not->toBeEmpty()->and($zonePanel[0])->not->toContain(' hidden');
    $component->call('selectTeamPhase', 'knockout')->assertOk()->assertSet('teamPhase','knockout')->assertSee('A definir')->assertDontSee('Esperando clasificación');
    preg_match('/<div[^>]*data-team-phase-panel="knockout"[^>]*>/', $component->html(), $finalPanel);
    expect($finalPanel)->not->toBeEmpty()->and($finalPanel[0])->not->toContain(' hidden');
    $component->call('refreshTeamMarkers')->assertOk()->assertSet('teamPhase','knockout')->assertSet('teamZone',$ids[1]);
});

it('shows every knockout rubber from the start with only A definir for unknown teams and players', function () {
    [$modality, $teams] = teamCompetitionFixture(4);
    $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, $teams->chunk(2)->map(fn ($pair, $i) => ['name' => 'Zona '.chr(65 + $i), 'teams' => $pair->pluck('id')->all()])->values()->all());
    foreach ($service->knockoutDisplay($competition->state) as $match) {
        $html = view('partials.team-match', ['match' => $match, 'editable' => false, 'service' => $service, 'labels' => [], 'playerNames' => [], 'liveScores' => []])->render();
        expect(substr_count($html, '<section class="tc-rubber '))->toBe(4);
        foreach (['Individual A', 'Individual B', 'Parejas', 'Relevo', 'A definir'] as $text) expect($html)->toContain($text);
        expect($html)->not->toContain('Esperando clasificación')->not->toContain('Ganador del cruce')->not->toContain('Partidas y acciones')->not->toContain('<details');
    }
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $component = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->assertOk();
    $preview = $service->knockoutDisplay($competition->fresh()->state);
    $html = $component->html();
    foreach (\App\Services\TeamFivePinsRules::RUBBERS as $rubber) {
        expect($html)->toContain('team-rubber-'.$preview[0]['id'].'-'.$rubber);
    }
    $component->call('mountAction', 'teamSchedule', ['match' => $preview[0]['id'], 'rubber' => 'double'])->assertOk()->assertSet('mountedActions.0.data.double_starts_at', null);
});

it('shows the final bracket before playing and fills it automatically after the last group rubber', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(2); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'Zona A', 'teams' => $teams->pluck('id')->all()]]);
    $preview = $service->knockoutDisplay($competition->state);
    expect($preview)->toHaveCount(1)->and($preview[0]['teams'])->toBe([null,null])->and($preview[0]['seed_labels'])->toBe(['1.º Zona A','2.º Zona A'])
        ->and($competition->state['knockout'])->toBe([]);
    $service->saveSchedule($modality, $preview[0]['id'], ['single_1' => ['table' => 1, 'starts_at' => '2027-04-19 10:00:00']]);
    expect(fn () => $service->callRubber($modality, $preview[0]['id'], 'single_1', 1, '2027-04-19 10:00:00'))->toThrow(ValidationException::class);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'],'id'), $slot->id);
    $match = $competition->state['matches'][0]; $lines = [];
    foreach ($teams as $team) { $ids = $team->participantIds(); $lines[] = [...$ids,...$ids]; }
    $scores = ['single_1' => [100,70], 'single_2' => [100,80], 'double' => [100,90]];
    $service->saveResult($modality, $match['id'], $scores, $lines);
    expect($competition->fresh()->state['knockout'])->toBe([]);
    $service->recordRubber($modality, $match['id'], 'relay', [160,100]);
    $state = $competition->fresh()->state;
    expect($state['knockout'])->toHaveCount(1)->and($state['knockout'][0]['teams'])->toBe($teams->pluck('id')->all())
        ->and(isset($state['knockout'][0]['preview']))->toBeFalse()->and($state['knockout'][0]['id'])->toBe($preview[0]['id'])
        ->and($state['knockout'][0]['schedule']['single_1']['starts_at'])->toBe('2027-04-19 10:00:00');
    $competition->fresh()->update(['is_public' => true]);
    $this->get(route('team-competition.public', $competition->public_slug))->assertOk()->assertSee('data-team-phase="zones"', false)
        ->assertSee('data-team-phase="knockout"', false)->assertSee('data-team-zone="'.$state['groups'][0]['id'].'"', false);
    $service->resetKnockout($modality);
    $service->change($modality, function (&$state) {});
    expect($competition->fresh()->state['knockout'])->toBe([]);
    $service->createKnockout($modality);
    expect($competition->fresh()->state['knockout'])->toHaveCount(1);
});

it('calls an unlinked team rubber locally and reserves its table until a result or cancellation', function () {
    [$modality, $competition, $match, $lines] = teamMarkerFixture();
    Schema::withoutForeignKeyConstraints(fn () => \App\Models\MarkerTournamentLink::query()->delete());
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $service = app(\App\Services\TeamCompetitionService::class); $markers = app(\App\Services\TeamMarkerService::class);
    $current = $competition->fresh()->state['matches'][0];
    $revision = $service::revision($current);
    $markers->call($modality, $match['id'], 'single_1', 1, '2027-04-17 10:00:00', $revision);
    $state = $competition->fresh()->state;
    expect($state['matches'][0]['calls']['single_1']['status'])->toBe('called')->and(isset($state['matches'][0]['markers']))->toBeFalse();
    expect(fn () => $service->recordRubber($modality, $match['id'], 'single_1', [100,70], $revision))->toThrow(ValidationException::class);
    $other = $state['matches'][1]; $teams = $service->teams($modality); $otherLines = [];
    foreach ($other['teams'] as $id) { $ids = $teams[$id]->participantIds(); $otherLines[] = [...$ids,...$ids]; }
    $service->saveResult($modality, $other['id'], [], $otherLines);
    expect($service->availableTableOptions($modality, $other['id'], 'single_1'))->not->toHaveKey(1);
    expect(fn () => $service->callRubber($modality, $other['id'], 'single_1', 1, '2027-04-17 11:00:00'))->toThrow(ValidationException::class);
    expect(fn () => $service->saveGroups($modality, [['teams' => []]]))->toThrow(ValidationException::class);
    $current = $competition->fresh()->state['matches'][0];
    $service->recordRubber($modality, $match['id'], 'single_1', [100,70], $service::revision($current));
    $service->callRubber($modality, $other['id'], 'single_1', 1, '2027-04-17 11:00:00');
    $service->cancelRubberCall($modality, $other['id'], 'single_1');
    $cancelled = collect($competition->fresh()->state['matches'])->firstWhere('id', $other['id']);
    expect(isset($cancelled['schedule']['single_1']))->toBeFalse()
        ->and($cancelled['calls']['single_1'])->toBe(['status' => 'cancelled']);
    expect($service->availableTableOptions($modality, $match['id'], 'single_2'))->toHaveKey(1);
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('offers configured team tables beyond linked tablets and only sends calls for the selected linked table', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $service = app(\App\Services\TeamCompetitionService::class);
    $service->saveConfiguration($modality, ['zones' => ['tables' => 6], 'knockout' => ['tables' => 3]]);
    $snapshot = ['linked' => [1, 2, 99], 'available' => [1, 99], 'unlinked' => [3]];
    \Illuminate\Support\Facades\Http::fake(function ($request) {
        return \Illuminate\Support\Facades\Http::response(str_contains($request->url(), '/tables') ? ['tables' => [
            ['number' => 1, 'linked' => true, 'available' => true],
            ['number' => 2, 'linked' => true, 'available' => false],
            ['number' => 3, 'linked' => false, 'available' => false],
            ['number' => 99, 'linked' => true, 'available' => true],
        ]] : []);
    });
    expect($service->availableTableOptions($modality, $match['id'], 'single_1', $snapshot))->toBe([1 => 'Mesa 1', 3 => 'Mesa 3', 4 => 'Mesa 4', 5 => 'Mesa 5', 6 => 'Mesa 6']);
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $page = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->call('mountAction', 'callTeamRubber', ['match' => $match['id'], 'rubber' => 'single_1'])->assertOk();
    $instance = $page->instance();
    $field = collect($instance->getSchema($instance->getMountedActionSchemaName())->getFlatFields())->first(fn ($field) => $field->getName() === 'table');
    expect($field->getOptions())->toHaveKey(6)->not->toHaveKey(2)->not->toHaveKey(99);
    $markers = app(\App\Services\TeamMarkerService::class);
    $revision = $service::revision($competition->fresh()->state['matches'][0]);
    $markers->call($modality, $match['id'], 'single_1', 5, '2027-04-17 10:00:00', $revision);
    $current = $competition->fresh()->state['matches'][0];
    expect($current['schedule']['single_1']['table'])->toBe(5)->and($current['markers'] ?? [])->toBe([]);
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    expect($service->availableTableOptions($modality, $match['id'], 'single_2', $snapshot))->not->toHaveKey(5);
    $service->cancelRubberCall($modality, $match['id'], 'single_1');
    $revision = $service::revision($competition->fresh()->state['matches'][0]);
    expect(fn () => $markers->call($modality, $match['id'], 'single_1', 2, '2027-04-17 10:00:00', $revision))->toThrow(ValidationException::class);
    expect(fn () => $markers->call($modality, $match['id'], 'single_1', 99, '2027-04-17 10:00:00', $revision))->toThrow(ValidationException::class);
    $markers->call($modality, $match['id'], 'single_1', 1, '2027-04-17 10:00:00', $revision);
    expect($competition->fresh()->state['matches'][0]['markers']['single_1']['status'])->toBe('sent');
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['table'] === 1);
});

it('uses the configured local timezone for a call and ignores times left by legacy cancellations', function () {
    config(['app.timezone' => 'UTC', 'cliente.zona_horaria' => 'America/Argentina/Buenos_Aires']);
    \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-12-07 01:53:00', 'UTC'));
    try {
        $service = \App\Services\TeamCompetitionService::class;
        expect($service::callStartsAt([], 'single_1'))->toBe('2026-12-06 22:53:00');
        $legacy = ['calls' => ['single_1' => ['status' => 'cancelled']], 'schedule' => ['single_1' => ['table' => null, 'starts_at' => '2026-12-07 01:53:00']]];
        expect($service::rubberSchedule($legacy, 'single_1'))->toBeNull()
            ->and($service::callStartsAt($legacy, 'single_1'))->toBe('2026-12-06 22:53:00');
        unset($legacy['calls']);
        expect($service::callStartsAt($legacy, 'single_1'))->toBe('2026-12-07 01:53:00');
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

it('cancels a called rubber clearing its table and time even after a repeated cancellation', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $service = app(\App\Services\TeamCompetitionService::class);
    $service->saveSchedule($modality, $match['id'], ['single_1' => ['starts_at' => '2027-04-17 10:00:00']]);
    $service->callRubber($modality, $match['id'], 'single_1', 1, '2027-04-17 10:00:00');
    $service->cancelRubberCall($modality, $match['id'], 'single_1');
    $service->cancelRubberCall($modality, $match['id'], 'single_1');
    $cancelled = $competition->fresh()->state['matches'][0];
    expect(isset($cancelled['schedule']['single_1']))->toBeFalse()
        ->and($cancelled['calls']['single_1'])->toBe(['status' => 'cancelled']);
    $service->saveSchedule($modality, $match['id'], ['single_1' => ['starts_at' => '2027-04-17 11:00:00']]);
    expect($service::rubberSchedule($competition->fresh()->state['matches'][0], 'single_1')['starts_at'])->toBe('2027-04-17 11:00:00');
});

it('uses the common operator to reset a team result and withdraw only unplayed qualification', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(4);
    $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, $teams->chunk(2)->map(fn ($pair, $i) => ['name' => 'Zona '.($i + 1), 'teams' => $pair->pluck('id')->all()])->values()->all());
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    foreach ($competition->state['matches'] as $match) saveTeamMatch($modality, $match);
    $before = $competition->fresh()->state;
    $match = $before['matches'][0];
    $operator = new \App\Services\Competition\TeamMatchOperator($modality, $match['id'], 'relay', $service::revision($match));
    expect($operator)->toBeInstanceOf(\App\Contracts\CompetitionMatchOperator::class);
    $operator->reset();
    $after = $competition->fresh()->state;
    expect($after['matches'][0]['result']['scores']['relay'])->toBe([null, null])
        ->and($after['matches'][0]['result']['scores']['single_1'])->toBe($match['result']['scores']['single_1'])
        ->and($after['matches'][0]['result']['complete'])->toBeFalse()
        ->and($after['knockout'])->toBe([])
        ->and($service->knockoutDisplay($after)[0]['id'])->toBe($before['knockout'][0]['id']);
    expect(fn () => $operator->reset())->toThrow(ValidationException::class);
});

it('preserves played downstream matches when a team operator tries to reset their source', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(4);
    $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, $teams->chunk(2)->map(fn ($pair, $i) => ['name' => 'Zona '.($i + 1), 'teams' => $pair->pluck('id')->all()])->values()->all());
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    foreach ($competition->state['matches'] as $match) saveTeamMatch($modality, $match);
    saveTeamMatch($modality, $competition->fresh()->state['knockout'][0], true);
    $before = $competition->fresh()->state;
    $operator = new \App\Services\Competition\TeamMatchOperator($modality, $before['matches'][0]['id'], 'relay', $service::revision($before['matches'][0]));
    expect(fn () => $operator->reset())->toThrow(ValidationException::class);
    expect($competition->fresh()->state)->toBe($before);
});

it('cancels a linked team match through the common contract and rolls back when the marker fails', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $rejectCancel = true;
    \Illuminate\Support\Facades\Http::fake(function ($request) use (&$rejectCancel) {
        if (str_contains($request->url(), '/tables')) return \Illuminate\Support\Facades\Http::response(['tables' => [['number' => 1, 'linked' => true, 'available' => true]]]);
        if (str_ends_with($request->url(), '/cancel') && $rejectCancel) return \Illuminate\Support\Facades\Http::response(['error' => 'Sin conexión'], 503);
        return \Illuminate\Support\Facades\Http::response([]);
    });
    $service = app(\App\Services\TeamCompetitionService::class);
    app(\App\Services\TeamMarkerService::class)->call($modality, $match['id'], 'single_1', 1, '2027-04-17 10:00:00', $service::revision($competition->fresh()->state['matches'][0]));
    $before = $competition->fresh()->state;
    $operator = new \App\Services\Competition\TeamMatchOperator($modality, $match['id'], 'single_1', $service::revision($before['matches'][0]));
    expect(fn () => $operator->cancel())->toThrow(\RuntimeException::class);
    expect($competition->fresh()->state)->toBe($before);
    $rejectCancel = false;
    $operator->cancel();
    $cancelled = $competition->fresh()->state['matches'][0];
    expect($cancelled['markers']['single_1']['status'])->toBe('cancelled')
        ->and($cancelled['calls']['single_1']['status'])->toBe('cancelled')
        ->and(isset($cancelled['schedule']['single_1']))->toBeFalse();
});

it('exposes and executes the same cancel and reset controls in team organization', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    Schema::withoutForeignKeyConstraints(fn () => \App\Models\MarkerTournamentLink::query()->delete());
    $service = app(\App\Services\TeamCompetitionService::class);
    $service->callRubber($modality, $match['id'], 'single_1', 1, '2027-04-17 10:00:00');
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id' => 12]);
    $user->shouldReceive('canAccessTournament')->andReturn(true);
    $this->actingAs($user);
    $page = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])->assertOk()->assertSee('Cancelar llamado');
    $page->call('mountAction', 'cancelTeamMarker', ['match' => $match['id'], 'rubber' => 'single_1'])->assertOk()
        ->call('callMountedAction')->assertOk();
    expect($competition->fresh()->state['matches'][0]['calls']['single_1']['status'])->toBe('cancelled');
    saveTeamMatch($modality, $competition->fresh()->state['matches'][0]);
    $page->call('refreshTeamResults', $modality->id)->assertOk()->assertSee('Reiniciar partido');
    $page->call('mountAction', 'resetTeamRubber', ['match' => $match['id'], 'rubber' => 'relay'])->assertOk()
        ->call('callMountedAction')->assertOk();
    expect($competition->fresh()->state['matches'][0]['result']['scores']['relay'])->toBe([null, null]);
});

it('polls team live scores independently and refreshes organization only when stored results change', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $assignment = null; $points = [12, 7]; $mode = 'in_progress';
    \Illuminate\Support\Facades\Http::fake(function ($request) use (&$assignment, &$points, &$mode) {
        if (str_contains($request->url(), '/tables')) return \Illuminate\Support\Facades\Http::response(['tables' => [['number' => 1, 'linked' => true, 'available' => true]]]);
        if ($request->method() === 'POST') { $assignment = $request['id']; return \Illuminate\Support\Facades\Http::response([]); }
        return \Illuminate\Support\Facades\Http::response(['matches' => [['id' => $assignment, 'table' => 1, 'status' => $mode, 'points' => $points, 'sets' => $mode === 'completed' ? [[100, 70]] : []]]]);
    });
    $service = app(\App\Services\TeamCompetitionService::class);
    app(\App\Services\TeamMarkerService::class)->call($modality, $match['id'], 'single_1', 1, '2027-04-17 10:00:00', $service::revision($competition->fresh()->state['matches'][0]));
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id' => 12]);
    $user->shouldReceive('canAccessTournament')->with('ManageTournamentCompetition', Mockery::type(\App\Models\Tournament::class))->andReturn(true);
    $this->actingAs($user);
    $page = \Livewire\Livewire::test(\App\Livewire\TeamTournamentMarkerLive::class, ['modalityId' => $modality->id])->assertOk()
        ->assertDispatched('team-marker-live', fn ($name, $params) => $params['scores'][$assignment]['points'] === [12, 7])
        ->assertNotDispatched('team-competition-results-updated');
    $points = [21, 9];
    $page->call('pollScores')->assertOk()
        ->assertDispatched('team-marker-live', fn ($name, $params) => $params['scores'][$assignment]['points'] === [21, 9])
        ->assertNotDispatched('team-competition-results-updated');
    $mode = 'completed';
    app(\App\Services\TeamMarkerService::class)->refresh($modality);
    $page->call('pollScores')->assertOk()->assertDispatched('team-competition-results-updated', modalityId: $modality->id);
    expect($competition->fresh()->state['matches'][0]['result']['scores']['single_1'])->toBe([100, 70]);
});

it('rejects team live polling without permission to manage that tournament', function () {
    [$modality] = teamMarkerFixture();
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id' => 13]);
    $user->shouldReceive('canAccessTournament')->andReturn(false);
    $this->actingAs($user);
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Livewire\Livewire::test(\App\Livewire\TeamTournamentMarkerLive::class, ['modalityId' => $modality->id])->assertForbidden();
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('one call automatically sends a linked rubber and shows live points without closing it', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $id = null; $mode = 'live';
    \Illuminate\Support\Facades\Http::fake(function ($request) use (&$id, &$mode) {
        if (str_contains($request->url(), '/tables')) return \Illuminate\Support\Facades\Http::response(['tables' => [['number' => 1, 'linked' => true, 'available' => true]]]);
        if ($request->method() === 'POST') { $id = $request['id']; return \Illuminate\Support\Facades\Http::response([]); }
        return \Illuminate\Support\Facades\Http::response(['matches' => [['id' => $id, 'table' => 1, 'status' => $mode === 'live' ? 'in_progress' : 'completed', 'points' => [40,25], 'sets' => $mode === 'live' ? [] : [[100,70]]]]]);
    });
    $service = app(\App\Services\TeamCompetitionService::class); $markers = app(\App\Services\TeamMarkerService::class);
    $markers->call($modality, $match['id'], 'single_1', 1, '2027-04-17 10:00:00', $service::revision($competition->fresh()->state['matches'][0]));
    $state = $competition->fresh()->state;
    expect($state['matches'][0]['calls']['single_1']['status'])->toBe('called')->and($state['matches'][0]['markers']['single_1']['status'])->toBe('sent');
    expect($markers->refresh($modality))->toBe(0);
    expect($markers::liveScores($state)[$id]['points'])->toBe([40,25]);
    expect($competition->fresh()->state['matches'][0]['result']['scores']['single_1'])->toBe([null,null]);
    expect(fn () => $service->recordRubber($modality, $match['id'], 'single_1', [100,70]))->toThrow(ValidationException::class);
    $mode = 'finished'; expect($markers->refresh($modality))->toBe(1);
    expect($competition->fresh()->state['matches'][0]['result']['scores']['single_1'])->toBe([100,70]);
    expect($markers::liveScores($competition->fresh()->state))->not->toHaveKey($id);
});

it('highlights only the called or live rubber rather than the entire encounter', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $service = app(\App\Services\TeamCompetitionService::class);
    $match = $competition->fresh()->state['matches'][0];
    $match['calls']['single_1'] = ['status' => 'called'];
    $data = ['match' => $match, 'editable' => false, 'labels' => [], 'playerNames' => [], 'liveScores' => [], 'service' => $service];
    $html = view('partials.team-match', $data)->render();
    expect($html)->toMatch('/<section class="tc-rubber is-called"[^>]*single_1/')->not->toMatch('/<article class="[^"]*is-called/')
        ->and(substr_count($html, 'class="tc-rubber is-called"'))->toBe(1);
    $data['match']['markers']['single_1'] = ['id' => 'live-one', 'status' => 'sent'];
    $data['liveScores'] = ['live-one' => ['status' => 'in_progress', 'points' => [20, 10]]];
    $html = view('partials.team-match', $data)->render();
    expect($html)->toMatch('/<section class="tc-rubber is-live"[^>]*single_1/')->not->toMatch('/<article class="[^"]*is-live/')
        ->and(substr_count($html, 'class="tc-rubber is-live"'))->toBe(1);
});

it('calls the relay on a free table different from doubles after doubles finishes', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $service = app(\App\Services\TeamCompetitionService::class);
    $service->saveConfiguration($modality, ['zones' => ['tables' => 3]]);
    $snapshot = ['linked' => [3], 'available' => [3]];
    expect(fn () => $service->callRubber($modality, $match['id'], 'relay', 3, '2027-04-17 12:00:00', null, $snapshot))->toThrow(ValidationException::class);
    $service->recordRubber($modality, $match['id'], 'double', [100, 70]);
    $service->callRubber($modality, $match['id'], 'relay', 3, '2027-04-17 12:00:00', null, $snapshot);
    $current = $competition->fresh()->state['matches'][0];
    expect($current['schedule']['double']['table'])->toBe(2)->and($current['schedule']['relay']['table'])->toBe(3)
        ->and($current['calls']['relay']['status'])->toBe('called');
});

it('renders team encounters and a visual knockout while retaining the detailed group results', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(4); $service = app(\App\Services\TeamCompetitionService::class);
    foreach ([1 => ['WALTER','INGEGNIERI'], 2 => ['MARCELO','DELLA GASPERA'], 3 => ['MARCELO','BONVILLANI'], 4 => ['MATIAS','SPATOLA'], 5 => ['ALEJANDRO','YJIAS'], 6 => ['ARIEL','LARRAURI'], 7 => ['RAUL','COMPAGNUCCI'], 8 => ['GUSTAVO','GIACOMELLI']] as $id => [$first, $last]) {
        DB::table('players')->where('id', $id)->update(['first_name' => $first, 'last_name' => $last]);
    }
    $groups = $teams->chunk(2)->map(fn ($pair, $index) => ['name' => 'Zona '.($index+1), 'teams' => $pair->pluck('id')->all()])->values()->all();
    $competition = $service->saveGroups($modality, $groups);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    foreach ($competition->state['matches'] as $match) saveTeamMatch($modality, $match);
    $service->change($modality, function (&$state) use ($teams) { $state['seed_order'] = $teams->pluck('id')->all(); });
    $competition = $service->createKnockout($modality);
    saveTeamMatch($modality, $competition->state['knockout'][0], true);
    $competition->fresh()->update(['is_public' => true]);
    $response = $this->get(route('team-competition.public', $competition->public_slug))->assertOk()->assertSee('tc-encounters')->assertSee('tc-bracket')
        ->assertSee('Semifinales')->assertSee('Final')->assertSee('No se disputa')->assertSee('Cuadro de resultados y clasificación de la zona')
        ->assertSee('vs. Equipo 1')->assertSee('PF · PC')->assertDontSee('wire:click')->assertDontSee('Enviar al marcador');
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id' => 12]);
    $user->shouldReceive('canAccessTournament')->andReturn(true);
    $this->actingAs($user);
    $page = \Livewire\Livewire::test(TeamCompetitionPageRenderHarness::class, ['record' => 1])
        ->call('selectTeamPhase', 'knockout')->assertOk()->assertSee('Reiniciar partido')->assertSee('Llamar');
    foreach ([$response->getContent(), $page->html()] as $html) {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($document);
        $headers = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," tc-bracket ")]//*[contains(concat(" ",normalize-space(@class)," ")," tc-versus ")]');
        expect($headers->length)->toBe(3);
        foreach ($headers as $header) {
            expect($header->getAttribute('class'))->toContain('competition-match-grid');
            expect($xpath->query('.//*[contains(concat(" ",normalize-space(@class)," ")," competition-score-pair ")]', $header)->length)->toBe(1);
        }
    }
    // Exportación opcional de las dos vistas reales para comprobar su geometría en navegador con los controles de Filament.
    if ($exportDirectory = getenv('FAB_LAYOUT_EXPORT')) {
        file_put_contents($exportDirectory.'/team-layout-public.html', $response->getContent());
        file_put_contents($exportDirectory.'/team-layout-organization.html', \Livewire\Mechanisms\FrontendAssets\FrontendAssets::styles().$page->html());
    }
});

it('programs a time without a table and assigns the table only when calling the rubber', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $service = app(\App\Services\TeamCompetitionService::class);
    $service->saveSchedule($modality, $match['id'], ['single_1' => ['starts_at' => '2027-04-17 10:00:00']]);
    $planned = $competition->fresh()->state['matches'][0];
    expect($planned['schedule']['single_1'])->toBe(['table' => null, 'starts_at' => '2027-04-17 10:00:00'])
        ->and($planned['calls'] ?? [])->toBe([]);
    $service->callRubber($modality, $match['id'], 'single_1', 1, $planned['schedule']['single_1']['starts_at']);
    $called = $competition->fresh()->state['matches'][0];
    expect($called['calls']['single_1']['status'])->toBe('called')
        ->and($called['schedule']['single_1'])->toBe(['table' => 1, 'starts_at' => '2027-04-17 10:00:00']);
});

it('sends team and actual singles or doubles participants and safely retries the same assignment', function () {
    [$modality, $competition, $match, $lines] = teamMarkerFixture();
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([])]);
    $markers = app(\App\Services\TeamMarkerService::class);
    $markers->send($modality, $match['id'], 'single_1');
    $markers->send($modality, $match['id'], 'single_1');
    $markers->send($modality, $match['id'], 'double');
    $state = $competition->fresh()->state; $single = $state['matches'][0]['markers']['single_1'];
    expect($single['payload']['players'][0]['teamName'])->toBe('Equipo 1')
        ->and($single['payload']['players'][0]['members'])->toHaveCount(1)
        ->and($single['payload']['players'][0]['members'][0])->toBe(\App\Models\Player::find($lines[0][0])->full_name)
        ->and($state['matches'][0]['markers']['double']['payload']['players'][0]['members'])->toHaveCount(2);
    $sent = \Illuminate\Support\Facades\Http::recorded();
    expect($sent[0][0]['id'])->toBe($sent[1][0]['id']);
    [$lines[0][0], $lines[0][1]] = [$lines[0][1], $lines[0][0]];
    expect(fn () => app(\App\Services\TeamCompetitionService::class)->saveResult($modality, $match['id'], [], $lines))->toThrow(ValidationException::class);
    expect(fn () => app(\App\Services\TeamCompetitionService::class)->saveGroups($modality, [['teams' => []]]))->toThrow(ValidationException::class);
});

it('sends configured relay distance and player change thresholds to the marker', function () {
    [$modality, $competition, $match, $lines] = teamMarkerFixture();
    $service = app(\App\Services\TeamCompetitionService::class);
    $service->saveConfiguration($modality, ['zones' => ['targets' => ['single_1' => 60, 'single_2' => 60, 'double' => 60, 'relay' => 120], 'tables' => 2]]);
    $service->saveResult($modality, $match['id'], ['double' => [60, 30]], $lines);
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([])]);
    app(\App\Services\TeamMarkerService::class)->send($modality, $match['id'], 'relay');
    $payload = $competition->fresh()->state['matches'][0]['markers']['relay']['payload'];
    expect($payload['pointsPerSet'])->toBe(120)
        ->and($payload['players'][0]['relaySegment'])->toBe(30)
        ->and($payload['players'][1]['relaySegment'])->toBe(30);
});

it('imports a completed marker rubber once and uses relay order with the group target', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $markers = app(\App\Services\TeamMarkerService::class);
    $assignment = null;
    \Illuminate\Support\Facades\Http::fake(function ($request) use (&$assignment) {
        return \Illuminate\Support\Facades\Http::response($request->method() === 'GET'
            ? ['matches' => [['id' => $assignment['id'], 'table' => 2, 'status' => 'completed', 'sets' => [[100, 82]]]]] : []);
    });
    $markers->send($modality, $match['id'], 'double');
    $assignment = $competition->fresh()->state['matches'][0]['markers']['double'];
    expect($markers->refresh($modality))->toBe(1)->and($markers->refresh($modality))->toBe(0);
    $state = $competition->fresh()->state;
    expect($state['matches'][0]['result']['scores']['double'])->toBe([100, 82]);
    $markers->send($modality, $match['id'], 'relay');
    $payload = $competition->fresh()->state['matches'][0]['markers']['relay']['payload'];
    expect($payload['pointsPerSet'])->toBe(160)->and($payload['players'][0]['relaySegment'])->toBe(40)
        ->and($payload['players'][0]['members'])->toHaveCount(4)
        ->and($payload['players'][0]['members'][0])->toBe(\App\Models\Player::find($state['matches'][0]['lineups'][0][4])->full_name);
});

it('keeps a failed marker reservation for retry and unlocks it only after cancellation', function () {
    [$modality, $competition, $match] = teamMarkerFixture();
    $markers = app(\App\Services\TeamMarkerService::class);
    $reject = true;
    \Illuminate\Support\Facades\Http::fake(function () use (&$reject) { return $reject
        ? \Illuminate\Support\Facades\Http::response(['error' => 'Mesa ocupada'], 409)
        : \Illuminate\Support\Facades\Http::response([]); });
    expect(fn () => $markers->send($modality, $match['id'], 'single_1'))->toThrow(\RuntimeException::class);
    $assignment = $competition->fresh()->state['matches'][0]['markers']['single_1'];
    expect($assignment['status'])->toBe('pending');
    expect(fn () => app(\App\Services\TeamCompetitionService::class)->saveSchedule($modality, $match['id'], []))->toThrow(ValidationException::class);
    $reject = false;
    $markers->cancel($modality, $match['id'], 'single_1');
    app(\App\Services\TeamCompetitionService::class)->saveSchedule($modality, $match['id'], []);
    expect($competition->fresh()->state['matches'][0]['markers']['single_1']['status'])->toBe('cancelled');
});

it('registers a named team as one inscription with four players and optional reserves', function () {
    [$modality, $teams] = teamCompetitionFixture(2);
    expect($teams)->toHaveCount(2)->and($teams[0]->competition_name)->toBe('Equipo 1')
        ->and($teams[0]->participants()->count())->toBe(4);
    $teams[0]->update(['reserve_player_ids' => [9,10]]);
    expect($teams[0]->fresh()->reserve_player_ids)->toBe([9,10]);
    expect(fn () => $teams[0]->update(['reserve_player_ids' => [1]]))->toThrow(ValidationException::class);
});

it('supports six qualifiers with byes and requires synchronized quarterfinal schedules', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(6); $service = app(\App\Services\TeamCompetitionService::class);
    $groups = $teams->chunk(2)->map(fn ($pair, $index) => ['name' => 'Zona '.$index, 'teams' => $pair->pluck('id')->all()])->values()->all();
    $competition = $service->saveGroups($modality, $groups);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    foreach ($competition->state['matches'] as $match) saveTeamMatch($modality, $match);
    $service->change($modality, function (&$state) use ($teams) { $state['seed_order'] = $teams->pluck('id')->all(); });
    $competition = $service->createKnockout($modality);
    $quarterfinals = collect($competition->state['knockout'])->where('round', 0)->where('bye', false)->values();
    expect(collect($competition->state['knockout'])->where('bye', true))->toHaveCount(2)
        ->and($quarterfinals)->toHaveCount(2);
    $service->saveSchedule($modality, $quarterfinals[0]['id'], ['single_1' => ['table' => 1, 'starts_at' => '2027-04-17 15:00:00']]);
    expect(fn () => $service->saveSchedule($modality, $quarterfinals[1]['id'], ['single_1' => ['table' => 2, 'starts_at' => '2027-04-17 15:30:00']]))->toThrow(ValidationException::class);
    $service->saveSchedule($modality, $quarterfinals[1]['id'], ['single_1' => ['table' => 2, 'starts_at' => '2027-04-17 15:00:00']]);
    foreach (array_keys($competition->fresh()->state['knockout']) as $index) {
        $match = $competition->fresh()->state['knockout'][$index];
        if (! $match['bye']) saveTeamMatch($modality, $match, true);
    }
    expect(array_column($service->finalRanking($competition->fresh()->state), 'final_place'))->toBe([1, 2, 3, 3, 5, 5]);
});

it('requires a team name and rejects a reserve already registered on another team', function () {
    [$modality, $teams] = teamCompetitionFixture(2);
    expect(fn () => $teams[0]->update(['team_name' => ' ']))->toThrow(ValidationException::class);
    expect(fn () => $teams[0]->fresh()->update(['reserve_player_ids' => [5]]))->toThrow(ValidationException::class);
});

it('creates round robin groups of teams and assigns one schedule per team inscription', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [
        ['name' => 'A', 'teams' => $teams->take(3)->pluck('id')->all()], ['name' => 'B', 'teams' => $teams->skip(3)->pluck('id')->all()],
    ]);
    expect($competition->state['matches'])->toBeEmpty();
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    expect($competition->state['matches'])->toHaveCount(6)
        ->and(TournamentRegistration::where('tournament_slot_id', $slot->id)->count())->toBe(6)
        ->and($teams[0]->participants()->count())->toBe(4);
});

it('requires a separate valid formation in every encounter and locks players of completed games', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(3); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->pluck('id')->all()]]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    $match = $competition->state['matches'][0];
    expect(fn () => $service->saveResult($modality, $match['id'], [], []))->toThrow(ValidationException::class);
    saveTeamMatch($modality, $match);
    $state = $competition->fresh()->state;
    expect($state['matches'][0]['result']['sets'])->toBe([5,0])->and(isset($state['matches'][1]['lineups']))->toBeFalse();
    $lineups = $state['matches'][0]['lineups']; [$lineups[0][0], $lineups[0][1]] = [$lineups[0][1], $lineups[0][0]];
    expect(fn () => $service->saveResult($modality, $match['id'], $state['matches'][0]['result']['scores'], $lineups))->toThrow(ValidationException::class);
});

it('pairs first against second from the other zone regardless of the general ranking', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(4);
    $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [
        ['name' => 'Zona A', 'teams' => $teams->take(2)->pluck('id')->all()],
        ['name' => 'Zona B', 'teams' => $teams->skip(2)->pluck('id')->all()],
    ]);
    $preview = $service->knockoutDisplay($competition->state);
    expect(array_column(array_slice($preview, 0, 2), 'seed_labels'))->toBe([['1.º Zona A', '2.º Zona B'], ['1.º Zona B', '2.º Zona A']]);
    $service->saveSchedule($modality, $preview[0]['id'], ['single_1' => ['starts_at' => '2027-04-19 10:00:00']]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    saveTeamMatch($modality, $competition->state['matches'][0]);
    $partial = $competition->fresh()->state;
    $partialPreview = $service->knockoutDisplay($partial);
    expect($partial['knockout'])->toBe([])
        ->and(array_column(array_slice($partialPreview, 0, 2), 'teams'))->toBe([[$teams[0]->id, null], [null, $teams[1]->id]])
        ->and($partialPreview[0]['id'])->toBe($preview[0]['id']);
    saveTeamMatch($modality, $competition->state['matches'][1]);
    $current = $competition->fresh()->state;
    expect($service->rankedTeams($current)['ready'])->toBeFalse()
        ->and(array_column(array_slice($current['knockout'], 0, 2), 'teams'))->toBe([[$teams[0]->id, $teams[3]->id], [$teams[2]->id, $teams[1]->id]])
        ->and($current['knockout'][0]['id'])->toBe($preview[0]['id'])
        ->and($current['knockout'][0]['schedule']['single_1']['starts_at'])->toBe('2027-04-19 10:00:00');
    $current['knockout'][0]['teams'] = [$teams[0]->id, $teams[1]->id];
    $current['knockout'][1]['teams'] = [$teams[2]->id, $teams[3]->id];
    unset($current['knockout_pairing']);
    $competition->update(['state' => $current, 'is_public' => true]);
    $this->get(route('team-competition.public', $competition->public_slug))->assertOk();
    $corrected = $competition->fresh()->state;
    expect($corrected['knockout'][0]['teams'])->toBe([$teams[0]->id, $teams[3]->id])
        ->and($corrected['knockout'][0]['id'])->toBe($preview[0]['id'])
        ->and($corrected['knockout'][0]['schedule']['single_1']['starts_at'])->toBe('2027-04-19 10:00:00');
    unset($corrected['knockout_pairing']);
    $corrected['knockout'][0]['calls']['single_1'] = ['status' => 'called'];
    $competition->update(['state' => $corrected]);
    expect($service->needsKnockoutUpdate($corrected))->toBeFalse();
    $service->change($modality, function (&$state) {});
    expect($competition->fresh()->state['knockout'])->toBe($corrected['knockout']);
});

it('crosses adjacent zone pairs and keeps teams from the same zone in opposite bracket halves', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(8);
    $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, $teams->chunk(2)->map(fn ($pair, $index) => ['name' => 'Zona '.chr(65 + $index), 'teams' => $pair->pluck('id')->all()])->values()->all());
    $preview = $service->knockoutDisplay($competition->state);
    expect(array_column(array_slice($preview, 0, 4), 'seed_labels'))->toBe([
        ['1.º Zona A', '2.º Zona B'], ['1.º Zona C', '2.º Zona D'], ['1.º Zona B', '2.º Zona A'], ['1.º Zona D', '2.º Zona C'],
    ]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    foreach ($competition->state['matches'] as $match) saveTeamMatch($modality, $match);
    $first = array_slice($competition->fresh()->state['knockout'], 0, 4);
    expect(array_column($first, 'teams'))->toBe([
        [$teams[0]->id, $teams[3]->id], [$teams[4]->id, $teams[7]->id], [$teams[2]->id, $teams[1]->id], [$teams[6]->id, $teams[5]->id],
    ]);
});

it('advances every qualifier through cross zone brackets with five groups and byes', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(10);
    $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, $teams->chunk(2)->map(fn ($pair, $i) => ['name' => 'Zona '.chr(65 + $i), 'teams' => $pair->pluck('id')->all()])->values()->all());
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    foreach ($competition->state['matches'] as $match) saveTeamMatch($modality, $match);
    $firstRound = collect($competition->fresh()->state['knockout'])->where('round', 0);
    expect($firstRound)->toHaveCount(8)->and($firstRound->where('bye', true))->toHaveCount(6)
        ->and($firstRound->flatMap(fn ($match) => $match['teams'])->filter()->unique()->count())->toBe(10);
    foreach (array_keys($competition->fresh()->state['knockout']) as $index) {
        $match = $competition->fresh()->state['knockout'][$index];
        if (! $match['bye']) saveTeamMatch($modality, $match, true);
    }
    $ranking = $service->finalRanking($competition->fresh()->state);
    expect($ranking)->toHaveCount(10)->and($ranking[0]['final_place'])->toBe(1);
});

it('qualifies two per group, crosses zones and produces the final team classification', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->take(3)->pluck('id')->all()], ['name' => 'B', 'teams' => $teams->skip(3)->pluck('id')->all()]]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    foreach ($competition->state['matches'] as $match) saveTeamMatch($modality, $match);
    // The general order is independent from the crossings between zones.
    $service->change($modality, function (&$state) use ($teams) { $state['seed_order'] = $teams->pluck('id')->all(); });
    $competition = $service->createKnockout($modality);
    expect($competition->state['knockout'])->toHaveCount(3);
    for ($index = 0; $index < 3; $index++) saveTeamMatch($modality, $competition->fresh()->state['knockout'][$index], true);
    $ranking = $service->finalRanking($competition->fresh()->state);
    expect(array_column($ranking, 'final_place'))->toBe([1,2,3,3,5,6]);
    expect(fn () => $service->resetKnockout($modality))->toThrow(ValidationException::class);
});

it('stores individual tables and times allowing relay on a different table while preventing booking conflicts', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(3); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->pluck('id')->all()]]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    $matches = $competition->state['matches'];
    $schedule = ['single_1' => ['table' => 1, 'starts_at' => '2027-04-17 10:00:00'],
        'single_2' => ['table' => 2, 'starts_at' => '2027-04-17 10:00:00'],
        'double' => ['table' => 3, 'starts_at' => '2027-04-17 11:00:00'],
        'relay' => ['table' => 3, 'starts_at' => '2027-04-17 12:00:00']];
    $service->saveSchedule($modality, $matches[0]['id'], $schedule);
    expect($competition->fresh()->state['matches'][0]['schedule']['single_2']['table'])->toBe(2);
    expect(fn () => $service->saveSchedule($modality, $matches[1]['id'], ['single_1' => $schedule['single_1']]))->toThrow(ValidationException::class);
    $schedule['relay']['table'] = 4;
    $service->saveSchedule($modality, $matches[0]['id'], $schedule);
    expect($competition->fresh()->state['matches'][0]['schedule']['relay']['table'])->toBe(4);
});

it('saves a formation before results without assuming the formation of the next encounter', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(3); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->pluck('id')->all()]]);
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    $match = $competition->state['matches'][0]; $indexed = $teams->keyBy('id'); $lines = [];
    foreach ($match['teams'] as $id) { $ids = $indexed[$id]->participantIds(); $lines[] = [...array_reverse($ids), ...$ids]; }
    $service->saveResult($modality, $match['id'], [], $lines);
    $state = $competition->fresh()->state;
    expect($state['matches'][0]['lineups'])->toBe($lines)
        ->and($state['matches'][0]['result']['complete'])->toBeFalse()
        ->and(isset($state['matches'][1]['lineups']))->toBeFalse();
});

it('keeps the public team competition private until the organizer publishes it', function () {
    [$modality, $teams, $slot] = teamCompetitionFixture(3); $service = app(\App\Services\TeamCompetitionService::class);
    $competition = $service->saveGroups($modality, [['name' => 'A', 'teams' => $teams->pluck('id')->all()]]);
    $this->get(route('team-competition.public', $competition->public_slug))->assertNotFound();
    $competition = $service->confirmGroups($modality, array_column($competition->state['groups'], 'id'), $slot->id);
    $competition->update(['is_public' => true]);
    $this->get(route('team-competition.public', $competition->public_slug))->assertOk()->assertSee('Equipo 1')->assertSee('Equipo 2')->assertDontSee('wire:click');
});

class RegistrationPlayersFieldHarness extends \Livewire\Component implements \Filament\Schemas\Contracts\HasSchemas
{
    use \Filament\Schemas\Concerns\InteractsWithSchemas;

    public ?array $data = [];
    public array $saved = [];

    public function mount(int $modalityId, array $players): void
    {
        $this->form->fill(['tournament_modality_id' => $modalityId, 'player_ids' => $players]);
    }

    public function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        $definition = \App\Filament\Resources\TournamentRegistrations\Schemas\TournamentRegistrationForm::configure(
            \Filament\Schemas\Schema::make($this), null,
        );
        $players = collect($definition->getComponents(withHidden: true))->first(fn ($component) => $component->getName() === 'player_ids');

        return $schema->components([\Filament\Forms\Components\Hidden::make('tournament_modality_id'), $players])->statePath('data');
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();
    }

    public function render(): string { return '<div></div>'; }
}

it('loads an existing individual player in a single select and saves the model array format', function () {
    $component = \Livewire\Livewire::test(RegistrationPlayersFieldHarness::class, ['modalityId' => 2, 'players' => [1]]);
    expect($component->instance()->form->getComponents()[1]->isMultiple())->toBeFalse();
    $component->assertSet('data.player_ids', 1)->call('save')->assertHasNoErrors();
    expect(array_map('intval', $component->get('saved')['player_ids']))->toBe([1]);
});

it('retains multiple selection and validates the exact size for pairs', function () {
    $component = \Livewire\Livewire::test(RegistrationPlayersFieldHarness::class, ['modalityId' => 1, 'players' => [1, 2]]);
    expect($component->instance()->form->getComponents()[1]->isMultiple())->toBeTrue();
    $component->call('save')->assertHasNoErrors();
    expect(array_map('intval', $component->get('saved')['player_ids']))->toBe([1, 2]);
    $component->set('data.player_ids', [1])->call('save')->assertHasErrors(['data.player_ids']);
});

it('hides schedules and allows registration without choosing one when the tournament defers them to zones', function () {
    Schema::table('tournaments', function (Blueprint $table) { $table->boolean('registration_selects_slot')->default(true); });
    DB::table('tournaments')->where('id', 1)->update(['registration_selects_slot' => false]);
    $modality = \App\Models\TournamentModality::findOrFail(1);
    $availability = app(\App\Services\TournamentSlotAvailability::class);
    expect($availability->options($modality))->toBe(['requires_slot' => false, 'slots' => []]);
    $availability->assertAvailable($modality, null);
    expect(fn () => $availability->assertAvailable($modality, 1))->toThrow(ValidationException::class);
});

it('defaults approval only for the creator or super administrator and keeps paid tournaments pending', function () {
    $creator = Mockery::mock(\App\Models\User::class)->makePartial();
    $creator->forceFill(['id' => 12]);
    $creator->shouldReceive('hasRole')->with('super-admin')->andReturn(false);
    $admin = Mockery::mock(\App\Models\User::class)->makePartial();
    $admin->forceFill(['id' => 13]);
    $admin->shouldReceive('hasRole')->with('super-admin')->andReturn(true);
    $other = Mockery::mock(\App\Models\User::class)->makePartial();
    $other->forceFill(['id' => 14]);
    $other->shouldReceive('hasRole')->with('super-admin')->andReturn(false);
    $tournament = (new \App\Models\Tournament)->forceFill(['created_by' => 12, 'is_payment_enabled' => false]);
    expect($tournament->registrationDefaultStatus($creator))->toBe('aprobado')
        ->and($tournament->registrationDefaultStatus($admin))->toBe('aprobado')
        ->and($tournament->registrationDefaultStatus($other))->toBe('aprobado')
        ->and($tournament->registrationDefaultStatus(null))->toBe('aprobado');
    $tournament->is_payment_enabled = true;
    expect($tournament->registrationDefaultStatus($creator))->toBe('pendiente')
        ->and($tournament->registrationDefaultStatus($admin))->toBe('pendiente');
});

it('migrates existing tournaments preserving schedule choice and recovering the recorded creator', function () {
    Schema::create('users', function (Blueprint $table) { $table->id(); });
    Schema::create('tournament_regulation_audits', function (Blueprint $table) {
        $table->id(); $table->unsignedBigInteger('tournament_id'); $table->unsignedBigInteger('user_id'); $table->string('operation');
    });
    DB::table('users')->insert(['id' => 12]);
    DB::table('tournament_regulation_audits')->insert(['tournament_id' => 1, 'user_id' => 12, 'operation' => 'create']);
    $migration = require database_path('migrations/2026_12_06_120000_add_preliminary_zone_registration_settings.php');
    $migration->up();
    expect((bool) DB::table('tournaments')->where('id', 1)->value('registration_selects_slot'))->toBeTrue()
        ->and((int) DB::table('tournaments')->where('id', 1)->value('created_by'))->toBe(12);
    $migration->down();
    expect(Schema::hasColumn('tournaments', 'registration_selects_slot'))->toBeFalse();
});

it('requires the exact number of participants and occupies one registration', function () {
    expect(fn () => TournamentRegistration::query()->create([
        'tournament_id' => 1,
        'tournament_modality_id' => 1,
        'tournament_slot_id' => 1,
        'player_ids' => [1],
    ]))->toThrow(ValidationException::class);

    $registration = TournamentRegistration::query()->create([
        'tournament_id' => 1,
        'tournament_modality_id' => 1,
        'tournament_slot_id' => 1,
        'player_ids' => [1, 2],
        'points' => 25,
    ]);

    expect(TournamentSlot::query()->findOrFail(1)->occupiedPlaces())->toBe(1)
        ->and($registration->fresh('participants')->participantIds())->toBe([1, 2]);
});

it('prevents duplicates in one modality and permits an independent registration in another', function () {
    TournamentRegistration::query()->create(['tournament_id' => 1, 'tournament_modality_id' => 1, 'player_ids' => [1, 2]]);

    expect(fn () => TournamentRegistration::query()->create([
        'tournament_id' => 1,
        'tournament_modality_id' => 1,
        'player_ids' => [3, 2],
    ]))->toThrow(ValidationException::class);

    $otherModality = TournamentRegistration::query()->create([
        'tournament_id' => 1,
        'tournament_modality_id' => 2,
        'player_ids' => [2],
    ]);

    expect($otherModality->fresh('participants')->participantIds())->toBe([2]);
});

it('automatically assigns the only modality in the tournament', function () {
    DB::table('tournament_modalities')->where('id', 2)->delete();

    $registration = TournamentRegistration::query()->create([
        'tournament_id' => 1,
        'player_ids' => [1, 2],
    ]);

    expect($registration->tournament_modality_id)->toBe(1)
        ->and($registration->fresh('participants')->participantIds())->toBe([1, 2]);
});

it('hides full slots and rejects both stale choices and missing required schedules', function () {
    Schema::table('tournament_slots', function (Blueprint $table) { $table->string('name')->default('Turno'); $table->dateTime('starts_at')->nullable(); $table->boolean('is_active')->default(true); });
    DB::table('tournament_slots')->where('id', 1)->update(['max_players' => 1]);
    DB::table('tournament_registrations')->insert(['id' => 1, 'tournament_id' => 1, 'tournament_modality_id' => 1, 'tournament_slot_id' => 1, 'player_id' => 1, 'status' => 'pendiente']);
    $availability = app(\App\Services\TournamentSlotAvailability::class);
    $modality = \App\Models\TournamentModality::findOrFail(1);
    expect($availability->options($modality))->toBe(['requires_slot' => true, 'slots' => []]);
    expect(fn() => $availability->assertAvailable($modality, 1))->toThrow(ValidationException::class);
    expect(fn() => $availability->assertAvailable($modality, null))->toThrow(ValidationException::class);
    DB::table('tournament_registrations')->where('id', 1)->update(['status' => 'denegado']);
    expect($availability->options($modality)['slots'][0]['remaining'])->toBe(1);
    DB::table('tournament_slots')->where('id', 1)->update(['is_active' => false]);
    expect($availability->options($modality)['slots'])->toBe([]);
});

it('rechecks capacity for successive clients and when editing an existing registration', function () {
    DB::table('tournament_slots')->where('id', 1)->update(['tournament_modality_id' => 2, 'max_players' => 1]);
    $first = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'tournament_slot_id' => 1, 'player_ids' => [1]]);
    expect(fn() => TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'tournament_slot_id' => 1, 'player_ids' => [2]]))->toThrow(ValidationException::class);
    DB::table('tournament_slots')->insert(['id' => 2, 'tournament_id' => 1, 'tournament_modality_id' => 2, 'max_players' => 1]);
    $second = TournamentRegistration::create(['tournament_id' => 1, 'tournament_modality_id' => 2, 'tournament_slot_id' => 2, 'player_ids' => [2]]);
    expect(fn() => $first->update(['tournament_slot_id' => 2]))->toThrow(ValidationException::class);
    expect($first->fresh()->tournament_slot_id)->toBe(1)->and($second->fresh()->tournament_slot_id)->toBe(2)
        ->and(TournamentRegistration::count())->toBe(2);
});

it('rechecks a rejected registration before restoring it without blocking rejection when player eligibility changes', function () {
    DB::table('tournament_slots')->where('id',1)->update(['tournament_modality_id'=>2,'max_players'=>1]);
    $rejected = TournamentRegistration::create(['tournament_id'=>1,'tournament_modality_id'=>2,'tournament_slot_id'=>1,'player_ids'=>[1],'status'=>'rechazado']);
    $active = TournamentRegistration::create(['tournament_id'=>1,'tournament_modality_id'=>2,'tournament_slot_id'=>1,'player_ids'=>[2]]);
    expect(fn() => $rejected->update(['status'=>'pendiente']))->toThrow(ValidationException::class);
    DB::table('players')->where('id',2)->update(['is_enabled_to_compete'=>false]);
    $active->update(['status'=>'rechazado']);
    expect(TournamentSlot::find(1)->occupiedPlaces())->toBe(0);
});
