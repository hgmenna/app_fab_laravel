<?php

use App\Models\Category;
use App\Models\City;
use App\Models\Club;
use App\Models\Country;
use App\Models\Discipline;
use App\Models\State;
use App\Models\Tournament;
use App\Models\TournamentRegulationSetting;
use App\Models\TournamentType;
use App\Models\User;
use App\Services\TournamentRegulationService;
use App\Services\TournamentRegulationWorkflow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach (['tournaments', 'tournament_regulation_settings', 'tournament_types', 'categories', 'clubs', 'cities', 'states', 'countries', 'disciplines'] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('countries', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('iso2');
        $table->string('iso3');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('states', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('country_id');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('cities', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('country_id');
        $table->unsignedBigInteger('state_id');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('clubs', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('address')->nullable();
        $table->unsignedBigInteger('city_id');
        $table->timestamps();
    });
    Schema::create('disciplines', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->boolean('active')->default(true);
        $table->string('affiliation_mode')->default('provincial');
        $table->unsignedBigInteger('direct_federation_id')->nullable();
        $table->timestamps();
    });
    Schema::create('categories', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('discipline_id')->nullable();
        $table->string('name');
        $table->string('code')->nullable();
        $table->unsignedInteger('order')->default(0);
        $table->timestamps();
    });
    Schema::create('tournament_types', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('discipline_id');
        $table->string('name');
        $table->string('code')->nullable();
        $table->string('participation_mode')->default('individual');
        $table->boolean('is_official')->default(false);
        $table->boolean('exclusive_during_dates')->default(false);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('tournament_regulation_settings', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('discipline_id');
        $table->boolean('enabled')->default(true);
        $table->decimal('minimum_distance_km', 8, 2)->nullable();
        $table->boolean('check_non_official_distance')->default(true);
        $table->boolean('block_non_official_against_official_same_state')->default(true);
        $table->boolean('check_club_category_quota')->default(false);
        $table->unsignedSmallInteger('max_non_official_tournaments_per_category')->nullable();
        $table->unsignedSmallInteger('club_category_period_months')->nullable();
        $table->date('effective_from')->nullable();
        $table->date('effective_until')->nullable();
        $table->text('notes')->nullable();
        $table->timestamps();
    });
    Schema::create('tournaments', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->unsignedBigInteger('discipline_id');
        $table->unsignedBigInteger('tournament_type_id');
        $table->unsignedTinyInteger('stage_number')->nullable();
        $table->string('venue_type')->default('club');
        $table->date('start_date');
        $table->date('end_date')->nullable();
        $table->string('status')->default('draft');
        $table->unsignedBigInteger('venue_id');
        $table->json('categories');
        $table->json('manual_route_checks')->nullable();
        $table->timestamps();
    });

    $country = Country::query()->forceCreate([
        'name' => 'Argentina', 'iso2' => 'AR', 'iso3' => 'ARG', 'is_active' => true,
    ]);
    $this->state = State::query()->create([
        'country_id' => $country->id, 'name' => 'Santa Fe', 'is_active' => true,
    ]);
    $city = City::query()->create([
        'country_id' => $country->id, 'state_id' => $this->state->id,
        'name' => 'Rosario', 'is_active' => true,
    ]);
    $this->clubA = Club::query()->create(['name' => 'Club A', 'address' => 'Calle 1 100', 'city_id' => $city->id]);
    $this->clubB = Club::query()->create(['name' => 'Club B', 'address' => 'Calle 2 200', 'city_id' => $city->id]);
    $this->discipline = Discipline::query()->create(['name' => '5 Quillas', 'code' => 'five_quillas', 'active' => true]);
    $this->category = Category::query()->create([
        'discipline_id' => $this->discipline->id, 'name' => 'Primera', 'code' => 'P', 'order' => 1,
    ]);
    $this->officialType = TournamentType::query()->create([
        'discipline_id' => $this->discipline->id, 'name' => 'Oficial', 'code' => 'OF',
        'participation_mode' => 'individual', 'is_official' => true, 'is_active' => true,
    ]);
    $this->nonOfficialType = TournamentType::query()->create([
        'discipline_id' => $this->discipline->id, 'name' => 'Amistad', 'code' => 'AM',
        'participation_mode' => 'individual', 'is_official' => false, 'is_active' => true,
    ]);
    TournamentRegulationSetting::query()->create([
        'discipline_id' => $this->discipline->id,
        'minimum_distance_km' => 150,
        'enabled' => true,
        'check_non_official_distance' => true,
        'block_non_official_against_official_same_state' => true,
    ]);
});

afterEach(function () {
    foreach (['tournaments', 'tournament_regulation_settings', 'tournament_types', 'categories', 'clubs', 'cities', 'states', 'countries', 'disciplines'] as $table) {
        Schema::dropIfExists($table);
    }
});

