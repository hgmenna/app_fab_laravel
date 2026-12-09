<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Filament\Resources\Tournaments\TournamentResource;
use App\Helpers\CompetitionViewVersion;
use App\Livewire\CompetitionOrganizationUpdates;
use App\Models\Category;
use App\Models\FiveQuillasCompetition;
use App\Models\FiveQuillasEntry;
use App\Models\FiveQuillasMatch;
use App\Models\MarkerTournamentLink;
use App\Models\User;
use App\Services\FiveQuillasCompetitionService;
use App\Services\MarkerApi;
use App\Services\TournamentMarkerService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use RuntimeException;

/**
 * Página operativa para organizar una competencia de cinco quillas y ejecutar sus acciones autorizadas.
 */
class ManageTournamentCompetition extends CompetitionPage
{
    use InteractsWithRecord;

    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentResource::class;

    /** Plantilla Blade que presenta el estado del componente o página. */
    protected string $view = 'filament.resources.tournaments.pages.manage-tournament-competition';

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Competencia';

    /** Versión de la estructura visual usada para detectar una vista operativa desactualizada. */
    #[Locked]
    public ?string $competitionLayoutVersion = null;

    /**
     * Construye la clave compartida para detectar cambios deportivos publicados en Organización.
     */
    private function competitionViewRevisionKey(): string
    {
        return CompetitionOrganizationUpdates::revisionKey((int) $this->record->getKey());
    }

    /**
     * Notifica las modificaciones persistidas después de ejecutar una acción de Organización.
     */
    protected function afterActionCalled(): void
    {
        $key = $this->competitionViewRevisionKey();
        parent::afterActionCalled();

        $this->publishCompetitionChange($key);
    }

