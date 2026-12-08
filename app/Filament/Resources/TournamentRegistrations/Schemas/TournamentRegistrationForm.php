<?php

namespace App\Filament\Resources\TournamentRegistrations\Schemas;

use App\Filament\Resources\TournamentRegistrations\TournamentRegistrationResource;
use App\Models\Category;
use App\Models\GeneralRanking;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentModality;
use App\Models\TournamentSlot;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/** Formulario común de inscripción parametrizado por torneo, modalidad y cantidad de integrantes. */
class TournamentRegistrationForm
{
    /**
     * Construye el esquema de campos del formulario y delega validaciones deportivas y persistencia al dominio.
     */
    public static function configure(Schema $schema, ?Tournament $tournament): Schema
    {
        return $schema->components([
            Select::make('tournament_id')->label('Torneo')->relationship(
                'tournament',
                'name',
                fn ($query) => Auth::user()?->scopeDisciplineQuery($query, 'Create:TournamentRegistration'),
            )->required()->live()
                ->hidden(fn ($livewire): bool => $tournament !== null || $livewire instanceof \Filament\Resources\Pages\ManageRelatedRecords || method_exists($livewire, 'getOwnerRecord'))
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $configurationId = self::singleModalityId(Tournament::find($state));
                    $set('tournament_modality_id', $configurationId);
                    $set('player_ids', self::requiredPlayers($configurationId) > 1 ? [] : null);
                    $set('team_name', null);
                    $set('reserve_player_ids', []);
                    $set('tournament_slot_id', null);
                    $set('status', Tournament::find($state)?->registrationDefaultStatus(Auth::user()) ?? 'pendiente');
                })->dehydrated(),
            Select::make('tournament_modality_id')->label('Modalidad')
                ->options(function (Get $get, $livewire) use ($tournament): array {
                    $selected = self::resolveTournament($get, $livewire, $tournament);

                    return $selected?->tournamentModalities()->with('modality')->get()
                        ->mapWithKeys(fn (TournamentModality $item): array => [$item->id => $item->modality->name])->all() ?? [];
                })
                ->afterStateHydrated(function (Select $component, Get $get, $livewire) use ($tournament): void {
                    if (blank($component->getState())) {
                        $component->state(self::singleModalityId(self::resolveTournament($get, $livewire, $tournament)));
                    }
                })
                ->hidden(fn (Get $get, $livewire): bool => self::modalityCount(self::resolveTournament($get, $livewire, $tournament)) === 1)
                ->required(fn (Get $get, $livewire): bool => self::modalityCount(self::resolveTournament($get, $livewire, $tournament)) > 1)
                ->live()->native(false)
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $set('player_ids', self::requiredPlayers($state) > 1 ? [] : null);
                    $set('team_name', null);
                    $set('reserve_player_ids', []);
                    $set('tournament_slot_id', null);
                }),
            TextInput::make('team_name')->label('Nombre del equipo')->maxLength(255)
                ->visible(fn (Get $get): bool => self::requiredPlayers($get('tournament_modality_id')) === 4)
                ->required(fn (Get $get): bool => self::requiredPlayers($get('tournament_modality_id')) === 4),
            Select::make('player_ids')->label('Integrantes')
                ->key(fn (Get $get): string => 'registration-players-'.($get('tournament_modality_id') ?? 'none'))
                ->multiple(fn (Get $get): bool => self::requiredPlayers($get('tournament_modality_id')) > 1)
                ->afterStateHydrated(function (Select $component, mixed $state): void {
                    if (! $component->isMultiple() && is_array($state)) {
                        $component->state($state[0] ?? null);
                    }
                })
                ->dehydrateStateUsing(fn (mixed $state): array => filled($state) ? (is_array($state) ? array_values($state) : [$state]) : [])
                ->searchable()->preload()->required()
                ->options(fn (Get $get): array => self::eligiblePlayers($get('tournament_modality_id')))
                ->minItems(fn (Get $get): ?int => self::requiredPlayers($get('tournament_modality_id')) > 1 ? self::requiredPlayers($get('tournament_modality_id')) : null)
                ->maxItems(fn (Get $get): ?int => self::requiredPlayers($get('tournament_modality_id')) > 1 ? self::requiredPlayers($get('tournament_modality_id')) : null)
                ->helperText(fn (Get $get): string => 'Seleccioná exactamente '.self::requiredPlayers($get('tournament_modality_id')).' integrante(s).'),
            Select::make('reserve_player_ids')->label('Suplentes del equipo')->multiple()->searchable()->preload()
                ->options(fn (Get $get): array => self::eligiblePlayers($get('tournament_modality_id')))
                ->visible(fn (Get $get): bool => self::requiredPlayers($get('tournament_modality_id')) === 4),
            Select::make('tournament_slot_id')->label('Horario')->options(function (Get $get): array {
                return TournamentSlot::query()->where('tournament_modality_id', $get('tournament_modality_id'))
                    ->where('is_active', true)->orderBy('starts_at')->get()->mapWithKeys(fn (TournamentSlot $slot): array => [
                        $slot->id => $slot->name.' — '.$slot->starts_at?->format(config('cliente.formato_fecha').' H:i').' ('.($slot->max_players - $slot->occupiedPlaces()).' cupos)',
                    ])->all();
            })->native(false)
                ->visible(fn (Get $get, $livewire): bool => self::resolveTournament($get, $livewire, $tournament)?->registrationSelectsSlot() ?? true),
            Select::make('status')->options(['pendiente' => 'Pendiente', 'aprobado' => 'Aprobado', 'ausente' => 'Ausente', 'rechazado' => 'Rechazado'])
                ->default(fn (Get $get, $livewire): string => self::resolveTournament($get, $livewire, $tournament)?->registrationDefaultStatus(Auth::user()) ?? 'pendiente')
                ->disabled(fn (): bool => ! (Auth::user()?->canGloballyOrInAnyDiscipline('UpdateStatusTournament') ?? false))->dehydrated(),
        ]);
    }

    /**
     * Resuelve el torneo del contexto anidado o de la selección del formulario.
     */
    private static function resolveTournament(Get $get, $livewire, ?Tournament $tournament): ?Tournament
    {
        if ($tournament) {
            return $tournament;
        }
        if (TournamentRegistrationResource::isNested($livewire)) {
            return $livewire->getOwnerRecord();
        }

        return Tournament::find($get('tournament_id'));
    }

    /**
     * Obtiene la cantidad de integrantes exigida por la configuración deportiva seleccionada.
     */
    private static function requiredPlayers(mixed $configurationId): int
    {
        return max(1, (int) (TournamentModality::with('modality')->find($configurationId)?->modality?->players_per_registration ?? 1));
    }

    /**
     * Cuenta las modalidades configuradas del torneo para decidir si se requiere selección explícita.
     */
    private static function modalityCount(?Tournament $tournament): int
    {
        return $tournament?->tournamentModalities()->count() ?? 0;
    }

    /**
     * Obtiene la modalidad única del torneo o deja la selección pendiente cuando existe más de una.
     */
    private static function singleModalityId(?Tournament $tournament): ?int
    {
        if (self::modalityCount($tournament) !== 1) {
            return null;
        }

        return $tournament?->tournamentModalities()->value('id');
    }

    /**
     * Construye las opciones de jugadores habilitados usando ranking y afiliación conforme a la modalidad.
     */
    public static function eligiblePlayers(mixed $configurationId): array
    {
        $configuration = TournamentModality::find($configurationId);
        if (! $configuration) {
            return [];
        }
        $categories = Category::whereIn('id', $configuration->categories ?? [])->get(['id', 'code']);
        if (self::requiredPlayers($configurationId) === 4) {
            $players = app(\App\Services\RegistrationPlayerCategory::class)->constrainTeamEligibility(
                Player::query()->where('is_enabled_to_compete', true), $categories,
            )->with('category')->orderBy('last_name')->orderBy('first_name')->get();
            $codes = app(\App\Services\RegistrationPlayerCategory::class)->codes($players);
            return $players->mapWithKeys(fn (Player $player): array => [$player->id => $player->full_name.' ('.($codes->get($player->id) ?: 'Sin categoría').')'])->all();
        }
        $permanent = $categories->whereNotIn('code', ['M', 'N'])->pluck('id');
        $rankingCodes = $categories->whereIn('code', ['M', 'N'])->pluck('code');

        return Player::query()->where('is_enabled_to_compete', true)->where(function ($query) use ($permanent, $rankingCodes): void {
            if ($permanent->isNotEmpty()) {
                $query->whereIn('category_id', $permanent);
            }
            if ($rankingCodes->isNotEmpty()) {
                $ranking = GeneralRanking::query()->select('player_id')->whereIn('category', $rankingCodes);
                $permanent->isNotEmpty() ? $query->orWhereIn('id', $ranking) : $query->whereIn('id', $ranking);
            }
        })->orderBy('last_name')->orderBy('first_name')->get()
            ->mapWithKeys(fn (Player $player): array => [$player->id => $player->full_name])->all();
    }
}