function regulationTournament(array $attributes): Tournament
{
    return Tournament::query()->create(array_merge([
        'name' => 'Existente',
        'discipline_id' => test()->discipline->id,
        'tournament_type_id' => test()->nonOfficialType->id,
        'start_date' => '2026-10-10',
        'end_date' => '2026-10-12',
        'status' => 'published',
        'venue_id' => test()->clubA->id,
        'categories' => [test()->category->id],
    ], $attributes));
}

function regulationCandidate(array $attributes): Tournament
{
    return (new Tournament)->forceFill(array_merge([
        'name' => 'Nuevo',
        'venue_type' => 'club',
        'discipline_id' => test()->discipline->id,
        'tournament_type_id' => test()->nonOfficialType->id,
        'start_date' => '2026-10-12',
        'end_date' => '2026-10-13',
        'status' => 'published',
        'venue_id' => test()->clubB->id,
        'categories' => [test()->category->id],
    ], $attributes));
}

it('shows distance verification while creating a tournament using categories selected in modalities', function () {
    regulationTournament([]);
    $state = regulationCandidate(['categories' => []])->getAttributes();
    $state['tournamentModalities'] = [
        'new-row' => ['categories' => [(string) $this->category->id]],
    ];
    $get = new class($state) extends \Filament\Schemas\Components\Utilities\Get {
        public function __construct(private array $values) {}
        public function __invoke(string|\Filament\Schemas\Components\Component $key = '', bool $isAbsolute = false): mixed
        {
            return $this->values[$key] ?? null;
        }
    };
    $schema = \App\Filament\Resources\Tournaments\Schemas\TournamentForm::configure(\Filament\Schemas\Schema::make());
    $tabs = $schema->getComponents(withHidden: true)[0]->getDefaultChildComponents();
    $tab = collect($tabs)->first(fn ($tab) => $tab->getLabel() === 'Verificación de distancias');
    $visibility = (new ReflectionProperty($tab, 'isVisible'))->getValue($tab);
    expect($visibility($get, null))->toBeTrue();
    $state['tournamentModalities'] = [];
    $emptyGet = new class($state) extends \Filament\Schemas\Components\Utilities\Get {
        public function __construct(private array $values) {}
        public function __invoke(string|\Filament\Schemas\Components\Component $key = '', bool $isAbsolute = false): mixed
        {
            return $this->values[$key] ?? null;
        }
    };
    expect($visibility($emptyGet, null))->toBeFalse();
});

it('blocks every overlapping tournament when either type is exclusive', function () {
    $this->officialType->update(['exclusive_during_dates' => true]);
    regulationTournament(['tournament_type_id' => $this->officialType->id]);

    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([]));

    expect($result->passes())->toBeFalse()
        ->and($result->conflicts[0]['rule'])->toBe('exclusive_dates');
});

it('blocks an official and a non official tournament in the same province and category', function () {
    regulationTournament(['tournament_type_id' => $this->officialType->id]);

    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([]));

    expect($result->passes())->toBeFalse()
        ->and($result->conflicts[0]['rule'])->toBe('official_same_state');
});

it('allows an official and a non official tournament in different provinces without distance verification', function () {
    regulationTournament(['tournament_type_id' => $this->officialType->id]);
    $country = Country::query()->firstOrFail();
    $otherState = State::query()->create([
        'country_id' => $country->id,
        'name' => 'Entre Ríos',
        'is_active' => true,
    ]);
    $otherCity = City::query()->create([
        'country_id' => $country->id,
        'state_id' => $otherState->id,
        'name' => 'Paraná',
        'is_active' => true,
    ]);
    $otherClub = Club::query()->create([
        'name' => 'Club Paraná',
        'address' => 'Calle Paraná 100',
        'city_id' => $otherCity->id,
    ]);
    $candidate = regulationCandidate(['venue_id' => $otherClub->id]);

    $result = (new TournamentRegulationService)->evaluate($candidate);
    $distanceOptions = (new TournamentRegulationService)->distanceVerificationTournaments($candidate);

    expect($result->passes())->toBeTrue()
        ->and($result->conflicts)->toBeEmpty()
        ->and($result->technicalDetails['distance_checks'])->toBeEmpty()
        ->and($distanceOptions)->toBeEmpty();
});