    /**
     * Invalida la revisión compartida para que las otras vistas detecten una modificación del torneo.
     */
    private function publishCompetitionChange(string $key): void
    {
        $notify = static fn () => Cache::put($key, (string) Str::uuid(), now()->addDay());
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($notify);
        } else {
            $notify();
        }
    }

    /**
     * Solicita la actualización de las pantallas de Organización que muestran el mismo torneo.
     */
    public function refreshOrganizationForEveryone(): void
    {
        $this->publishCompetitionChange($this->competitionViewRevisionKey());
    }

    /**
     * Actualiza la vista operativa al recibir una revisión publicada por otro organizador.
     */
    #[On('competition-organization-changed')]
    public function refreshCompetitionView(): void
    {
        // Livewire vuelve a renderizar esta página con los datos persistidos.
    }

    /**
     * Carga el torneo solicitado, inicializa su competencia y verifica autorización.
     */
    public function mount(int|string $record): void
    {
        abort_unless(Filament::getCurrentPanel()?->getId() === 'admin', 403);

        $this->record = $this->resolveRecord($record);
        $this->record->loadMissing([
            'discipline', 'type.publicationFederation', 'slots',
            'venue.city.state.federation', 'externalVenueState.federation',
            'tournamentModalities.modality',
        ]);
        abort_unless($this->record->discipline?->code === 'five_quillas', 404);

        $user = Auth::user();
        abort_unless(
            $user instanceof User
            && $user->canAccessTournament('ManageTournamentCompetition', $this->record),
            403,
        );

        if ($this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->exists()
            && ! $this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', '!=', 4))->exists()) {
            $this->redirect(TournamentResource::getUrl('teamCompetition', ['record' => $this->record]));

            return;
        }

        // Incorpora cambios de inscripción realizados fuera de esta pantalla,
        // incluidos los ausentes que antes estaban pendientes o retirados.
        if ($competition = FiveQuillasCompetition::query()->where('tournament_id', $this->record->id)->first()) {
            app(FiveQuillasCompetitionService::class)->syncApprovedEntries($competition);
        }
    }

    /**
     * Compone el título visible de la página de organización.
     */
    public function getTitle(): string
    {
        return 'Organización · '.$this->record->name;
    }

    /**
     * Reutiliza el encabezado común del torneo en la página de Organización.
     */
    public function getHeading(): \Illuminate\View\View
    {
        return view('filament.resources.tournaments.pages.partials.competition-heading', ['title' => $this->getTitle()]);
    }

    /**
     * Define las acciones generales disponibles sobre el torneo.
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->connectMarkersAction(),
            Action::make('initialize')
                ->label(fn (): string => $this->competition() ? 'Actualizar inscriptos' : 'Iniciar organización')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->action(function (): void {
                    $competition = app(FiveQuillasCompetitionService::class)->initialize($this->record);
                    Notification::make()->success()->title('Competencia preparada')
                        ->body($competition->entries()->where('status', '!=', 'withdrawn')->count().' jugadores aprobados disponibles por horario.')
                        ->send();
                }),
            Action::make('publish')
                ->label('Configurar vista pública')
                ->icon('heroicon-o-eye')
                ->color('success')
                ->visible(false)
                ->fillForm(function (): array {
                    $competition = $this->competition();
                    $competition->loadMissing(['phases.groups']);

                    return [
                        'is_public' => (bool) $competition->is_public,
                        'phase_ids' => $competition->phases->where('is_public', true)->pluck('id')->map(fn ($id): string => (string) $id)->all(),
                        'zone_slot_keys' => $competition->phases->where('phase_type', 'zones')->flatMap->groups
                            ->where('is_public', true)->map(fn ($group): string => $group->tournament_slot_id ? 'slot_'.$group->tournament_slot_id : 'without_slot')->unique()->values()->all(),
                        'show_final_standings' => (bool) data_get($competition->settings, 'public.show_final_standings', true),
                    ];
                })
                ->schema([
                    Toggle::make('is_public')
                        ->label('Mostrar el desarrollo del torneo al público')
                        ->live()
                        ->helperText('Al desactivarlo, el acceso público completo queda oculto.'),
                    CheckboxList::make('phase_ids')
                        ->label('Fases visibles')
                        ->options(fn (): array => $this->competition()->phases()
                            ->where('is_enabled', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                        ->columns(2)
                        ->visible(fn (Get $get): bool => (bool) $get('is_public')),
                    CheckboxList::make('zone_slot_keys')
                        ->label('Horarios de zonas visibles')
                        ->options(function (): array {
                            $groups = $this->competition()->phases()->where('phase_type', 'zones')
                                ->with('groups.slot')->get()->flatMap->groups;

                            return $groups->groupBy(fn ($group): string => $group->tournament_slot_id ? 'slot_'.$group->tournament_slot_id : 'without_slot')
                                ->map(fn ($slotGroups, $key): string => $key === 'without_slot'
                                    ? 'Sin horario asignado'
                                    : ($slotGroups->first()?->slot?->name ?? 'Horario'))
                                ->all();
                        })
                        ->columns(2)
                        ->visible(fn (Get $get): bool => (bool) $get('is_public'))
                        ->helperText('Podés publicar un horario de zonas sin mostrar los demás.'),
                    Toggle::make('show_final_standings')
                        ->label('Mostrar la pestaña Posiciones finales')
                        ->default(true)
                        ->visible(fn (Get $get): bool => (bool) $get('is_public')),
                ])
                ->modalHeading('Vista pública del torneo')
                ->modalDescription('Elegí exactamente qué fases y horarios estarán disponibles para los usuarios.')
                ->modalWidth('3xl')
                ->action(function (array $data): void {
                    $competition = $this->competition();
                    $competition->loadMissing(['phases.groups']);
                    $publish = (bool) ($data['is_public'] ?? false);
                    $phaseIds = collect($data['phase_ids'] ?? [])->map(fn ($id): int => (int) $id);
                    $slotKeys = collect($data['zone_slot_keys'] ?? [])->map(fn ($key): string => (string) $key);
                    $settings = $competition->settings ?? [];
                    data_set($settings, 'public.show_final_standings', (bool) ($data['show_final_standings'] ?? false));

                    $competition->update([
                        'is_public' => $publish,
                        'status' => $publish && $competition->status === 'draft' ? 'published' : $competition->status,
                        'settings' => $settings,
                    ]);

                    $competition->phases->each(function ($phase) use ($publish, $phaseIds, $slotKeys): void {
                        $phasePublic = $publish && $phase->is_enabled && $phaseIds->contains((int) $phase->id);
                        $phase->update(['is_public' => $phasePublic]);
                        $phase->matches()->whereNull('group_id')->update(['is_public' => $phasePublic]);
                        $phase->groups->each(function ($group) use ($phase, $phasePublic, $slotKeys): void {
                            $slotKey = $group->tournament_slot_id ? 'slot_'.$group->tournament_slot_id : 'without_slot';
                            $groupPublic = $group->status !== 'draft' && $phasePublic && ($phase->phase_type !== 'zones' || $slotKeys->contains($slotKey));
                            $group->update(['is_public' => $groupPublic]);
                            $group->matches()->update(['is_public' => $groupPublic]);
                        });
                    });

                    Notification::make()->success()
                        ->title($publish ? 'Vista pública actualizada' : 'El desarrollo quedó oculto al público')
                        ->send();
                }),
            Action::make('broadcast')
                ->label('Configurar vista pública')
                ->icon('heroicon-o-eye')
                ->color('success')
                ->visible(fn (): bool => $this->competition() !== null)
                ->fillForm(function (): array {
                    $competition = $this->competition();
                    $competition->loadMissing(['phases.groups']);
                    $settings = (array) data_get($competition->settings, 'broadcast', []);

                    return [
                        'web_enabled' => (bool) $competition->is_public,
                        'web_phase_ids' => $competition->phases->where('is_public', true)->pluck('id')->map(fn ($id): string => (string) $id)->all(),
                        'web_zone_slot_keys' => $competition->phases->where('phase_type', 'zones')->flatMap->groups
                            ->where('is_public', true)->map(fn ($group): string => $group->tournament_slot_id ? 'slot_'.$group->tournament_slot_id : 'without_slot')->unique()->values()->all(),
                        'show_final_standings' => (bool) data_get($competition->settings, 'public.show_final_standings', true),
                        'enabled' => (bool) ($settings['enabled'] ?? false),
                        'all_phases' => (bool) ($settings['all_phases'] ?? true),
                        'phase_ids' => collect($settings['phase_ids'] ?? [])->map(fn ($id): string => (string) $id)->all(),
                        'all_zone_slots' => (bool) ($settings['all_zone_slots'] ?? empty($settings['zone_slot_keys'] ?? [])),
                        'zone_slot_keys' => collect($settings['zone_slot_keys'] ?? [])->map(fn ($key): string => (string) $key)->all(),
                        'final_sections' => $settings['final_sections'] ?? 'both',
                        'rotation_seconds' => (int) ($settings['rotation_seconds'] ?? 8),
                    ];
                })
                ->schema([
                    Checkbox::make('web_enabled')
                        ->label('Publicar resultados en la web')
                        ->helperText('Habilita la página pública del torneo.')
                        ->live(),
                    CheckboxList::make('web_phase_ids')
                        ->label('Fases visibles en la web')
                        ->options(fn (): array => $this->competition()->phases()
                            ->where('is_enabled', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                        ->columns(2)
                        ->visible(fn (Get $get): bool => (bool) $get('web_enabled')),
                    CheckboxList::make('web_zone_slot_keys')
                        ->label('Horarios de zonas visibles en la web')
                        ->options(fn (): array => $this->competition()->phases()->where('phase_type', 'zones')
                            ->with('groups.slot')->get()->flatMap->groups
                            ->groupBy(fn ($group): string => $group->tournament_slot_id ? 'slot_'.$group->tournament_slot_id : 'without_slot')
                            ->map(fn ($groups, $key): string => $key === 'without_slot' ? 'Sin horario asignado' : ($groups->first()?->slot?->name ?? 'Horario'))->all())
                        ->columns(2)
                        ->visible(fn (Get $get): bool => (bool) $get('web_enabled')),
                    Checkbox::make('show_final_standings')
                        ->label('Mostrar posiciones finales en la web')
                        ->visible(fn (Get $get): bool => (bool) $get('web_enabled')),
                    Checkbox::make('enabled')
                        ->label('Habilitar presentación para transmisión en vivo')
                        ->helperText('Activa la fuente de navegador de OBS en 1920 × 1080.')
                        ->live(),
                    Toggle::make('all_phases')
                        ->label('Rotar todas las fases publicadas')
                        ->default(true)
                        ->live()
                        ->visible(fn (Get $get): bool => (bool) $get('enabled')),
                    CheckboxList::make('phase_ids')
                        ->label('Fases incluidas en la transmisión')
                        ->options(fn (): array => $this->competition()->phases()
                            ->where('is_enabled', true)
                            ->orderBy('sort_order')->pluck('name', 'id')->all())
                        ->columns(2)
                        ->visible(fn (Get $get): bool => (bool) $get('enabled') && ! (bool) $get('all_phases')),
                    Select::make('final_sections')
                        ->label('Mostrar en Etapa final (OBS)')
                        ->options([
                            'both' => 'Emparejamientos y grilla final',
                            'pairings' => 'Solo emparejamientos',
                            'grid' => 'Solo grilla final',
                        ])
                        ->helperText('Se aplica cuando la etapa final tiene emparejamientos.')
                        ->default('both')
                        ->required()
                        ->visible(fn (Get $get): bool => (bool) $get('enabled')),
                    Toggle::make('all_zone_slots')
                        ->label('Rotar todos los horarios de zonas')
                        ->helperText('Genera una pantalla independiente para cada horario publicado y las recorre automáticamente.')
                        ->default(true)
                        ->live()
                        ->visible(fn (Get $get): bool => (bool) $get('enabled')),
                    CheckboxList::make('zone_slot_keys')
                        ->label('Horarios publicados incluidos')
                        ->options(function (): array {
                            $groups = $this->competition()->phases()->where('phase_type', 'zones')
                                ->with('groups.slot')->get()->flatMap->groups;

                            return $groups->groupBy(fn ($group): string => $group->tournament_slot_id ? 'slot_'.$group->tournament_slot_id : 'without_slot')
                                ->map(fn ($slotGroups, $key): string => $key === 'without_slot'
                                    ? 'Sin horario asignado'
                                    : ($slotGroups->first()?->slot?->name ?? 'Horario'))
                                ->all();
                        })
                        ->columns(2)
                        ->visible(fn (Get $get): bool => (bool) $get('enabled') && ! (bool) $get('all_zone_slots')),
                    TextInput::make('rotation_seconds')
                        ->label('Duración de cada pantalla')
                        ->suffix('segundos')
                        ->integer()->minValue(4)->maxValue(60)->required()
                        ->visible(fn (Get $get): bool => (bool) $get('enabled')),
                    Placeholder::make('broadcast_url')
                        ->label('URL para la fuente de navegador de OBS')
                        ->content(function (): HtmlString {
                            $url = route('five-quillas-competition.broadcast', ['slug' => $this->competition()->public_slug]);
                            $escaped = e($url);

                            return new HtmlString('<div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap"><code id="fq-broadcast-modal-url" style="flex:1;min-width:18rem;padding:.55rem .7rem;border-radius:.45rem;background:rgba(127,127,127,.12);overflow:auto">'.$escaped.'</code><button type="button" title="Copiar URL" onclick="navigator.clipboard.writeText(document.querySelector(\'#fq-broadcast-modal-url\').textContent.trim())" style="padding:.5rem .75rem;border:1px solid rgba(127,127,127,.35);border-radius:.45rem">Copiar</button><a href="'.$escaped.'" target="_blank" style="padding:.5rem .75rem;border:1px solid rgba(127,127,127,.35);border-radius:.45rem">Abrir</a></div>');
                        })
                        ->visible(fn (Get $get): bool => (bool) $get('enabled')),
                ])
                ->modalHeading('Configuración de la vista pública')
                ->modalDescription('Elegí de forma independiente qué información se publica en la web y qué contenido rota en OBS.')
                ->modalWidth('3xl')
                ->action(function (array $data): void {
                    $competition = $this->competition();
                    $enabled = (bool) ($data['enabled'] ?? false);
                    $webEnabled = (bool) ($data['web_enabled'] ?? false);
                    if ($enabled && ! $webEnabled) {
                        throw ValidationException::withMessages([
                            'enabled' => 'Para utilizar OBS también debe estar habilitada la publicación web.',
                        ]);
                    }
                    if ($enabled && ! (bool) ($data['all_phases'] ?? true) && empty($data['phase_ids'] ?? [])) {
                        throw ValidationException::withMessages([
                            'phase_ids' => 'Seleccioná al menos una fase para la transmisión.',
                        ]);
                    }

                    $competition->loadMissing(['phases.groups']);
                    $webPhaseIds = collect($data['web_phase_ids'] ?? [])->map(fn ($id): int => (int) $id);
                    $webSlotKeys = collect($data['web_zone_slot_keys'] ?? [])->map(fn ($key): string => (string) $key);
                    $broadcastPhaseIds = collect($data['phase_ids'] ?? [])->map(fn ($id): int => (int) $id);
                    $broadcastSlotKeys = collect($data['zone_slot_keys'] ?? [])->map(fn ($key): string => (string) $key);
                    if ($enabled && ! (bool) ($data['all_phases'] ?? true) && $broadcastPhaseIds->diff($webPhaseIds)->isNotEmpty()) {
                        throw ValidationException::withMessages([
                            'phase_ids' => 'Las fases elegidas para OBS también deben estar marcadas como visibles en la web.',
                        ]);
                    }
                    if ($enabled && ! (bool) ($data['all_zone_slots'] ?? true) && $broadcastSlotKeys->diff($webSlotKeys)->isNotEmpty()) {
                        throw ValidationException::withMessages([
                            'zone_slot_keys' => 'Los horarios elegidos para OBS también deben estar marcados como visibles en la web.',
                        ]);
                    }
                    $settings = $competition->settings ?? [];
                    data_set($settings, 'public.show_final_standings', (bool) ($data['show_final_standings'] ?? false));
                    data_set($settings, 'broadcast', [
                        'enabled' => $enabled,
                        'all_phases' => (bool) ($data['all_phases'] ?? true),
                        'phase_ids' => $broadcastPhaseIds->values()->all(),
                        'all_zone_slots' => (bool) ($data['all_zone_slots'] ?? true),
                        'zone_slot_keys' => (bool) ($data['all_zone_slots'] ?? true)
                            ? []
                            : $broadcastSlotKeys->values()->all(),
                        'final_sections' => in_array($data['final_sections'] ?? null, ['both', 'pairings', 'grid'], true)
                            ? $data['final_sections'] : (data_get($settings, 'broadcast.final_sections') ?? 'both'),
                        'rotation_seconds' => max(4, min(60, (int) ($data['rotation_seconds'] ?? 8))),
                    ]);
                    $competition->update([
                        'is_public' => $webEnabled,
                        'status' => $webEnabled && $competition->status === 'draft' ? 'published' : $competition->status,
                        'settings' => $settings,
                    ]);

                    $competition->phases->each(function ($phase) use ($webEnabled, $webPhaseIds, $webSlotKeys): void {
                        $phasePublic = $webEnabled && $phase->is_enabled && $webPhaseIds->contains((int) $phase->id);
                        $phase->update(['is_public' => $phasePublic]);
                        $phase->matches()->whereNull('group_id')->update(['is_public' => $phasePublic]);
                        $phase->groups->each(function ($group) use ($phase, $phasePublic, $webSlotKeys): void {
                            $slotKey = $group->tournament_slot_id ? 'slot_'.$group->tournament_slot_id : 'without_slot';
                            $groupPublic = $group->status !== 'draft' && $phasePublic && ($phase->phase_type !== 'zones' || $webSlotKeys->contains($slotKey));
                            $group->update(['is_public' => $groupPublic]);
                            $group->matches()->update(['is_public' => $groupPublic]);
                        });
                    });

                    Notification::make()->success()
                        ->title('Configuración pública actualizada')
                        ->body($enabled
                            ? 'La página web y la fuente para OBS quedaron configuradas.'
                            : ($webEnabled ? 'La página web quedó publicada sin transmisión OBS.' : 'La publicación web y la transmisión están deshabilitadas.'))
                        ->send();
                }),
            Action::make('configureFormat')
                ->label('Configurar formato')
                ->icon('heroicon-o-adjustments-horizontal')
                ->color('info')
                ->visible(fn (): bool => $this->competition() !== null)
                ->fillForm(fn (): array => [
                    'competition_modality' => 'individual',
                    'phases' => $this->competition()->phases->map(fn ($phase): array => [
                        'id' => $phase->id,
                        'name' => $phase->name,
                        'phase_type' => $phase->phase_type,
                        'sets_to_play' => $phase->sets_to_play,
                        'points_per_set' => $phase->points_per_set,
                        'seeding_method' => $phase->phase_type === 'zones'
                            && ! in_array($phase->seeding_method, ['manual', 'national_ranking'], true)
                                ? 'manual'
                                : $phase->seeding_method,
                        'split_by_slot' => $phase->split_by_slot,
                        'is_enabled' => $phase->is_enabled ?? true,
                        'qualifiers' => data_get($phase->settings, 'qualifiers'),
                        'previous_phase_id' => data_get($phase->settings, 'previous_phase_id'),
                        'next_phase_id' => data_get($phase->settings, 'next_phase_id'),
                        'progressive_fill' => (bool) data_get($phase->settings, 'progressive_fill', false),
                        'entry_category_ids' => data_get($phase->settings, 'entry_category_ids', []),
                        'tables' => data_get($phase->settings, 'tables'),
                        'estimated_minutes' => data_get($phase->settings, 'estimated_minutes'),
                        'rest_minutes' => data_get($phase->settings, 'rest_minutes', 0),
                        'bracket_size' => data_get($phase->settings, 'bracket_size')
                            ?: match ($phase->code) {
                                'national' => 64,
                                'master-final' => 32,
                                'final' => 16,
                                default => null,
                            },
                        'direct_entry_seed_count' => data_get($phase->settings, 'direct_entry_seed_count'),
                        'schedules' => $phase->phase_type === 'zones'
                            ? []
                            : (data_get($phase->settings, 'schedules') ?: [[
                                'name' => 'Horario principal',
                                'starts_at' => null,
                                'round_number' => 1,
                                'bracket_section' => null,
                                'from_match' => null,
                                'to_match' => null,
                                'tables' => data_get($phase->settings, 'tables'),
                            ]]),
                    ])->values()->all(),
                ])
                ->schema([
                    Select::make('competition_modality')->label('Modalidad de competencia')->default('individual')
                        ->options(fn (): array => ['individual' => 'Individual / Parejas'] + $this->record->tournamentModalities()
                            ->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->with('modality')->get()
                            ->mapWithKeys(fn ($item) => ['team_'.$item->id => $item->modality->name])->all())
                        ->visible(fn (): bool => $this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->exists()),
                    Repeater::make('phases')
                        ->label('Fases de la competencia')
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('name')->label('Nombre')->required()->maxLength(255)->columnSpan(2),
                            Select::make('phase_type')->label('Formato')->options([
                                'zones' => 'Zonas',
                                'slot_elimination' => 'Eliminación por horario',
                                'play_in' => 'Emparejamiento / reclasificación',
                                'bracket' => 'Cuadro eliminatorio',
                            ])->required()->native(false)->live()
                                ->afterStateUpdated(fn (Set $set) => $set('seeding_method', 'manual'))
                                ->columnSpan(2),
                            TextInput::make('sets_to_play')
                                ->label(fn (Get $get): string => $get('phase_type') === 'play_in'
                                    ? 'Sets de los emparejamientos'
                                    : 'Sets')
                                ->integer()->minValue(1)->default(3)->required()
                                ->helperText(fn (Get $get): ?string => $get('phase_type') === 'play_in'
                                    ? 'Se aplica solamente a los partidos de reclasificación. Para Circuito Argentino usá 3 sets aquí y creá después el cuadro Nacional de 64 con 5 sets.'
                                    : null),
                            \App\Filament\Support\CompetitionMatchFields::points('points_per_set')->default(60),
                            Select::make('seeding_method')->label('Ubicación de jugadores')
                                ->options(fn (Get $get): array => match ($get('phase_type')) {
                                    'zones' => [
                                        'manual' => 'Carga manual',
                                        'national_ranking' => 'Ranking nacional',
                                    ],
                                    'slot_elimination' => [
                                        'manual' => 'Carga manual',
                                        'previous_results' => 'Resultados de la fase anterior',
                                        'automatic_draw' => 'Sorteo automático',
                                    ],
                                    'play_in' => [
                                        'manual' => 'Carga manual',
                                        'national_ranking' => 'Ranking nacional',
                                        'previous_results' => 'Resultados de la fase anterior',
                                    ],
                                    default => [
                                        'manual' => 'Carga manual',
                                        'previous_results' => 'Resultados de la fase anterior',
                                        'national_ranking' => 'Ranking nacional',
                                        'number_draw' => 'Sorteo presencial de posición en la grilla',
                                    ],
                                })
                                ->default('manual')->required()->native(false)->columnSpan(2)
                                ->helperText(fn (Get $get): ?string => match ($get('phase_type')) {
                                    'bracket' => 'El sorteo presencial se usa cuando cada jugador extrae el número de su posición en el cuadro.',
                                    'play_in' => 'En Circuito Argentino elegí Ranking nacional: los clasificados se ordenan por ranking para determinar quiénes deben disputar la reclasificación.',
                                    default => null,
                                }),
                            Select::make('entry_category_ids')->label('Categorías que ingresan en esta fase')
                                ->options(fn (): array => Category::query()
                                    ->where('discipline_id', $this->record->discipline_id)
                                    ->orderBy('order')->orderBy('name')->pluck('name', 'id')->all())
                                ->multiple()->searchable()->preload()->native(false)->columnSpan(2)
                                ->helperText(fn (Get $get): string => $get('phase_type') === 'play_in'
                                    ? 'En Circuito Argentino, la categoría Primera Nacional debe ingresar en el cuadro Nacional de 64 posterior, no en esta reclasificación.'
                                    : 'Los inscriptos de estas categorías se incorporan directamente aquí. En el cuadro Nacional se ordenan por ranking antes de ocupar sus posiciones.'),
                            Select::make('previous_phase_id')->label('Fase anterior')
                                ->options(fn (): array => $this->competition()->phases()
                                    ->orderBy('sort_order')->pluck('name', 'id')->all())
                                ->native(false)->searchable()->placeholder('Primera fase')
                                ->helperText('Los clasificados de esta fase serán los participantes de la fase actual.'),
                            Select::make('next_phase_id')->label('Fase posterior')
                                ->options(fn (): array => $this->competition()->phases()
                                    ->orderBy('sort_order')->pluck('name', 'id')->all())
                                ->native(false)->searchable()->placeholder('Última fase')
                                ->helperText('Los clasificados de la fase actual pasarán a esta fase.'),
                            Toggle::make('progressive_fill')->label('Completar la grilla progresivamente')
                                ->visible(fn (Get $get): bool => $get('phase_type') === 'bracket')
                                ->helperText('Permite preparar el cuadro antes de finalizar la fase anterior e incorpora cada clasificado en su número de sorteo.')
                                ->inline(false),
                            TextInput::make('qualifiers')->label('Clasificados a la siguiente fase')->integer()->minValue(1)
                                ->helperText('En la última fase se ignora porque allí finaliza el torneo.'),
                            \App\Filament\Support\CompetitionMatchFields::tables(),
                            \App\Filament\Support\CompetitionMatchFields::estimatedMinutes(),
                            \App\Filament\Support\CompetitionMatchFields::restMinutes(),
                            Select::make('bracket_size')->label('Tamaño del cuadro')->options([
                                2 => '2 posiciones',
                                4 => '4 posiciones',
                                8 => '8 posiciones',
                                16 => '16 posiciones',
                                32 => '32 posiciones',
                                64 => '64 posiciones',
                                128 => '128 posiciones',
                                256 => '256 posiciones',
                            ])->visible(fn (Get $get): bool => $get('phase_type') === 'bracket')
                                ->required(fn (Get $get): bool => $get('phase_type') === 'bracket')
                                ->helperText('Al preparar la fase, el sistema ajusta el cuadro automáticamente a la cantidad real de jugadores.')
                                ->native(false),
                            TextInput::make('direct_entry_seed_count')
                                ->label('Posiciones reservadas para ingreso directo')
                                ->integer()->minValue(0)
                                ->visible(fn (Get $get): bool => $get('phase_type') === 'bracket')
                                ->helperText('Ejemplo Circuito Argentino: 32. La categoría que ingresa en esta fase ocupa las posiciones 1 a 32 por ranking; los clasificados de la fase anterior ocupan las restantes.'),
                            Toggle::make('split_by_slot')->label('Usar los horarios definidos en el torneo')->inline(false)
                                ->helperText('Cada horario conserva sus propios inscriptos, zonas y partidos.'),
                            Toggle::make('is_enabled')->label('Fase habilitada')->default(true)->inline(false),
                            Repeater::make('schedules')
                                ->label('Horarios propios de esta fase')
                                ->helperText('Usalo en fases posteriores a las zonas. Primera Nacional puede dividirse en dos horarios independientes.')
                                ->table([
                                    TableColumn::make('Nombre')->markAsRequired(),
                                    TableColumn::make('Fecha y hora de inicio'),
                                    TableColumn::make('Ronda'),
                                    TableColumn::make('Sector de la grilla'),
                                    TableColumn::make('Desde partido'),
                                    TableColumn::make('Hasta partido'),
                                    TableColumn::make('Mesas'),
                                ])
                                ->schema([
                                    TextInput::make('name')->hiddenLabel()->required()->maxLength(100),
                                    DateTimePicker::make('starts_at')->hiddenLabel()->seconds(false),
                                    TextInput::make('round_number')->hiddenLabel()->integer()->minValue(1)->default(1)->required(),
                                    TextInput::make('bracket_section')->hiddenLabel()->placeholder('Ej. 1-64 a 29-4')->maxLength(100),
                                    TextInput::make('from_match')->hiddenLabel()->integer()->minValue(1)->placeholder('Desde'),
                                    TextInput::make('to_match')->hiddenLabel()->integer()->minValue(1)->placeholder('Hasta'),
                                    TextInput::make('tables')->hiddenLabel()->integer()->minValue(1),
                                ])
                                ->visible(fn (Get $get): bool => $get('phase_type') !== 'zones')
                                ->defaultItems(1)
                                ->addActionLabel('Agregar horario de fase')
                                ->reorderable()
                                ->columnSpanFull(),
                        ])
                        ->columns(6)
                        ->defaultItems(1)
                        ->minItems(1)
                        ->addActionLabel('Agregar fase')
                        ->reorderable()
                        ->collapsible()
                        ->cloneable(false)
                        ->columnSpanFull(),
                ])
                ->modalHeading('Formato de competencia del torneo')
                ->modalDescription('El orden de las filas determina el orden de disputa. Las zonas usan los horarios ya creados en el torneo; no comparten jugadores ni horarios entre sí. Solo se pueden eliminar fases sin zonas ni partidos cargados.')
                ->modalWidth('7xl')
                ->action(function (Action $action, array $data): void {
                    if (str_starts_with($data['competition_modality'] ?? '', 'team_')) {
                        $modalityId = (int) substr($data['competition_modality'], 5);
                        $this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->findOrFail($modalityId);
                        $this->redirect(TournamentResource::getUrl('teamCompetition', ['record' => $this->record, 'modalidad' => $modalityId]));

                        return;
                    }
                    try {
                        $enabled = app(FiveQuillasCompetitionService::class)->configureFormat(
                            $this->competition(),
                            $data['phases'] ?? [],
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('No se pudo actualizar el formato')
                            ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                        $action->halt();

                        return;
                    }
                    Notification::make()->success()->title('Formato actualizado')
                        ->body($enabled.' fases habilitadas para este torneo.')->send();
                }),
            Action::make('applyCompetitionTemplate')
                ->label('Elegir formato inicial')
                ->icon('heroicon-o-document-duplicate')
                ->color('gray')
                ->visible(fn (): bool => $this->competition() !== null)
                ->schema([
                    Select::make('format')->label('Formato para este torneo')->options([
                        'zones_final' => 'Zonas y cuadro final',
                        'amistad' => 'Zonas, fase intermedia y cuadro final',
                        'direct_elimination' => 'Eliminación directa',
                        'circuit_argentino' => 'Circuito Argentino',
                    ])->default('zones_final')->required()->native(false),
                ])
                ->requiresConfirmation()
                ->modalHeading('Elegir formato inicial del torneo')
                ->modalDescription('El formato se aplica solamente a este torneo. Luego podés modificar libremente sus fases y nombres. Solo se permite antes de cargar zonas o partidos.')
                ->action(function (Action $action, array $data): void {
                    try {
                        $count = app(FiveQuillasCompetitionService::class)->applyCompetitionTemplate(
                            $this->competition(),
                            (string) $data['format'],
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('No se pudo aplicar el formato')
                            ->body(collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                            ->persistent()->send();
                        $action->halt();

                        return;
                    }
                    Notification::make()->success()->title('Plantilla aplicada')
                        ->body($count.' fases creadas para este torneo.')->send();
                }),
        ];
    }

    /**
     * Obtiene la competencia asociada al registro actual.
     */
    public function competition(): ?FiveQuillasCompetition
    {
        return FiveQuillasCompetition::query()
            ->where('tournament_id', $this->record->id)
            ->with(['phases.groups.slot', 'phases.groups.groupEntries.entry.player.club', 'phases.groups.matches.playerOne.player', 'phases.groups.matches.playerTwo.player', 'phases.groups.matches.winner.player', 'phases.matches.playerOne.player', 'phases.matches.playerTwo.player', 'phases.matches.winner.player', 'entries.player.club', 'entries.player.category', 'entries.sourceSlot', 'entries.entryPhase', 'entries.registration'])
            ->first();
    }

    /**
     * Calcula la potencia de dos inmediata para una cantidad de participantes.
     */
    private function nextBracketSize(int $players): int
    {
        $size = 2;
        while ($size < max(2, $players)) {
            $size *= 2;
        }

        return $size;
    }

    /**
     * Devuelve las entradas seleccionables de un horario excluyendo las ya usadas.
     */
    public function entryOptionsForSlot(int $slotId, array $excludedEntryIds = []): array
    {
        $competition = $this->competition();

        if ($slotId < 0 || ! $competition) {
            return [];
        }

        return $competition->entries()
            ->where('source_slot_id', $slotId ?: null)
            ->whereIn('status', ['eligible', 'assigned'])
            ->when($excludedEntryIds !== [], fn ($query) => $query->whereNotIn('id', $excludedEntryIds))
            ->with(['player.club', 'player.category'])
            ->get()
            ->sort(function ($left, $right): int {
                $leftRanking = (int) ($left->national_ranking_snapshot ?? 0);
                $rightRanking = (int) ($right->national_ranking_snapshot ?? 0);
                $leftHasRanking = $leftRanking > 0;
                $rightHasRanking = $rightRanking > 0;

                if ($leftHasRanking !== $rightHasRanking) {
                    return $leftHasRanking ? -1 : 1;
                }

                if ($leftHasRanking && $leftRanking !== $rightRanking) {
                    return $leftRanking <=> $rightRanking;
                }

                if (! $leftHasRanking) {
                    $categoryOrder = ((int) ($left->player?->category?->order ?? PHP_INT_MAX))
                        <=> ((int) ($right->player?->category?->order ?? PHP_INT_MAX));
                    if ($categoryOrder !== 0) {
                        return $categoryOrder;
                    }
                }

                return strcasecmp(
                    (string) ($left->player?->full_name ?? ''),
                    (string) ($right->player?->full_name ?? ''),
                );
            })
            ->mapWithKeys(fn ($entry): array => [
                $entry->id => ($entry->player?->full_name ?? 'Jugador').' — '.($entry->player?->club?->name ?? 'INDEPENDIENTE'),
            ])->all();
    }

    /**
     * Construye las opciones de jugadores para todos los campos de zonas.
     */
    public function zoneEntryOptions(): array
    {
        $competition = $this->competition();

        if (! $competition) {
            return [];
        }

        return $competition->entries()
            ->whereIn('status', ['eligible', 'assigned'])
            ->with(['player.club', 'player.category'])
            ->get()
            ->sort(function ($left, $right): int {
                $leftRanking = (int) ($left->national_ranking_snapshot ?? 0);
                $rightRanking = (int) ($right->national_ranking_snapshot ?? 0);

                if (($leftRanking > 0) !== ($rightRanking > 0)) {
                    return $leftRanking > 0 ? -1 : 1;
                }

                if ($leftRanking > 0 && $leftRanking !== $rightRanking) {
                    return $leftRanking <=> $rightRanking;
                }

                if ($leftRanking < 1) {
                    $categoryOrder = ((int) ($left->player?->category?->order ?? PHP_INT_MAX))
                        <=> ((int) ($right->player?->category?->order ?? PHP_INT_MAX));
                    if ($categoryOrder !== 0) {
                        return $categoryOrder;
                    }
                }

                return strcasecmp((string) ($left->player?->full_name ?? ''), (string) ($right->player?->full_name ?? ''));
            })
            ->mapWithKeys(fn ($entry): array => [
                $entry->id => ($entry->player?->full_name ?? 'Jugador').' — '.($entry->player?->club?->name ?? 'INDEPENDIENTE'),
            ])->all();
    }

    /**
     * Reúne las entradas elegidas en campos hermanos del mismo formulario.
     */
    private function selectedZoneEntryIds(Select $component, int $currentEntryId = 0): array
    {
        $repeater = $component->getParentRepeater();

        return collect($repeater?->getRawState() ?? [])
            ->flatMap(fn (array $zone): array => collect(range(1, 4))
                ->map(fn (int $position): int => (int) ($zone['player_'.$position] ?? 0))
                ->all())
            ->filter()
            ->reject(fn (int $entryId): bool => $entryId === $currentEntryId)
            ->unique()->values()->all();
    }

    /**
     * Devuelve las inscripciones disponibles para una posición de zona.
     *
     * Se evalúa cada vez que se abre el selector para reflejar inmediatamente
     * las altas, bajas y cambios realizados en cualquier fila del formulario.
     */
    private function availableZoneEntryOptions(Get $get, Select $component): array
    {
        $currentEntryId = (int) ($component->getState() ?? 0);
        $availableEntryIds = array_map('intval', array_keys(
            $this->entryOptionsForSlot((int) $get('../../slot_id')),
        ));
        $selectedEntryIds = $this->selectedZoneEntryIds($component, $currentEntryId);

        return collect($this->zoneEntryOptions())
            ->filter(fn ($label, $value): bool => (int) $value === $currentEntryId
                || (in_array((int) $value, $availableEntryIds, true)
                    && ! in_array((int) $value, $selectedEntryIds, true)))
            ->all();
    }

    /**
     * Reconstruye las filas editables y bloqueadas de zonas para un horario.
     */
    public function zoneRowsForSlot(int $slotId): array
    {
        $emptyZone = [
            'name' => 'Zona 1',
            'player_1' => null,
            'player_2' => null,
            'player_3' => null,
            'player_4' => null,
        ];

        if ($slotId < 0 || ! $this->competition()) {
            return [$emptyZone];
        }

        $phase = $this->competition()->phases
            ->first(fn ($phase): bool => $phase->phase_type === 'zones' && $phase->is_enabled);

        if (! $phase) {
            return [$emptyZone];
        }

        $lastZoneNumber = $phase->groups()->pluck('name')
            ->map(function (?string $name): int {
                preg_match('/(\d+)\s*$/', (string) $name, $matches);

                return (int) ($matches[1] ?? 0);
            })
            ->max() ?? 0;
        $emptyZone['name'] = 'Zona '.($lastZoneNumber + 1);

        $rows = $phase->groups()
            ->where('tournament_slot_id', $slotId ?: null)
            ->with(['groupEntries', 'matches:id,group_id,status'])
            ->orderBy('sort_order')
            ->get()
            ->map(function ($group): array {
                $entries = $group->groupEntries->keyBy('position');

                return [
                    'group_id' => $group->id,
                    'locked' => $group->matches->contains(function ($match): bool {
                        if ($match->is_bye) {
                            return false;
                        }

                        $scores = is_array($match->set_scores) ? $match->set_scores : [];
                        $sets = $scores['sets'] ?? (array_is_list($scores) ? $scores : []);

                        return in_array($match->status, ['called', 'in_progress', 'suspended'], true)
                            || (bool) ($scores['manual_winner'] ?? false)
                            || collect($sets)->contains(fn ($set): bool => is_array($set));
                    }),
                    'name' => $group->name,
                    ...collect(range(1, 4))->mapWithKeys(fn (int $position): array => [
                        'player_'.$position => $entries->get($position)?->entry_id,
                    ])->all(),
                ];
            })
            ->values()
            ->all();

        return $rows ?: [$emptyZone];
    }

    /**
     * Confirma una selección de zonas y actualiza los horarios de sus inscriptos.
     */
    public function confirmZonesAction(): Action
    {
        return Action::make('confirmZones')->label('Asignar horario y confirmar zonas')
            ->icon('heroicon-o-check-circle')->color('success')->size('sm')
            ->schema([
                CheckboxList::make('group_ids')->label('Zonas preliminares')->required()
                    ->options(fn (): array => $this->competition()->phases()->where('phase_type', 'zones')->get()->flatMap->groups
                        ->where('status', 'draft')->mapWithKeys(fn ($group): array => [$group->id => $group->name.' · '.$group->groupEntries()->count().' jugadores'])->all()),
                Select::make('slot_id')->label('Horario para las zonas seleccionadas')->required()->searchable()
                    ->options(fn (): array => $this->record->slots()->where('is_active', true)->whereNotNull('starts_at')->orderBy('starts_at')->pluck('name', 'id')->all())
                    ->createOptionForm([
                        Select::make('tournament_modality_id')->label('Modalidad')->required()
                            ->options(fn (): array => $this->record->tournamentModalities()->with('modality')->get()
                                ->mapWithKeys(fn ($item): array => [$item->id => $item->modality->name])->all()),
                        TextInput::make('name')->label('Nombre del horario')->required()->maxLength(255),
                        DateTimePicker::make('starts_at')->label('Fecha y hora')->required()->native(false),
                        TextInput::make('max_players')->label('Cupo de inscripciones')->numeric()->integer()->minValue(1)->required(),
                    ])
                    ->createOptionUsing(function (array $data): int {
                        $modality = $this->record->tournamentModalities()->findOrFail($data['tournament_modality_id']);

                        return (int) $modality->slots()->create([
                            'tournament_id' => $this->record->id, 'name' => $data['name'],
                            'starts_at' => $data['starts_at'], 'max_players' => $data['max_players'], 'is_active' => true,
                        ])->id;
                    }),
            ])->modalHeading('Pasar zonas a definitivas y asignar horario')
            ->modalDescription('Se asignará el mismo horario a las zonas seleccionadas y a las inscripciones de todos sus jugadores. Deben tener 3 o 4 jugadores y cupo disponible.')
            ->action(function (array $data, Action $action): void {
                try {
                    $count = app(FiveQuillasCompetitionService::class)->confirmPreliminaryZones($this->competition(), $data['group_ids'], (int) $data['slot_id']);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudieron confirmar las zonas')
                        ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title($count.' zonas definitivas. Horarios guardados en las inscripciones.')->send();
            });
    }

    /** Permite vaciar las zonas antes de iniciar la competencia. */
    public function clearZonesAction(): Action
    {
        return Action::make('clearZones')
            ->label('Vaciar zonas')->icon('heroicon-o-trash')->color('danger')->size('sm')
            ->requiresConfirmation()
            ->modalHeading('Vaciar todas las zonas del torneo')
            ->modalDescription('Se eliminarán las zonas y sus partidos de todos los horarios para armarlas nuevamente. Se conservan las inscripciones, el ranking y la configuración de fases. Esta acción sólo se permite antes de que haya partidos llamados, iniciados o resultados.')
            ->modalSubmitActionLabel('Vaciar zonas')
            ->action(function (Action $action): void {
                try {
                    $count = app(FiveQuillasCompetitionService::class)->clearUnstartedZones($this->competition());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudieron vaciar las zonas')
                        ->body(collect($exception->errors())->flatten()->first())
                        ->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Zonas vaciadas')
                    ->body($count.' zonas eliminadas. Los inscriptos están disponibles para volver a asignarlos.')->send();
            });
    }

    /**
     * Configura el modal que crea o corrige zonas antes de que comiencen.
     */
    public function createZonesAction(): Action
    {
        return Action::make('createZones')
            ->label('Configurar zonas')
            ->icon('heroicon-o-squares-2x2')->color('warning')->size('sm')
            ->fillForm(function (array $arguments): array {
                $slotId = (int) ($arguments['slotId'] ?? 0);
                $competition = $this->competition();

                if ($competition) {
                    app(FiveQuillasCompetitionService::class)->syncApprovedEntries($competition);
                }

                return [
                    'slot_id' => $slotId,
                    'zone_revision' => $this->zoneConfigurationRevision($slotId),
                    'zones' => $this->zoneRowsForSlot($slotId),
                ];
            })
            ->schema([
                Hidden::make('zone_revision'),
                Select::make('slot_id')->label('Horario')
                    ->options(fn (): array => [0 => 'Preliminares · sin horario'] + $this->record->slots()->where('is_active', true)->orderBy('starts_at')->pluck('name', 'id')->all())
                    ->required()->searchable()->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $set('zone_revision', $this->zoneConfigurationRevision((int) $state));
                        $set('zones', $this->zoneRowsForSlot((int) $state));
                    }),
                TextInput::make('zone_count')->label('Cantidad de zonas a generar')->numeric()->minValue(1)->maxValue(128)->default(1)
                    ->visible(fn (Get $get): bool => (int) $get('slot_id') === 0),
                \Filament\Schemas\Components\Actions::make([
                    Action::make('generateEmptyZones')->label('Generar zonas vacías')
                        ->requiresConfirmation()->modalDescription('Reemplaza las filas del formulario. Los cambios se guardan al confirmar Configurar zonas.')
                        ->action(function (Get $get, Set $set): void {
                            $count = max(1, min(128, (int) $get('zone_count')));
                            $lastNumber = $this->competition()->phases()->where('phase_type', 'zones')->get()->flatMap->groups
                                ->whereNotNull('tournament_slot_id')->pluck('name')->map(function ($name): int {
                                    preg_match('/(\d+)\s*$/', (string) $name, $matches);

                                    return (int) ($matches[1] ?? 0);
                                })->max() ?? 0;
                            $set('zones', collect(range(1, $count))->map(fn ($number): array => [
                                'name' => 'Zona '.($lastNumber + $number), 'player_1' => null, 'player_2' => null, 'player_3' => null, 'player_4' => null,
                            ])->all());
                        }),
                ])->visible(fn (Get $get): bool => (int) $get('slot_id') === 0),
                Repeater::make('zones')->label('Zonas')
                    ->visible(fn (Get $get): bool => filled($get('slot_id')))
                    ->table([
                        TableColumn::make('Zona')->width('12%'),
                        TableColumn::make('Posición 1')->width('21%'),
                        TableColumn::make('Posición 2')->width('21%'),
                        TableColumn::make('Posición 3')->width('21%'),
                        TableColumn::make('Posición 4')->width('21%'),
                    ])
                    ->schema([
                        Hidden::make('group_id'),
                        Hidden::make('locked'),
                        TextInput::make('name')->placeholder('Zona 1')->maxLength(255)
                            ->disabled(fn (Get $get): bool => (bool) $get('locked')),
                        ...collect(range(1, 4))->map(fn (int $position) => Select::make('player_'.$position)
                            ->hiddenLabel()
                            ->options(fn (Get $get, Select $component): array => $this->availableZoneEntryOptions($get, $component))
                            ->searchable()->preload()->native(false)->placeholder('LIBRE')->live()
                            ->disabled(fn (Get $get): bool => (bool) $get('locked')))->all(),
                    ])
                    ->defaultItems(1)->minItems(1)->addActionLabel('Agregar zona')
                    ->addAction(fn (Action $action): Action => $action->after(function (Repeater $component): void {
                        $zones = $component->getRawState() ?? [];
                        $lastZoneNumber = collect($zones)
                            ->map(function (array $zone): int {
                                preg_match('/(\d+)\s*$/', (string) ($zone['name'] ?? ''), $matches);

                                return (int) ($matches[1] ?? 0);
                            })
                            ->max() ?? 0;

                        foreach (array_keys($zones) as $key) {
                            if (blank($zones[$key]['name'] ?? null)) {
                                $zones[$key]['name'] = 'Zona '.(++$lastZoneNumber);
                            }
                        }

                        $component->rawState($zones);
                    }))
                    ->reorderable(false)->columnSpanFull(),
            ])
            ->modalHeading('Carga manual de zonas')
            ->modalDescription('Elegí Preliminares para armar zonas sin horario. Podés dejarlas vacías o completar jugadores y luego asignar horarios para confirmarlas. Las zonas con partidos iniciados están protegidas.')
            ->modalWidth('7xl')->requiresConfirmation()
            ->action(function (Action $action, array $data, array $arguments): void {
                try {
                    $this->competition()->phases()->whereKey((int) $arguments['phaseId'])
                        ->where('phase_type', 'zones')->where('is_enabled', true)->firstOrFail();
                    $count = app(FiveQuillasCompetitionService::class)->createManualZones(
                        $this->competition(), (int) $data['slot_id'], $data['zones'] ?? [], (string) ($data['zone_revision'] ?? ''),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudieron guardar las zonas')
                        ->body(collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        ->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Zonas guardadas')
                    ->body($count.' zonas quedaron preparadas.')->send();
            });
    }

    /**
     * Calcula la revisión de configuración de zonas para impedir guardar formularios desactualizados.
     */
    private function zoneConfigurationRevision(int $slotId): ?string
    {
        $phase = $this->competition()?->phases()->where('phase_type', 'zones')->where('is_enabled', true)->first();

        return $phase && $slotId >= 0
            ? app(FiveQuillasCompetitionService::class)->zoneConfigurationRevision($phase, $slotId)
            : null;
    }

    /**
     * Registra desde la zona el número sorteado por un clasificado.
     */
    public function zoneDrawNumberAction(): Action
    {
        return Action::make('zoneDrawNumber')->label('Cargar sorteo')
            ->icon('heroicon-o-ticket')->size('xs')->color('warning')
            ->fillForm(function (array $arguments): array {
                $phase = $this->competition()->phases()->findOrFail((int) $arguments['phaseId']);

                return ['draw_number' => data_get($phase->settings, 'draw_seed_assignments.'.(int) $arguments['entryId'])];
            })
            ->schema([TextInput::make('draw_number')->label('Posición obtenida en el sorteo')
                ->integer()->minValue(1)->required()])
            ->modalHeading(fn (array $arguments): string => 'Sorteo · '.(
                $this->competition()->entries->firstWhere('id', (int) $arguments['entryId'])?->player?->full_name ?? 'Clasificado'
            ))
            ->modalDescription('El número quedará visible en la zona y el jugador ocupará inmediatamente ese casillero de la grilla siguiente.')
            ->action(function (array $data, array $arguments, Action $action): void {
                $phase = $this->competition()->phases()->findOrFail((int) $arguments['phaseId']);
                try {
                    app(FiveQuillasCompetitionService::class)->saveQualifiedDrawNumber(
                        $phase, (int) $arguments['entryId'], (int) $data['draw_number'],
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudo guardar el sorteo')
                        ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Sorteo guardado y grilla actualizada')->send();
            });
    }

    /**
     * Construye la carga de inscripciones habilitadas para la fase de maestros.
     */
    public function loadRegisteredMastersAction(): Action
    {
        return Action::make('loadRegisteredMasters')
            ->label('Cargar Masters del horario')->icon('heroicon-o-user-group')->color('primary')->size('sm')
            ->requiresConfirmation()->modalHeading('Cargar ingresos directos a Masters')
            ->modalDescription('Se cargarán los 16 jugadores con inscripción aprobada en el horario Masters de este torneo, aunque el horario esté desactivado. Las plazas provenientes de Nacional seguirán pendientes hasta finalizar esa fase.')
            ->schema([
                Placeholder::make('masters')->label('Inscriptos en Masters')
                    ->content(fn (): string => $this->record->registrations()->whereIn('status', ['aprobado', 'ausente'])
                        ->whereIn('tournament_slot_id', $this->record->slots
                            ->filter(fn ($slot): bool => \Illuminate\Support\Str::contains(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($slot->name)), 'master'))->pluck('id'))
                        ->with('participants.player')->orderBy('id')->get()
                        ->map(fn ($registration): string => $registration->participant_names)->implode(' · ')),
            ])
            ->action(function (Action $action, array $arguments): void {
                $phase = $this->competition()->phases()->findOrFail((int) ($arguments['phaseId'] ?? 0));
                try {
                    app(FiveQuillasCompetitionService::class)->loadRegisteredMasters($phase);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudieron cargar los Masters')
                        ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('16 Masters cargados')->send();
            });
    }

    /** Configura la revisión de participantes y preparación de una fase. */
    public function preparePhaseAction(): Action
    {
        return Action::make('preparePhase')
            ->label('Preparar / actualizar grilla')->icon('heroicon-o-arrow-path')->color('warning')->size('sm')
            ->fillForm(function (array $arguments): array {
                $phase = $this->competition()->phases()->find((int) ($arguments['phaseId'] ?? 0));
                if (! $phase) {
                    return [];
                }
                app(FiveQuillasCompetitionService::class)->syncApprovedEntries($phase->competition);
                $phase->refresh();
                if ($phase->seeding_method === 'number_draw') {
                    $drawAssignments = collect(data_get($phase->settings, 'draw_seed_assignments', []));

                    return ['draws' => app(FiveQuillasCompetitionService::class)->drawCandidates($phase)
                        ->map(fn ($entry): array => [
                            'entry_id' => $entry->id,
                            'player_name' => $entry->player?->full_name,
                            'draw_number' => $drawAssignments->get((int) $entry->id),
                        ])->all()];
                }
                if ($phase->phase_type === 'bracket') {
                    $service = app(FiveQuillasCompetitionService::class);

                    return [
                        'participants' => $service->bracketParticipantRows($phase),
                        'matchups' => $service->bracketMatchupRows($phase),
                    ];
                }

                return [];
            })
            ->schema(function (array $arguments): array {
                $phase = $this->competition()->phases()->find((int) ($arguments['phaseId'] ?? 0));
                if (! $phase) {
                    return [];
                }
                if ($phase->seeding_method === 'number_draw') {
                    $size = (int) data_get($phase->settings, 'bracket_size', 16);
                    $minimum = max(1, (int) data_get($phase->settings, 'direct_entry_seed_count', 0) + 1);

                    return [Repeater::make('draws')->label('Números obtenidos en el sorteo')
                        ->schema([
                            Hidden::make('entry_id'),
                            TextInput::make('player_name')->label('Jugador')->disabled(),
                            TextInput::make('draw_number')->label('Número')->integer()
                                ->minValue($minimum)->maxValue($size)
                                ->helperText('Puede completarse progresivamente a medida que se realiza el sorteo.'),
                        ])->columns(2)->addable(false)->deletable(false)->reorderable(false)];
                }
                if ($phase->phase_type !== 'bracket') {
                    return [];
                }
                $rows = app(FiveQuillasCompetitionService::class)->bracketParticipantRows($phase);
                $directCount = collect($rows)->where('origin_type', 'direct')->count();
                $qualifiedCount = count($rows) - $directCount;
                $options = collect($rows)->mapWithKeys(fn (array $row): array => [
                    $row['entry_id'] => $row['player_name'],
                ])->all();

                return [
                    Placeholder::make('participant_help')->hiddenLabel()
                        ->content('Cuadro: '.$this->nextBracketSize(count($rows)).' posiciones · Jugadores: '.count($rows).' · Ingreso directo: '.$directCount.' · Emparejamiento / clasificados: '.$qualifiedCount.'. Los lugares sin jugador quedan LIBRES.'),
                    Repeater::make('matchups')->label('Posiciones de la grilla')
                        ->itemLabel(fn (?array $state): string => ($state['player_one_seed'] ?? '').' - '.($state['player_two_seed'] ?? ''))
                        ->schema([
                            Hidden::make('player_one_seed'),
                            Select::make('player_one_entry_id')
                                ->label(fn (Get $get): string => 'Posición '.((int) $get('player_one_seed')))
                                ->options($options)
                                ->searchable()->placeholder('LIBRE'),
                            Hidden::make('player_two_seed'),
                            Select::make('player_two_entry_id')
                                ->label(fn (Get $get): string => 'Posición '.((int) $get('player_two_seed')))
                                ->options($options)
                                ->searchable()->placeholder('LIBRE'),
                        ])->columns(2)->addable(false)->deletable(false)->reorderable(false),
                ];
            })
            ->requiresConfirmation()
            ->modalWidth('7xl')
            ->modalDescription('Vuelve a tomar los clasificados y reconstruye toda la grilla. Si ya cargaste resultados en esta fase, serán eliminados para aplicar las correcciones realizadas en las etapas anteriores. Si la fase se arma por sorteo, cargá aquí el número obtenido por cada jugador.')
            ->action(function (Action $action, array $data, array $arguments): void {
                try {
                    $phase = $this->competition()->phases()->whereKey((int) $arguments['phaseId'])
                        ->where('phase_type', '!=', 'zones')->where('is_enabled', true)->firstOrFail();
                    if ($phase->seeding_method === 'number_draw') {
                        app(FiveQuillasCompetitionService::class)->saveDrawNumbers($phase, $data['draws'] ?? []);
                    } elseif ($phase->phase_type === 'bracket') {
                        $participants = collect($data['matchups'] ?? [])->flatMap(fn (array $match): array => [
                            filled($match['player_one_entry_id'] ?? null) ? [
                                'entry_id' => (int) $match['player_one_entry_id'],
                                'seed_position' => (int) $match['player_one_seed'],
                            ] : null,
                            filled($match['player_two_entry_id'] ?? null) ? [
                                'entry_id' => (int) $match['player_two_entry_id'],
                                'seed_position' => (int) $match['player_two_seed'],
                            ] : null,
                        ])->filter()->values()->all();
                        app(FiveQuillasCompetitionService::class)
                            ->saveBracketParticipantOrder($phase, $participants);
                        $phase->refresh();
                    }
                    $count = app(FiveQuillasCompetitionService::class)->preparePhase($phase);
                    $assignedPlayers = $phase->matches()->where('round_number', 1)
                        ->get(['player_one_entry_id', 'player_two_entry_id'])
                        ->flatMap(fn ($match): array => [$match->player_one_entry_id, $match->player_two_entry_id])
                        ->filter()->unique()->count();
                    if ($assignedPlayers < 1) {
                        throw ValidationException::withMessages([
                            'phase' => 'No se pudo ubicar ningún clasificado. Revisá que las zonas tengan resultados finalizados.',
                        ]);
                    }
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudo actualizar la grilla')
                        ->body(collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        ->persistent()->send();
                    $action->halt();

                    return;
                } catch (\Throwable $exception) {
                    report($exception);
                    Notification::make()->danger()->title('No se pudo actualizar la grilla')
                        ->body('Ocurrió un error al reconstruir los cruces. El detalle quedó registrado para su revisión.')
                        ->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Fase preparada')
                    ->body($assignedPlayers.' clasificados fueron ubicados en '.$count.' cruces de la grilla.')->send();
            });
    }

    /**
     * Configura manualmente cruces entre clasificados de zonas por horario.
     */
    public function configureSlotCrossingsAction(): Action
    {
        return Action::make('configureSlotCrossings')
            ->label('Configurar cruces')->icon('heroicon-o-arrows-right-left')->color('warning')->size('sm')
            ->fillForm(function (array $arguments): array {
                $phase = $this->competition()->phases()->findOrFail((int) ($arguments['phaseId'] ?? 0));
                $rows = collect(data_get($phase->settings, 'slot_crossings', []))->values()->all();
                if ($rows === []) {
                    $rows = $phase->matches()->orderBy('bracket_order')->get()
                        ->map(fn ($match) => data_get($match->set_scores, 'slot_crossing'))
                        ->filter(fn ($row): bool => is_array($row))
                        ->values()->all();
                }
                if ($rows === []) {
                    $previous = app(FiveQuillasCompetitionService::class)->previousPhaseFor($phase);
                    $groups = $previous?->groups()->with('groupEntries')->get() ?? collect();
                    $rows = $phase->matches()->orderBy('bracket_order')->get()
                        ->map(function ($match) use ($groups): ?array {
                            $firstGroup = $groups->first(fn ($group): bool => $group->groupEntries
                                ->contains('entry_id', $match->player_one_entry_id));
                            $secondGroup = $groups->first(fn ($group): bool => $group->groupEntries
                                ->contains('entry_id', $match->player_two_entry_id));
                            if (! $firstGroup || ! $secondGroup) {
                                return null;
                            }

                            return [
                                'slot_id' => (int) $firstGroup->tournament_slot_id,
                                'first_group_id' => (int) $firstGroup->id,
                                'second_group_id' => (int) $secondGroup->id,
                            ];
                        })->filter()->values()->all();
                }

                $matches = $phase->matches()->orderBy('bracket_order')->get();
                $rows = collect($rows)->map(function (array $row, int|string $index) use ($matches): array {
                    $match = $matches->first(function ($match) use ($row): bool {
                        $source = data_get($match->set_scores, 'slot_crossing');

                        return is_array($source)
                            && (int) ($source['slot_id'] ?? 0) === (int) ($row['slot_id'] ?? 0)
                            && (int) ($source['first_group_id'] ?? 0) === (int) ($row['first_group_id'] ?? 0)
                            && (int) ($source['second_group_id'] ?? 0) === (int) ($row['second_group_id'] ?? 0);
                    });
                    $match ??= $matches->firstWhere('bracket_order', ((int) $index) + 1);

                    return [
                        ...$row,
                        'match_id' => $match?->id,
                        'locked' => $match ? in_array($match->status, ['in_progress', 'completed'], true) : false,
                    ];
                })->values()->all();

                $rows = $rows ?: [['slot_id' => null]];

                return ['crossings' => $rows];
            })
            ->schema(function (array $arguments): array {
                $phaseId = (int) ($arguments['phaseId'] ?? 0);

                return [
                    Repeater::make('crossings')->label('Enfrentamientos por horario')
                        ->table([
                            TableColumn::make('Horario')->width('24%'),
                            TableColumn::make('1.º de la zona')->width('36%'),
                            TableColumn::make('2.º de la zona')->width('36%'),
                        ])
                        ->schema([
                            Hidden::make('match_id'),
                            Hidden::make('locked'),
                            Select::make('slot_id')->hiddenLabel()->required()->native(false)->live()
                                ->disabled(fn (Get $get): bool => (bool) $get('locked'))->dehydrated()
                                ->options(fn (): array => $this->record->slots()->where('is_active', true)
                                    ->orderBy('starts_at')->pluck('name', 'id')->all())
                                ->afterStateUpdated(function (Set $set): void {
                                    $set('first_group_id', null);
                                    $set('second_group_id', null);
                                }),
                            Select::make('first_group_id')->hiddenLabel()->required()->searchable()->preload()->native(false)
                                ->disabled(fn (Get $get): bool => (bool) $get('locked'))->dehydrated()
                                ->options(fn (Get $get, Select $component): array => $this->availableSlotCrossingOptions(
                                    $this->slotZonePositionOptions($phaseId, (int) ($get('slot_id') ?? 0), 1),
                                    $component,
                                    'first_group_id',
                                ))->live(),
                            Select::make('second_group_id')->hiddenLabel()->required()->searchable()->preload()->native(false)
                                ->disabled(fn (Get $get): bool => (bool) $get('locked'))->dehydrated()
                                ->options(fn (Get $get, Select $component): array => $this->availableSlotCrossingOptions(
                                    $this->slotZonePositionOptions(
                                        $phaseId, (int) ($get('slot_id') ?? 0), 2,
                                        [(int) ($get('first_group_id') ?? 0)],
                                    ),
                                    $component,
                                    'second_group_id',
                                ))->live(),
                        ])
                        ->defaultItems(1)->minItems(1)->addActionLabel('Agregar cruce')
                        ->reorderable(false)->columnSpanFull(),
                ];
            })
            ->modalHeading('Cruces manuales por horario')
            ->modalDescription('Elegí el 1.º de una zona y el 2.º de otra zona del mismo horario. Podés definir los cruces antes de conocer los jugadores clasificados.')
            ->modalWidth('7xl')->requiresConfirmation()
            ->action(function (Action $action, array $data, array $arguments): void {
                try {
                    $phase = $this->competition()->phases()->whereKey((int) ($arguments['phaseId'] ?? 0))
                        ->where('phase_type', 'slot_elimination')->where('is_enabled', true)->firstOrFail();
                    $crossings = $data['crossings'] ?? [];
                    $count = app(FiveQuillasCompetitionService::class)
                        ->createManualSlotElimination($phase, $crossings);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudieron guardar los cruces')
                        ->body(collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        ->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Cruces preparados')
                    ->body($count.' enfrentamientos quedaron cargados.')->send();
            });
    }

    /**
     * Lista clasificados de un puesto y horario ordenados por número de zona.
     */
    public function slotZonePositionOptions(int $phaseId, int $slotId, int $place, array $excludedGroups = []): array
    {
        if ($phaseId < 1 || $slotId < 1) {
            return [];
        }
        $phase = $this->competition()->phases()->find($phaseId);
        if (! $phase) {
            return [];
        }

        $previous = app(FiveQuillasCompetitionService::class)->previousPhaseFor($phase);
        if (! $previous || $previous->phase_type !== 'zones') {
            return [];
        }

        return $previous->groups()->where('tournament_slot_id', $slotId)
            ->with(['groupEntries.entry.player'])->get()
            ->sortBy(function ($group): array {
                preg_match('/(\d+)\s*$/', (string) $group->name, $matches);

                return [(int) ($matches[1] ?? PHP_INT_MAX), (int) $group->sort_order];
            })
            ->reject(fn ($group): bool => in_array((int) $group->id, $excludedGroups, true))
            ->mapWithKeys(function ($group) use ($place): array {
                $player = $group->groupEntries->firstWhere('final_place', $place)?->entry?->player?->full_name;

                return [$group->id => $place.'.º · '.$group->name.($player ? ' — '.$player : '')];
            })->all();
    }

    /**
     * Filtra opciones usadas por otros cruces sin ocultar la selección actual.
     */
    private function availableSlotCrossingOptions(array $options, Select $component, string $field): array
    {
        $currentGroupId = (int) ($component->getState() ?? 0);
        $selectedGroupIds = collect($component->getParentRepeater()?->getRawState() ?? [])
            ->map(fn (array $crossing): int => (int) ($crossing[$field] ?? 0))
            ->filter()
            ->reject(fn (int $groupId): bool => $groupId === $currentGroupId)
            ->unique()->values()->all();

        return collect($options)
            ->filter(fn ($label, $groupId): bool => (int) $groupId === $currentGroupId
                || ! in_array((int) $groupId, $selectedGroupIds, true))
            ->all();
    }

    /**
     * Configura la asignación de horarios y mesas de una fase.
     */
    public function schedulePhaseAction(): Action
    {
        return Action::make('schedulePhase')
            ->label('Asignar horarios')->icon('heroicon-o-clock')->color('primary')->size('sm')
            ->schema(function (array $arguments): array {
                $phase = $this->competition()->phases()->find((int) ($arguments['phaseId'] ?? 0));
                $options = collect(data_get($phase?->settings, 'schedules', []))
                    ->mapWithKeys(fn (array $schedule, int $index): array => [
                        $index => (string) ($schedule['name'] ?? 'Horario '.($index + 1)),
                    ])->all();

                $tableField = TextInput::make('tables')->label('Mesas disponibles para programar')->numeric()->integer()->minValue(1)->required()
                    ->default(data_get($phase?->settings, 'schedules.'.array_key_first($options).'.tables') ?? data_get($phase?->settings, 'tables'));

                return [
                    Hidden::make('schedule_revision')->default($phase?->scheduleRevision()),
                    Select::make('schedule_index')->label('Horario a asignar')
                        ->options($options)->default(array_key_first($options))->required()->native(false)->live()
                        ->afterStateUpdated(function ($state, Set $set) use ($phase): void {
                            $schedule = data_get($phase?->settings, 'schedules.'.(int) $state, []);
                            $set('starts_at', $schedule['starts_at'] ?? null);
                            $set('tables', $schedule['tables'] ?? data_get($phase?->settings, 'tables'));
                            $set('estimated_minutes', $schedule['estimated_minutes'] ?? data_get($phase?->settings, 'estimated_minutes'));
                        }),
                    DateTimePicker::make('starts_at')->label('Fecha y hora de inicio')->seconds(false)->required()
                        ->default(data_get($phase?->settings, 'schedules.'.array_key_first($options).'.starts_at')),
                    $tableField,
                    TextInput::make('estimated_minutes')->label('Duración estimada por partido (minutos)')->numeric()->integer()->minValue(1)->required()
                        ->default(data_get($phase?->settings, 'schedules.'.array_key_first($options).'.estimated_minutes') ?? data_get($phase?->settings, 'estimated_minutes')),
                ];
            })
            ->requiresConfirmation()
            ->modalDescription('Asigna la hora configurada a los partidos de este bloque. La mesa se elige después, al llamar cada partido.')
            ->action(function (Action $action, array $data, array $arguments): void {
                $phase = $this->competition()->phases()->whereKey((int) $arguments['phaseId'])
                    ->where('phase_type', '!=', 'zones')->where('is_enabled', true)->firstOrFail();
                $service = app(FiveQuillasCompetitionService::class);
                try {
                    $count = $service->scheduleConfiguredMatches($phase, (int) $data['schedule_index'], [
                        'starts_at' => $data['starts_at'],
                        'estimated_minutes' => (int) $data['estimated_minutes'],
                        'tables' => (int) $data['tables'],
                    ], (string) ($data['schedule_revision'] ?? ''));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudieron asignar los horarios')
                        ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Horarios asignados')
                    ->body($count > 0 ? $count.' partidos recibieron su horario.' : 'El bloque no tiene partidos pendientes de programación.')->send();
            });
    }

    /**
     * Informa el horario propio de una posición de la grilla, aun cuando sus
     * jugadores todavía no estén definidos.
     */
    public function scheduleWaitingMatchAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::schedule('scheduleWaitingMatch')
            ->fillForm(function (array $arguments): array {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));

                return [
                    'scheduled_at' => $match?->scheduled_at,
                    'match_revision' => $match?->editRevision(),
                ];
            })
            ->schema([
                Hidden::make('match_revision'),
                \App\Filament\Support\CompetitionMatchFields::startsAt('scheduled_at', 'Fecha y hora de la partida', required: true),
            ])
            ->modalHeading('Informar horario de la partida')
            ->modalDescription('El horario quedará asociado a esta partida y se conservará cuando se definan sus jugadores. La mesa se asignará recién al llamar la partida.')
            ->action(function (array $data, array $arguments): void {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                abort_unless($match, 404);

                try {
                    app(FiveQuillasCompetitionService::class)->scheduleWaitingMatch($match, (string) $data['scheduled_at'], (string) ($data['match_revision'] ?? ''));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudo actualizar el partido')
                        ->body(collect($exception->errors())->flatten()->first())->persistent()->send();

                    return;
                }

                Notification::make()->success()->title('Horario actualizado')
                    ->body('La partida quedó programada y conservará el horario cuando se definan los jugadores.')->send();
            });
    }

    /**
     * Permite corregir la regla o puntuación propuesta de una entrada final.
     */
    public function editFinalScoreAction(): Action
    {
        return Action::make('editFinalScore')
            ->label('Revisar puntuación')->icon('heroicon-o-pencil-square')->size('xs')->color('warning')
            ->fillForm(function (array $arguments): array {
                $entry = FiveQuillasEntry::query()->with('registration')->find((int) ($arguments['entryId'] ?? 0));
                $key = $entry?->registration?->tournament_instance_id
                    ? 'instance:'.$entry->registration->tournament_instance_id
                    : ($entry?->registration?->result_code ? 'code:'.$entry->registration->result_code : null);

                return ['scoring_rule' => $key];
            })
            ->schema([
                Select::make('scoring_rule')->label('Puntuación correspondiente')->options(fn (): array => $this->scoringRuleOptions())
                    ->searchable()->required(),
            ])->modalHeading('Revisar puntuación del jugador')
            ->action(function (array $data, array $arguments): void {
                $entry = FiveQuillasEntry::query()->where('competition_id', $this->competition()->id)
                    ->findOrFail((int) $arguments['entryId']);
                app(FiveQuillasCompetitionService::class)->assignSelectedScoringRule($entry, (string) $data['scoring_rule']);
                Notification::make()->success()->title('Puntuación actualizada')->send();
            });
    }

    /**
     * Confirma la acreditación final de puntos sin duplicar registros.
     */
    public function saveFinalScoringAction(): Action
    {
        return Action::make('saveFinalScoring')
            ->label('Guardar puntuación')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->size('sm')
            ->visible(fn (): bool => (bool) $this->record->type?->assigns_points
                && $this->competition()?->status === 'completed'
                && $this->competition()?->entries()->whereNotNull('final_position')->exists())
            ->requiresConfirmation()
            ->modalHeading('Guardar la puntuación definitiva')
            ->modalDescription('Se aplicará la tabla del tipo de torneo según las posiciones e instancias verificadas. Las puntuaciones anteriores que no coincidan con la tabla serán actualizadas; las correctas se conservarán.')
            ->action(function (): void {
                $summary = app(FiveQuillasCompetitionService::class)
                    ->commitFinalScoring($this->competition());
                Notification::make()->success()->title('Puntuación procesada')->body(sprintf(
                    '%d guardadas o actualizadas · %d ya correctas · %d sin regla · %d sin inscripción.',
                    $summary['assigned'],
                    $summary['existing'],
                    $summary['without_rule'],
                    $summary['without_registration'],
                ))->send();
            });
    }

    /**
     * Obtiene la puntuación calculada para mostrarla antes de confirmar.
     */
    public function proposedFinalPoints(FiveQuillasEntry $entry): ?float
    {
        $competition = $this->competition();

        return $competition
            ? app(FiveQuillasCompetitionService::class)->proposedPointsForEntry($this->record, $competition, $entry)
            : null;
    }

    /**
     * Lista reglas de puntuación elegibles para el tipo de torneo.
     */
    private function scoringRuleOptions(): array
    {
        $tournament = $this->record->loadMissing('type');

        return collect(app(\App\Services\TournamentScoringService::class)->getRules($tournament))
            ->mapWithKeys(function (array $rule): array {
                $key = ! empty($rule['tournament_instance_id'])
                    ? 'instance:'.$rule['tournament_instance_id']
                    : (! empty($rule['code']) ? 'code:'.$rule['code'] : null);
                if (! $key) {
                    return [];
                }

                return [$key => trim(($rule['description'] ?? $rule['code'] ?? 'Resultado').' · '.($rule['points'] ?? 0).' puntos')];
            })->all();
    }

    /**
     * Devuelve la instancia final persistida de una entrada.
     */
    public function finalInstanceLabel(FiveQuillasEntry $entry): string
    {
        $competition = $this->competition();

        return $competition
            ? app(FiveQuillasCompetitionService::class)->finalInstanceForEntry($competition, $entry)
            : 'Sin instancia';
    }

    /**
     * Obtiene los indicadores que justifican la posición final.
     */
    public function finalPerformance(FiveQuillasEntry $entry): array
    {
        $performance = app(FiveQuillasCompetitionService::class)
            ->finalStandingPerformance($this->competition(), (int) $entry->id);

        return [
            'sets_difference' => $performance['sets_difference'],
            'average' => number_format($performance['average'], 3, ',', '.'),
        ];
    }

    /**
     * Configura el formulario de sets y proclamación de ganador.
     */
    public function recordResultAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::result('recordResult')
            ->fillForm(function (array $arguments): array {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                $storedScores = is_array($match?->set_scores) ? $match->set_scores : [];
                $storedSets = $storedScores['sets'] ?? (array_is_list($storedScores) ? $storedScores : []);
                $sets = collect(is_array($storedSets) ? $storedSets : [])
                    ->filter(fn ($set): bool => is_array($set))
                    ->map(fn ($set): array => [
                        'player_one_points' => isset($set['player_one_points']) ? (int) $set['player_one_points'] : null,
                        'player_two_points' => isset($set['player_two_points']) ? (int) $set['player_two_points'] : null,
                    ])->values()->all();

                return [
                    'match_revision' => $match?->editRevision(),
                    'players_label' => $this->matchPlayersLabel((int) ($arguments['matchId'] ?? 0)),
                    'player_one_name' => $match?->playerOne?->player?->full_name ?? 'Jugador 1',
                    'player_two_name' => $match?->playerTwo?->player?->full_name ?? 'Jugador 2',
                    'declared_winner_id' => data_get($match?->set_scores, 'manual_winner') ? $match?->winner_entry_id : null,
                    ...collect(range(1, max(1, (int) ($match?->phase?->sets_to_play ?? 3))))
                        ->flatMap(fn (int $setNumber): array => [
                            'player_one_set_'.$setNumber => data_get($sets, ($setNumber - 1).'.player_one_points'),
                            'player_two_set_'.$setNumber => data_get($sets, ($setNumber - 1).'.player_two_points'),
                        ])->all(),
                ];
            })
            ->schema(function (array $arguments): array {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                $bestOf = max(1, (int) ($match?->phase?->sets_to_play ?? 3));
                $pointsPerSet = max(1, (int) ($match?->phase?->points_per_set ?? 60));
                $playerNames = [
                    1 => $match?->playerOne?->player?->full_name ?? 'Jugador 1',
                    2 => $match?->playerTwo?->player?->full_name ?? 'Jugador 2',
                ];

                $playerRow = function (int $playerNumber) use ($bestOf, $pointsPerSet, $playerNames): Grid {
                    $playerKey = $playerNumber === 1 ? 'one' : 'two';

                    return Grid::make(['default' => 2, 'sm' => $bestOf])
                        ->schema([
                            Placeholder::make('player_'.$playerNumber.'_label')->hiddenLabel()
                                ->content($playerNames[$playerNumber])
                                ->columnSpanFull()->extraAttributes(['style' => 'font-weight:800']),
                            ...collect(range(1, $bestOf))->map(fn (int $setNumber) => TextInput::make('player_'.$playerKey.'_set_'.$setNumber)
                                ->label('Set '.$setNumber)->numeric()->minValue(0)->maxValue($pointsPerSet)
                                ->nullable()
                                ->extraInputAttributes(['style' => 'text-align:center', 'inputmode' => 'numeric'])
                            )->all(),
                        ])->columnSpanFull();
                };

                return [
                    Hidden::make('match_revision'),
                    Hidden::make('players_label'),
                    Hidden::make('player_one_name'),
                    Hidden::make('player_two_name'),
                    ToggleButtons::make('declared_winner_id')->label('Proclamar ganador sin cargar los sets')
                        ->options(array_filter([
                            $match?->player_one_entry_id => $playerNames[1],
                            $match?->player_two_entry_id => $playerNames[2],
                        ]))
                        ->icons(array_filter([
                            $match?->player_one_entry_id => 'heroicon-o-trophy',
                            $match?->player_two_entry_id => 'heroicon-o-trophy',
                        ]))
                        ->colors(array_filter([
                            $match?->player_one_entry_id => 'warning',
                            $match?->player_two_entry_id => 'warning',
                        ]))
                        ->inline()->grouped()->columns(['default' => 1, 'sm' => 2])->live()
                        ->helperText('Seleccioná el nombre del ganador y presioná Confirmar. No se cargarán resultados por set.')
                        ->columnSpanFull(),
                    Grid::make(1)
                        ->schema([$playerRow(1), $playerRow(2)])
                        ->visible(fn (Get $get): bool => blank($get('declared_winner_id')))
                        ->columnSpanFull(),
                ];
            })
            ->modalHeading(fn (array $arguments): string => 'Resultado · '.$this->matchPlayersLabel((int) ($arguments['matchId'] ?? 0)))
            ->modalDescription('Cargá los sets que ya finalizaron o proclamá directamente al ganador sin informar los resultados de los sets.')
            ->modalWidth('3xl')
            ->action(function (array $data, array $arguments, Action $action): void {
                $match = FiveQuillasMatch::query()
                    ->whereHas('phase', fn ($query) => $query->where('competition_id', $this->competition()->id))
                    ->findOrFail((int) $arguments['matchId']);
                if (filled($data['declared_winner_id'] ?? null)) {
                    try {
                        $updatedMatch = app(FiveQuillasCompetitionService::class)->declareMatchWinner(
                            $match, (int) ($data['declared_winner_id'] ?? 0), (string) ($data['match_revision'] ?? ''),
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('No se pudo proclamar al ganador')
                            ->body(collect($exception->errors())->flatten()->first() ?? 'Revisá el jugador seleccionado.')
                            ->persistent()->send();
                        $action->halt();

                        return;
                    }
                    Notification::make()->success()->title('Ganador proclamado')
                        ->body('La partida quedó finalizada sin registrar resultados por set.')->send();

                    $this->promptQualifiedDraw($updatedMatch);

                    return;
                }
                $scores = collect(range(1, max(1, (int) $match->phase()->value('sets_to_play'))))
                    ->map(function (int $setNumber) use ($data): array {
                        $one = $data['player_one_set_'.$setNumber] ?? null;
                        $two = $data['player_two_set_'.$setNumber] ?? null;
                        $one = is_string($one) ? trim($one) : $one;
                        $two = is_string($two) ? trim($two) : $two;
                        $oneFilled = $one !== null && $one !== '';
                        $twoFilled = $two !== null && $two !== '';
                        if ($oneFilled !== $twoFilled) {
                            throw ValidationException::withMessages([
                                'scores' => 'Completá los dos puntajes del set '.$setNumber.' o dejá ambos vacíos.',
                            ]);
                        }

                        return [
                            'player_one_points' => $oneFilled ? (int) $one : null,
                            'player_two_points' => $twoFilled ? (int) $two : null,
                        ];
                    })
                    ->filter(fn (array $set): bool => $set['player_one_points'] !== null)
                    ->values()
                    ->all();
                try {
                    $updatedMatch = app(FiveQuillasCompetitionService::class)->recordMatchResult($match, $scores, (string) ($data['match_revision'] ?? ''));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()
                        ->title('No se pudo guardar el resultado')
                        ->body(collect($exception->errors())->flatten()->first() ?? 'Revisá los puntajes ingresados.')
                        ->persistent()
                        ->send();
                    $action->halt();

                    return;
                } catch (\Throwable $exception) {
                    report($exception);
                    Notification::make()->danger()
                        ->title('No se pudo guardar el resultado')
                        ->body('Ocurrió un error al procesar el partido. El detalle quedó registrado para su revisión.')
                        ->persistent()
                        ->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()
                    ->title($updatedMatch->status === 'completed' ? 'Resultado final guardado' : 'Resultado parcial guardado')
                    ->body($updatedMatch->status === 'completed'
                        ? 'El ganador, la clasificación y la progresión del cuadro fueron actualizados.'
                        : 'La partida continúa en curso y el resultado ya está disponible para el público.')
                    ->send();
                $this->promptQualifiedDraw($updatedMatch);
            });
    }

    /**
     * Abre el sorteo de número del clasificado cuando la fase requiere asignación por extracción.
     */
    private function promptQualifiedDraw(FiveQuillasMatch $match): void
    {
        if ($match->status !== 'completed' || ! $match->winner_entry_id
            || ! in_array($match->label, ['Definición del primer puesto', 'Definición del segundo puesto'], true)) {
            return;
        }
        $phase = $this->competition()->phases->where('is_enabled', true)
            ->where('sort_order', '>', $match->phase->sort_order)->sortBy('sort_order')->first();
        if ($phase?->phase_type === 'bracket' && $phase->seeding_method === 'number_draw'
            && ! data_get($phase->settings, 'draw_seed_assignments.'.(int) $match->winner_entry_id)) {
            $this->replaceMountedAction('zoneDrawNumber', ['phaseId' => $phase->id, 'entryId' => $match->winner_entry_id]);
        }
    }

    /**
     * Permite revertir un resultado y sus propagaciones derivadas.
     */
    public function resetResultAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::reset('resetResult')
            ->fillForm(fn (array $arguments): array => [
                'match_revision' => $this->competitionMatch((int) ($arguments['matchId'] ?? 0))?->editRevision(),
            ])
            ->schema([Hidden::make('match_revision')])
            ->action(function (array $data, array $arguments): void {
                $match = FiveQuillasMatch::query()
                    ->whereHas('phase', fn ($query) => $query->where('competition_id', $this->competition()->id))
                    ->findOrFail((int) $arguments['matchId']);

                try {
                    $this->executeMatchOperation(new \App\Services\Competition\IndividualMatchOperator($match, (string) ($data['match_revision'] ?? '')), 'reset');
                    $resetMatch = $match->fresh();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se puede reiniciar el partido')
                        ->body(collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        ->send();

                    return;
                }

                if ($resetMatch->status !== 'pending' || $resetMatch->winner_entry_id !== null) {
                    Notification::make()->danger()->title('No se pudo reiniciar el partido')
                        ->body('El resultado continúa guardado. Volvé a intentarlo y revisá el registro del sistema si el problema persiste.')
                        ->send();

                    return;
                }
                Notification::make()->success()->title('Partido reiniciado')
                    ->body('El resultado fue eliminado y el partido quedó como no jugado.')->send();
            });
    }

    /**
     * Corrige nombres de la primera ronda conservando números de posición.
     */
    public function correctMatchParticipantsAction(): Action
    {
        return Action::make('correctMatchParticipants')
            ->label('Corregir jugadores')
            ->icon('heroicon-o-pencil-square')
            ->color('warning')
            ->size('xs')
            ->iconButton()
            ->tooltip('Corregir jugadores del partido')
            ->fillForm(function (array $arguments): array {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));

                return [
                    'match_revision' => $match?->editRevision(),
                    'player_one_entry_id' => $match?->player_one_entry_id,
                    'player_two_entry_id' => $match?->player_two_entry_id,
                ];
            })
            ->schema(function (array $arguments): array {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                $options = $match
                    ? collect(app(FiveQuillasCompetitionService::class)->bracketParticipantRows($match->phase))
                        ->mapWithKeys(fn (array $row): array => [$row['entry_id'] => $row['seed_position'].' · '.$row['player_name']])->all()
                    : [];

                return [
                    Hidden::make('match_revision'),
                    Select::make('player_one_entry_id')->label('Primera posición')
                        ->options($options)->searchable()->placeholder('LIBRE'),
                    Select::make('player_two_entry_id')->label('Segunda posición')
                        ->options($options)->searchable()->placeholder('LIBRE'),
                ];
            })
            ->modalHeading('Corregir partido')
            ->modalDescription('Modificá únicamente las posiciones que todavía no comenzaron. Un jugador elegido se retira automáticamente de cualquier otro cruce pendiente de esta ronda.')
            ->action(function (Action $action, array $data, array $arguments): void {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                if (! $match) {
                    $action->halt();

                    return;
                }
                try {
                    app(FiveQuillasCompetitionService::class)->correctMatchParticipants(
                        $match,
                        filled($data['player_one_entry_id'] ?? null) ? (int) $data['player_one_entry_id'] : null,
                        filled($data['player_two_entry_id'] ?? null) ? (int) $data['player_two_entry_id'] : null,
                        (string) ($data['match_revision'] ?? ''),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('No se pudo corregir el partido')
                        ->body(collect($exception->errors())->flatten()->first() ?? $exception->getMessage())
                        ->persistent()->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Partido corregido')->send();
            });
    }

    /**
     * Construye una etiqueta breve con los jugadores de un partido.
     */
    private function matchPlayersLabel(int $matchId): string
    {
        $match = $this->competitionMatch($matchId);

        return ($match?->playerOne?->player?->full_name ?? 'A definir')
            .' vs '
            .($match?->playerTwo?->player?->full_name ?? 'A definir');
    }

    /**
     * Obtiene el vínculo del torneo con el club de marcadores para las acciones de Organización.
     */
    #[Computed]
    public function markerLink(): ?MarkerTournamentLink
    {
        return app(MarkerApi::class)->availableFor((int) $this->record->getKey())
            ? MarkerTournamentLink::query()->where('tournament_id', $this->record->getKey())->first()
            : null;
    }

    /**
     * Identifica las partidas ya enviadas para evitar ofrecer reintentos innecesarios.
     */
    #[Computed]
    public function sentMarkerMatchIds(): array
    {
        return $this->markerLink?->assignments()->whereIn('status', ['sent', 'conflict'])
            ->pluck('five_quillas_match_id')->map(fn ($id): int => (int) $id)->all() ?? [];
    }

    /** Obtiene vínculo y disponibilidad remotos sin utilizarlos como capacidad física del torneo. */
    private function markerTablesForOperation(): ?array
    {
        if (! $this->markerLink) {
            return null;
        }

        try {
            return app(TournamentMarkerService::class)->tableNumbers($this->markerLink);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['table_number' => $exception->getMessage()]);
        }
    }

    /**
     * Comprueba el permiso de competencia antes de operar sobre vínculos o partidas remotas.
     */
    private function authorizeMarkerAccess(): void
    {
        $user = Auth::user();
        abort_unless(Filament::getCurrentPanel()?->getId() === 'admin'
            && $user instanceof User && $user->canAccessTournament('ManageTournamentCompetition', $this->record), 403);
    }

    /**
     * Construye el formulario común de vinculación del club y delega la autenticación al servicio de marcadores.
     */
    public function connectMarkersAction(): Action
    {
        return Action::make('connectMarkers')
            ->label('Vincular marcadores')
            ->icon('heroicon-o-link')
            ->visible(fn (): bool => app(MarkerApi::class)->availableFor((int) $this->record->getKey()))
            ->fillForm(fn (): array => [
                'institution' => $this->markerLink?->club_code,
                'username' => $this->markerLink?->marker_username,
            ])
            ->schema(function (): array {
                $clubs = app(MarkerApi::class)->pilotClubOptions();
                $client = $clubs === null
                    ? TextInput::make('institution')->label('Cliente')->maxLength(64)
                        ->helperText('Ingresá el código del cliente registrado en el sistema de marcadores.')
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set): void {
                            $set('username', null);
                            $set('password', null);
                        })
                    : Select::make('institution')->label('Cliente de prueba')->options($clubs)->native(false)->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('username', null);
                            $set('password', null);
                        });
                $showCredentials = fn (Get $get): bool => $clubs === null
                    ? filled($get('institution'))
                    : isset($clubs[(string) $get('institution')]);

                $user = $clubs === null
                    ? TextInput::make('username')->maxLength(80)->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set) => $set('password', null))
                    : Select::make('username')->options(fn (Get $get): array => $this->markerPilotUserOptions((string) $get('institution')))
                        ->native(false)->live()
                        ->afterStateUpdated(fn (Set $set) => $set('password', null))
                        ->placeholder('Seleccioná un usuario habilitado');
                $showPassword = fn (Get $get): bool => $showCredentials($get) && filled($get('username'));

                return [
                    $client->required(),
                    $user->label('Usuario')->visible($showCredentials)->required(),
                    TextInput::make('password')->label('Contraseña')->visible($showPassword)->password()->required()->maxLength(128),
                ];
            })
            ->action(function (array $data, Action $action): void {
                $this->authorizeMarkerAccess();
                abort_unless(app(MarkerApi::class)->availableFor((int) $this->record->getKey()), 403);
                try {
                    app(TournamentMarkerService::class)->connect((int) $this->record->getKey(), $data);
                } catch (\Illuminate\Database\QueryException $exception) {
                    report($exception);
                    throw ValidationException::withMessages([
                        "mountedActions.{$action->getNestingIndex()}.data.password" => 'FAB no pudo guardar la vinculación. Revisá el registro del servidor de FAB.',
                    ]);
                } catch (RuntimeException $exception) {
                    throw ValidationException::withMessages([
                        "mountedActions.{$action->getNestingIndex()}.data.password" => $exception->getMessage(),
                    ]);
                }
                unset($this->markerLink);
                Notification::make()->success()->title('Club de marcadores vinculado')->send();
            });
    }

    /**
     * Resuelve las opciones de usuarios del club seleccionado durante la vinculación del piloto.
     */
    private function markerPilotUserOptions(string $club): array
    {
        try {
            return app(TournamentMarkerService::class)->pilotUsers($club);
        } catch (RuntimeException $exception) {
            Notification::make()->danger()->title('No se pudieron consultar los usuarios')->body($exception->getMessage())->send();

            return [];
        }
    }

    /**
     * Reutiliza el control de reintento para enviar una asignación pendiente sin duplicar la partida.
     */
    public function sendMarkerMatchAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::retry('sendMarkerMatch')
            ->action(function (array $arguments): void {
                $this->authorizeMarkerAccess();
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                $link = $this->markerLink;
                abort_unless($match && $link, 404);
                try {
                    app(TournamentMarkerService::class)->send($link, $match);
                } catch (RuntimeException $exception) {
                    Notification::make()->danger()->title('No se pudo enviar el partido')->body($exception->getMessage())->send();

                    return;
                }
                unset($this->sentMarkerMatchIds);
                Notification::make()->success()->title('Partido enviado')->body('Mesa '.$match->table_number)->send();
            });
    }

    /** Busca un partido dentro de la competencia abierta. */
    private function competitionMatch(int $matchId): ?FiveQuillasMatch
    {
        if ($matchId < 1 || ! $this->competition()) {
            return null;
        }

        return FiveQuillasMatch::query()
            ->whereHas('phase', fn ($query) => $query->where('competition_id', $this->competition()->id))
            ->with(['phase', 'playerOne.player', 'playerTwo.player'])
            ->find($matchId);
    }

    /**
     * Marca un partido como llamado para su disputa.
     */
    public function callMatchAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::call('callMatch')
            ->fillForm(function (array $arguments): array {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));

                return [
                    'table_number' => $match?->table_number,
                    'match_revision' => $match?->editRevision(),
                ];
            })
            ->schema(function (array $arguments): array {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                $options = [];
                try {
                    if ($match) {
                        $options = app(FiveQuillasCompetitionService::class)->availableTableOptions($match, $this->markerTablesForOperation());
                    }
                    $tableHint = $this->markerLink
                        ? $this->markerLink->club_name.' · '.count($options).' mesas configuradas libres'
                        : 'Solo se muestran mesas libres.';
                } catch (ValidationException $exception) {
                    $tableHint = collect($exception->errors())->flatten()->first();
                }

                return [
                    Hidden::make('match_revision'),
                    Select::make('table_number')
                        ->label('Mesa disponible')
                        ->options($options)
                        ->placeholder($options === [] ? 'No hay mesas disponibles' : 'Seleccioná una mesa')
                        ->helperText($tableHint)
                        ->native(false)
                        ->searchable()
                        ->required(),
                ];
            })
            ->modalHeading('Llamar partido')
            ->modalDescription(fn (): string => $this->markerLink
                ? 'El partido se envía automáticamente cuando la mesa elegida tiene una tablet vinculada.'
                : 'Asigná la mesa disponible al momento de llamar a los jugadores.')
            ->action(function (array $data, array $arguments): void {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                abort_unless($match, 404);

                $link = $this->markerLink;
                $table = (int) $data['table_number'];
                $revision = (string) ($data['match_revision'] ?? '');
                $sent = false;

                try {
                    if ($link) {
                        $this->authorizeMarkerAccess();
                        $sent = app(TournamentMarkerService::class)->callAndSend($link, $match, $table, $revision);
                        unset($this->sentMarkerMatchIds);
                    } else {
                        app(FiveQuillasCompetitionService::class)->callMatch($match, $table, $revision);
                    }
                } catch (ValidationException|RuntimeException $exception) {
                    $message = $exception instanceof ValidationException
                        ? collect($exception->errors())->flatten()->first()
                        : $exception->getMessage();
                    Notification::make()->danger()->title('No se pudo completar el llamado')
                        ->body($message)->persistent()->send();

                    return;
                }
                Notification::make()->success()->title($sent ? 'Partido llamado y enviado a la tablet' : 'Partido llamado')
                    ->body('Mesa '.$table.' quedó asignada.')->send();
            });
    }

    /**
     * Cancela el llamado de un partido que todavía no comenzó y libera su mesa.
     */
    public function cancelMatchCallAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::cancel('cancelMatchCall')
            ->fillForm(fn (array $arguments): array => [
                'match_revision' => $this->competitionMatch((int) ($arguments['matchId'] ?? 0))?->editRevision(),
            ])
            ->schema([Hidden::make('match_revision')])
            ->requiresConfirmation()
            ->modalHeading('Cancelar llamado')
            ->modalDescription(fn (): string => $this->markerLink
                ? 'Si la tablet recibió el partido, se cerrará y liberará la mesa. Los puntos en juego se descartarán.'
                : 'El partido dejará de estar llamado y la mesa quedará disponible para otro encuentro.')
            ->action(function (array $data, array $arguments): void {
                $match = $this->competitionMatch((int) ($arguments['matchId'] ?? 0));
                abort_unless($match, 404);

                try {
                    $this->executeMatchOperation(new \App\Services\Competition\IndividualMatchOperator($match, (string) ($data['match_revision'] ?? ''), $this->markerLink), 'cancel');
                } catch (ValidationException|RuntimeException $exception) {
                    $message = $exception instanceof ValidationException ? collect($exception->errors())->flatten()->first() : $exception->getMessage();
                    Notification::make()->danger()->title('No se pudo actualizar el partido')
                        ->body($message)->persistent()->send();

                    return;
                }
                unset($this->sentMarkerMatchIds);
                Notification::make()->success()->title('Llamado cancelado')
                    ->body('La mesa quedó disponible.')->send();
            });
    }

    /**
     * Prepara fases, horarios, tablas, clasificados y estados para la vista.
     */
    protected function getViewData(): array
    {
        $competitionViewRevision = CompetitionOrganizationUpdates::revisionFor((int) $this->record->getKey());
        $competition = $this->competition();
        if ($competition) {
            $service = app(FiveQuillasCompetitionService::class);
            $service->reopenIncompleteConcurrentPhases($competition);
            $isCircuit = data_get($competition->settings, 'format') === 'circuit_argentino';
            if ($isCircuit) {
                $service->refreshEntryPhaseAssignments($competition);
                $service->skipUnnecessaryCircuitPlayIn($competition);
                $competition = $this->competition();
            }
            // La renderización no debe reconstruir una grilla ya confeccionada.
            $competition->phases->where('phase_type', 'bracket')->each(function ($phase) use ($service, $isCircuit): void {
                try {
                    $service->reconcileBracketRounds($phase);
                    $phase->refresh()->load('matches');
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Revisar rondas de la grilla')
                        ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                }
                $refreshDirectEntries = $isCircuit && in_array($phase->code, ['national', 'master-final'], true)
                    && ! $phase->matches()->whereIn('status', ['called', 'in_progress', 'completed'])
                        ->where('is_bye', false)->exists();
                if ($phase->matches()->doesntExist() || $refreshDirectEntries) {
                    try {
                        // Muestra desde el inicio la estructura y los ingresos
                        // directos, sin anticipar clasificados por resultados.
                        $service->ensureBracketSkeleton($phase);
                        $phase->refresh()->load('matches');
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                } else {
                    $service->refreshEmptyZoneBracket($phase);
                }
                $service->repairPreviousResultsBracket($phase);
                try {
                    $service->resolveBracketByes($phase);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Revisar incomparecencia')
                        ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                }
            });
            $service->ensureFinalStandingsOrder($competition);
            $competition = $this->competition();
        }
        $entries = $competition?->entries->where('status', '!=', 'withdrawn') ?? collect();
        $pendingEntries = $competition
            ? app(FiveQuillasCompetitionService::class)->unassignedCompetitionEntries($competition)
            : collect();
        $logoPath = $this->record->publicationLogoPath();
        $start = $this->record->start_date;
        $end = $this->record->end_date;
        $tournamentCompleted = $competition
            && ($competition->status === 'completed'
                || ! $competition->phases()->where('is_enabled', true)->where('status', '!=', 'completed')->exists());
        $finalPhase = $competition?->phases
            ->where('phase_type', '!=', 'zones')
            ->sortByDesc('sort_order')
            ->first();
        $championEntry = $tournamentCompleted
            ? ($competition->entries->firstWhere('final_position', 1)
                ?: $finalPhase?->matches->where('status', 'completed')
                    ->sortByDesc(fn ($match): int => ((int) $match->round_number * 100000) + (int) $match->bracket_order)
                    ->first()?->winner)
            : null;
        $championPhoto = $championEntry?->player?->photo_path;

        return [
            'competition' => $competition,
            'competitionViewRevision' => $competitionViewRevision,
            'competitionLayoutVersion' => $this->competitionLayoutVersion ??= CompetitionViewVersion::current(organization: true),
            'entriesBySlot' => $entries->groupBy(fn ($entry): string => $entry->sourceSlot?->name ?? 'SIN HORARIO ASIGNADO'),
            'entriesByPhase' => $pendingEntries
                ->groupBy(fn ($entry): string => $entry->entryPhase?->name ?? 'PRIMERA FASE'),
            'publicJsonUrl' => $competition?->is_public
                ? route('five-quillas-competition.public', ['slug' => $competition->public_slug])
                : null,
            'publicPageUrl' => $competition?->is_public
                ? route('five-quillas-competition.page', ['slug' => $competition->public_slug])
                : null,
            'broadcastUrl' => $competition && (bool) data_get($competition->settings, 'broadcast.enabled', false)
                ? route('five-quillas-competition.broadcast', ['slug' => $competition->public_slug])
                : null,
            'tournamentInfo' => [
                'name' => $this->record->name,
                'venue' => $this->record->venueName(),
                'date' => $start
                    ? ($end && ! $end->isSameDay($start)
                        ? $start->format(config('cliente.formato_fecha')).' al '.$end->format(config('cliente.formato_fecha'))
                        : $start->format(config('cliente.formato_fecha')))
                    : 'Sin fecha',
                'type' => $this->record->type?->name ?? 'Sin tipo',
                'official' => $this->record->type?->is_official ? 'Oficial' : 'No oficial',
                'modality' => $this->record->tournamentModalities->pluck('modality.name')->filter()->implode(', ') ?: 'Sin modalidad',
                'logo' => $logoPath ? Storage::disk('public_path')->url($logoPath) : null,
            ],
            'champion' => $championEntry?->player ? [
                'name' => $championEntry->player->full_name,
                'photo' => $championPhoto ? Storage::disk('public_path')->url($championPhoto) : null,
            ] : null,
        ];
    }
}
