<?php

use App\Models\TournamentRegistration;
use App\Models\TournamentSlot;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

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
        ->and($tournament->registrationDefaultStatus($other))->toBe('pendiente')
        ->and($tournament->registrationDefaultStatus(null))->toBe('pendiente');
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