it('lists only non official tournaments actually involved in distance verification', function () {
    $official = regulationTournament([
        'name' => 'Oficial superpuesto',
        'tournament_type_id' => $this->officialType->id,
    ]);
    $outsideDates = regulationTournament([
        'name' => 'No oficial fuera de fecha',
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-02',
    ]);
    $otherCategory = Category::query()->create([
        'discipline_id' => $this->discipline->id,
        'name' => 'Segunda',
        'code' => 'S',
        'order' => 2,
    ]);
    $differentCategory = regulationTournament([
        'name' => 'No oficial de otra categoría',
        'categories' => [$otherCategory->id],
    ]);
    $firstInvolved = regulationTournament([
        'name' => 'Primer no oficial involucrado',
        'start_date' => '2026-10-10',
        'end_date' => '2026-10-12',
    ]);
    $secondInvolved = regulationTournament([
        'name' => 'Segundo no oficial involucrado',
        'start_date' => '2026-10-12',
        'end_date' => '2026-10-13',
    ]);

    $options = (new TournamentRegulationService)
        ->distanceVerificationTournaments(regulationCandidate([]));

    expect($options->pluck('id')->all())->toBe([$firstInvolved->id, $secondInvolved->id])
        ->and($options->pluck('id'))->not->toContain($official->id)
        ->and($options->pluck('id'))->not->toContain($outsideDates->id)
        ->and($options->pluck('id'))->not->toContain($differentCategory->id);
});

it('does not request distance checks when friendship tournaments do not overlap', function () {
    regulationTournament(['start_date' => '2026-10-10', 'end_date' => '2026-10-11']);
    regulationTournament(['start_date' => '2026-10-14', 'end_date' => null]);
    $candidate = regulationCandidate(['start_date' => '2026-10-12', 'end_date' => '2026-10-13']);
    $service = new TournamentRegulationService;

    expect($service->distanceVerificationTournaments($candidate))->toBeEmpty()
        ->and($service->evaluate($candidate)->passes())->toBeTrue()
        ->and($service->evaluate($candidate)->technicalDetails['distance_checks'])->toBeEmpty();
});

it('does not require checking the distance from a tournament to itself when editing', function () {
    $candidate = regulationTournament([]);
    $service = new TournamentRegulationService;

    expect($service->distanceVerificationTournaments($candidate))->toBeEmpty()
        ->and($service->evaluate($candidate)->passes())->toBeTrue();
});

it('allows two non exclusive official tournaments on the same dates regardless of province', function () {
    regulationTournament(['tournament_type_id' => $this->officialType->id]);

    $sameProvince = (new TournamentRegulationService)->evaluate(regulationCandidate([
        'tournament_type_id' => $this->officialType->id,
    ]));

    $country = Country::query()->firstOrFail();
    $otherState = State::query()->create([
        'country_id' => $country->id,
        'name' => 'Córdoba',
        'is_active' => true,
    ]);
    $otherCity = City::query()->create([
        'country_id' => $country->id,
        'state_id' => $otherState->id,
        'name' => 'Córdoba',
        'is_active' => true,
    ]);
    $otherClub = Club::query()->create([
        'name' => 'Club Córdoba',
        'address' => 'Calle Córdoba 100',
        'city_id' => $otherCity->id,
    ]);

    $differentProvince = (new TournamentRegulationService)->evaluate(regulationCandidate([
        'tournament_type_id' => $this->officialType->id,
        'venue_id' => $otherClub->id,
    ]));

    expect($sameProvince->passes())->toBeTrue()
        ->and($sameProvince->conflicts)->toBeEmpty()
        ->and($differentProvince->passes())->toBeTrue()
        ->and($differentProvince->conflicts)->toBeEmpty();
});

it('reloads the selected type and club when validating an edited tournament', function () {
    regulationTournament([
        'name' => 'Oficial existente',
        'tournament_type_id' => $this->officialType->id,
    ]);
    $record = regulationTournament([
        'name' => 'Torneo editado',
        'tournament_type_id' => $this->nonOfficialType->id,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-12',
        'venue_id' => $this->clubB->id,
    ]);
    $record->load(['type', 'venue.city.state.country']);

    $data = $record->getAttributes();
    $data['tournament_type_id'] = $this->officialType->id;
    $data['start_date'] = '2026-10-10';
    $data['end_date'] = '2026-10-12';

    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('hasRole')->with('super-admin')->once()->andReturn(false);

    [, $evaluation] = (new TournamentRegulationWorkflow(new TournamentRegulationService))
        ->validate($data, $user, 'update', $record);

    expect($evaluation->passes())->toBeTrue()
        ->and($evaluation->conflicts)->toBeEmpty();
});

it('blocks nearby non official tournaments using the driving distance', function () {
    regulationTournament([]);
    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([
        'manual_route_checks' => [[
            'conflicting_tournament_id' => 1,
            'distance_km' => 87.4,
            'evidence_path' => 'tournament-regulation-evidence/prueba.png',
            'checked_by' => 1,
            'checked_at' => now()->toIso8601String(),
        ]],
    ]));

    expect($result->passes())->toBeFalse()
        ->and($result->conflicts[0]['rule'])->toBe('minimum_distance')
        ->and($result->conflicts[0]['route']['distance_meters'])->toBe(87400);
});

it('requires a manual distance and evidence for every overlapping non official tournament', function () {
    regulationTournament([]);

    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([]));

    expect($result->passes())->toBeFalse()
        ->and($result->conflicts[0]['rule'])->toBe('manual_distance_required')
        ->and($result->conflicts[0]['route']['google_maps_url'])->toContain('google.com/maps/dir')
        ->and($result->conflicts[0]['route']['minimum_distance_meters'])->toBe(150000)
        ->and($result->conflicts[0]['province'])->toBe('Santa Fe');
});

it('allows scheduling a tournament without a venue and marks venue checks as pending', function () {
    regulationTournament([]);

    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([
        'venue_id' => null,
    ]));

    expect($result->passes())->toBeTrue()
        ->and($result->technicalDetails['venue_pending'])->toBeTrue()
        ->and($result->technicalDetails['distance_checks'])->toBeEmpty();
});

it('validates against overlapping tournaments that are still drafts', function () {
    regulationTournament(['status' => 'draft']);

    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([]));

    expect($result->passes())->toBeFalse()
        ->and($result->conflicts[0]['rule'])->toBe('manual_distance_required');
});

it('blocks a club that exceeds the configured non official tournament quota for a category', function () {
    TournamentRegulationSetting::query()->update([
        'check_club_category_quota' => true,
        'max_non_official_tournaments_per_category' => 2,
        'club_category_period_months' => 6,
    ]);
    regulationTournament([
        'name' => 'Primer torneo del club',
        'venue_id' => $this->clubA->id,
        'start_date' => '2027-01-10',
        'end_date' => '2027-01-11',
    ]);
    regulationTournament([
        'name' => 'Segundo torneo del club',
        'venue_id' => $this->clubA->id,
        'start_date' => '2027-04-10',
        'end_date' => '2027-04-11',
    ]);

    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([
        'venue_id' => $this->clubA->id,
        'start_date' => '2027-06-10',
        'end_date' => '2027-06-11',
    ]));

    $conflict = collect($result->conflicts)->firstWhere('rule', 'club_category_quota');

    expect($result->passes())->toBeFalse()
        ->and($conflict)->not->toBeNull()
        ->and($conflict['quota']['category'])->toBe('Primera')
        ->and($conflict['quota']['maximum_allowed'])->toBe(2)
        ->and($conflict['quota']['period_months'])->toBe(6)
        ->and($conflict['quota']['active_tournaments'])->toBe(2)
        ->and($conflict['quota']['total_with_candidate'])->toBe(3);
});

it('does not count official tournaments in the club category quota', function () {
    TournamentRegulationSetting::query()->update([
        'check_club_category_quota' => true,
        'max_non_official_tournaments_per_category' => 1,
        'club_category_period_months' => 6,
    ]);
    regulationTournament([
        'name' => 'Torneo oficial del club',
        'tournament_type_id' => $this->officialType->id,
        'venue_id' => $this->clubA->id,
        'start_date' => '2027-01-10',
        'end_date' => '2027-01-11',
    ]);

    $result = (new TournamentRegulationService)->evaluate(regulationCandidate([
        'venue_id' => $this->clubA->id,
        'start_date' => '2027-04-10',
        'end_date' => '2027-04-11',
    ]));

    expect($result->passes())->toBeTrue()
        ->and($result->conflicts)->toBeEmpty()
        ->and($result->technicalDetails['club_category_quota_checks'][0]['total_with_candidate'])->toBe(1);
});

it('releases the club category quota when a non official tournament has finished', function () {
    TournamentRegulationSetting::query()->update([
        'check_non_official_distance' => false,
        'check_club_category_quota' => true,
        'max_non_official_tournaments_per_category' => 1,
        'club_category_period_months' => 6,
    ]);
    regulationTournament([
        'name' => 'Torneo ya finalizado',
        'venue_id' => $this->clubA->id,
        'start_date' => '2026-08-10',
        'end_date' => '2026-08-11',
    ]);

    $candidate = regulationCandidate([
        'venue_id' => $this->clubA->id,
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-11',
    ]);
    $afterFinished = (new TournamentRegulationService)->evaluate($candidate);

    regulationTournament([
        'name' => 'Torneo todavía activo',
        'venue_id' => $this->clubA->id,
        'start_date' => '2026-09-20',
        'end_date' => '2026-12-20',
    ]);
    $withActiveTournament = (new TournamentRegulationService)->evaluate($candidate);

    expect($afterFinished->passes())->toBeTrue()
        ->and($afterFinished->conflicts)->toBeEmpty()
        ->and(collect($withActiveTournament->conflicts)->pluck('rule'))->toContain('club_category_quota');
});
