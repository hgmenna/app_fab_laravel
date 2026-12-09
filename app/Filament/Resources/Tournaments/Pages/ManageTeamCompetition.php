<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Filament\Resources\Tournaments\TournamentResource;
use App\Models\Player;
use App\Models\TeamCompetition;
use App\Models\TournamentModality;
use App\Models\User;
use App\Services\MarkerApi;
use App\Services\TeamCompetitionPublication;
use App\Services\TeamCompetitionService;
use App\Services\TeamFivePinsRules;
use App\Services\TeamMarkerService;
use App\Services\TournamentMarkerService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/** Coordina formularios y acciones de Organización por equipos reutilizando página base, controles y campos compartidos. */
class ManageTeamCompetition extends CompetitionPage
{
    use InteractsWithRecord;

    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentResource::class;

    /** Plantilla Blade que presenta el estado del componente o página. */
    protected string $view = 'filament.resources.tournaments.pages.manage-team-competition';

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Competencia';

    /** Identificador de la configuración de modalidad seleccionada. */
    #[Locked]
    public ?int $modalityId = null;

    /** Fase seleccionada en la navegación de la competencia por equipos. */
    #[Url(as: 'fase', except: 'zones')]
    public string $teamPhase = 'zones';

    /** Zona seleccionada dentro de la fase de grupos. */
    #[Url(as: 'zona')]
    public ?string $teamZone = null;

    /** Último error de comunicación con el servidor de marcadores. */
    #[Locked]
    public ?string $markerError = null;

    /**
     * Selecciona una fase válida y conserva la navegación de Organización en la URL.
     */
    public function selectTeamPhase(string $phase): void
    {
        $this->authorizeCompetition();
        abort_unless(in_array($phase, ['zones', 'knockout'], true), 422);
        $this->teamPhase = $phase;
    }

    /**
     * Selecciona una zona existente sin reconstruir enfrentamientos ni resultados.
     */
    public function selectTeamZone(string $zone): void
    {
        $this->authorizeCompetition();
        abort_unless(collect($this->state()['groups'])->contains('id', $zone), 422);
        $this->teamZone = $zone;
        $this->teamPhase = 'zones';
    }

    /**
     * Resuelve el registro solicitado y prepara el estado inicial del componente antes de mostrarlo.
     */
    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $user = auth()->user();
        abort_unless(Filament::getCurrentPanel()?->getId() === 'admin'
            && $this->record->discipline?->code === 'five_quillas' && $user instanceof User
            && $user->canAccessTournament('ManageTournamentCompetition', $this->record), 403);
        $this->modalityId = $this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))
            ->when(request()->filled('modalidad'), fn ($query) => $query->whereKey((int) request('modalidad')))->value('id');
        abort_unless($this->modalityId, 404);
    }

    /**
     * Entrega el título usado por el panel para identificar la página de competencia.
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
     * Resuelve la configuración deportiva seleccionada para operar sobre sus inscripciones y competencia.
     */
    private function modality(): TournamentModality
    {
        return $this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->with('modality')->findOrFail($this->modalityId);
    }

    /**
     * Obtiene el estado persistido de la competencia para la modalidad activa.
     */
    private function state(): array
    {
        return TeamCompetition::where('tournament_modality_id', $this->modalityId)->first()?->state
            ?? ['groups' => [], 'matches' => [], 'knockout' => [], 'seed_order' => []];
    }

    /**
     * Relaciona identificadores de inscripción con sus nombres visibles de competencia.
     */
    private function labels(): array
    {
        return app(TeamCompetitionService::class)->teams($this->modality())->mapWithKeys(fn ($team): array => [$team->id => $team->competition_name])->all();
    }

    /**
     * Ejecuta una operación autorizada y convierte sus errores de validación en avisos del panel.
     *
     * @param  callable  $callback  Operación del consumidor ejecutada bajo las validaciones y el bloqueo del servicio.
     */
    private function perform(callable $callback, Action $action): void
    {
        $this->authorizeCompetition();
        try {
            $callback();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Revisá la competencia por equipos')
                ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
            $action->halt();

            return;
        } catch (\RuntimeException $exception) {
            Notification::make()->danger()->title('Marcadores')->body($exception->getMessage())->send();
            $action->halt();

            return;
        }
        Notification::make()->success()->title('Cambios guardados')->send();
    }

    /**
     * Construye los formularios y acciones de configuración de la competencia y delega su ejecución a servicios.
     */
    private function competitionActions(): array
    {
        $actions = [
            $this->connectTeamMarkersAction(),
            Action::make('teamModality')->label('Configurar formato')->icon('heroicon-o-adjustments-horizontal')->color('info')
                ->modalWidth('7xl')
                ->fillForm(fn () => ['id' => $this->modalityId, 'settings' => [
                    'zones' => TeamCompetitionService::phaseConfiguration($this->state(), false)->toArray(),
                    'knockout' => TeamCompetitionService::phaseConfiguration($this->state(), true)->toArray(),
                ]])->schema([
                    Select::make('id')->label('Modalidad de equipos')->required()->options(fn () => $this->record->tournamentModalities()
                        ->with('modality')->get()->mapWithKeys(fn ($item) => [$item->id => $item->modality->name])),
                    $this->phaseConfigurationSection('zones', 'Fase de zonas'),
                    $this->phaseConfigurationSection('knockout', 'Eliminación'),
                ])->action(function (array $data, Action $action): void {
                    $this->authorizeCompetition();
                    $selected = $this->record->tournamentModalities()->with('modality')->findOrFail((int) $data['id']);
                    if ((int) $selected->modality->players_per_registration !== 4) {
                        $this->redirect(TournamentResource::getUrl('competition', ['record' => $this->record]));

                        return;
                    }
                    $this->modalityId = (int) $data['id'];
                    $this->perform(fn () => app(TeamCompetitionService::class)->saveConfiguration($this->modality(), $data['settings']), $action);
                }),
            Action::make('teamGroups')->label('Configurar zonas')->fillForm(fn () => ['groups' => $this->state()['groups'], 'count' => 4])
                ->schema([
                    TextInput::make('count')->label('Cantidad de zonas vacías')->numeric()->integer()->minValue(1)->maxValue(128),
                    \Filament\Schemas\Components\Actions::make([
                        Action::make('generateTeamGroups')->label('Generar zonas vacías')->requiresConfirmation()
                            ->action(fn (Get $get, Set $set) => $set('groups', collect(range(1, max(1, min(128, (int) $get('count')))))
                                ->map(fn ($n) => ['name' => 'Zona '.$n, 'teams' => []])->all())),
                    ]),
                    Repeater::make('groups')->label('Zonas preliminares')->minItems(1)->schema([
                        TextInput::make('name')->label('Nombre')->required()->maxLength(255),
                        Select::make('teams')->label('Equipos')->multiple()->searchable()->live()->distinct()
                            ->options(function (Select $component): array {
                                $selected = array_map('intval', $component->getState() ?? []);
                                $used = collect($component->getParentRepeater()?->getRawState() ?? [])
                                    ->pluck('teams')->flatten()->map(fn ($id) => (int) $id)->diff($selected)->all();

                                return array_diff_key($this->labels(), array_flip($used));
                            })->maxItems(4),
                    ]),
                ])->modalWidth('5xl')
                ->action(fn (array $data, Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->saveGroups($this->modality(), $data['groups']), $action)),
            Action::make('confirmTeamGroups')->label('Asignar horario y confirmar zonas')->schema([
                CheckboxList::make('groups')->label('Zonas preliminares')->required()->options(fn () => collect($this->state()['groups'])->where('confirmed', false)->mapWithKeys(fn ($g) => [$g['id'] => $g['name']])->all()),
                Select::make('slot')->label('Horario')->required()->options(fn () => $this->modality()->slots()->where('is_active', true)->whereNotNull('starts_at')->pluck('name', 'id'))
                    ->createOptionForm([TextInput::make('name')->label('Nombre')->required()->maxLength(255), DateTimePicker::make('starts_at')->label('Fecha y hora')->required(), TextInput::make('max_players')->label('Cupo de equipos')->integer()->numeric()->minValue(1)->required()])
                    ->createOptionUsing(fn (array $data) => $this->modality()->slots()->create($data + ['tournament_id' => $this->record->id, 'is_active' => true])->id),
            ])->action(fn (array $data, Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->confirmGroups($this->modality(), $data['groups'], (int) $data['slot']), $action)),
            $this->penaltiesAction(), $this->seedingAction(),
            Action::make('teamKnockout')->label('Completar grilla final')->requiresConfirmation()
                ->visible(fn (): bool => (bool) ($this->state()['knockout_auto_paused'] ?? false))
                ->action(fn (Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->createKnockout($this->modality()), $action)),
            Action::make('resetTeamKnockout')->label('Retirar eliminación sin disputar')->color('danger')->requiresConfirmation()
                ->visible(fn (): bool => ! empty($this->state()['knockout']))
                ->action(fn (Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->resetKnockout($this->modality()), $action)),
            $this->configureTeamPublicAction(),
        ];

        return $actions;
    }

    /**
     * Expone los controles comunes del encabezado y conserva su orden operativo.
     */
    protected function getHeaderActions(): array
    {
        $actions = $this->competitionActions();

        return [$actions[0], $actions[8], $actions[1]];
    }

    /** Construye una sección de fase con los mismos campos parametrizados de distancia y planificación usados en individuales. */
    private function phaseConfigurationSection(string $phase, string $label): \Filament\Schemas\Components\Section
    {
        $fields = [];
        foreach (['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'] as $key => $name) {
            $fields[] = \App\Filament\Support\CompetitionMatchFields::points('settings.'.$phase.'.targets.'.$key, $name.' · Puntos', $key === 'relay' ? 4 : 1);
        }

        return \Filament\Schemas\Components\Section::make($label)->schema([
            Grid::make(4)->schema($fields),
            Grid::make(3)->schema([
                \App\Filament\Support\CompetitionMatchFields::tables('settings.'.$phase.'.tables', required: true),
                \App\Filament\Support\CompetitionMatchFields::estimatedMinutes('settings.'.$phase.'.estimated_minutes', required: true),
                \App\Filament\Support\CompetitionMatchFields::restMinutes('settings.'.$phase.'.rest_minutes'),
            ]),
            \App\Filament\Support\CompetitionMatchFields::startsAt('settings.'.$phase.'.starts_at', 'Fecha y hora de inicio'),
        ]);
    }

    /**
     * Devuelve las acciones de configuración correspondientes a la fase indicada.
     */
    public function getTeamPhaseActions(string $phase): array
    {
        $actions = $this->competitionActions();

        return $phase === 'zones' ? [$actions[2], $actions[3], $actions[4], $actions[5]] : [$actions[6], $actions[7]];
    }

    /**
     * Expone el formulario de zonas dentro de las acciones de la fase de grupos.
     */
    public function teamGroupsAction(): Action
    {
        return $this->competitionActions()[2];
    }

    /**
     * Expone la confirmación de zonas y la asignación del horario elegido.
     */
    public function confirmTeamGroupsAction(): Action
    {
        return $this->competitionActions()[3];
    }

    /**
     * Expone la carga de tiros de desempate de una zona.
     */
    public function teamPenaltiesAction(): Action
    {
        return $this->competitionActions()[4];
    }

    /**
     * Expone la resolución del orden de clasificación cuando existe igualdad reglamentaria.
     */
    public function teamSeedingAction(): Action
    {
        return $this->competitionActions()[5];
    }

    /**
     * Solicita al servicio la preparación de la eliminación con los clasificados resueltos.
     */
    public function teamKnockoutAction(): Action
    {
        return $this->competitionActions()[6];
    }

    /**
     * Solicita retirar una eliminación sin juego, preservando las comprobaciones deportivas del servicio.
     */
    public function resetTeamKnockoutAction(): Action
    {
        return $this->competitionActions()[7];
    }

    /**
     * Localiza un enfrentamiento por identificador entre las zonas y la grilla anticipada o definitiva.
     */
    private function match(string $id): array
    {
        $state = $this->state();

        return collect([...$state['matches'], ...app(TeamCompetitionService::class)->knockoutDisplay($state)])->firstWhere('id', $id) ?? abort(404);
    }

    /**
     * Construye el formulario de formación de ambos equipos y delega su validación y almacenamiento.
     */
    public function teamResultAction(): Action
    {
        return Action::make('teamResult')->label('Formación')->icon('heroicon-o-users')->iconButton()->tooltip('Definir formación de los equipos')->size('sm')->color('gray')->modalWidth('6xl')
            ->fillForm(function (array $arguments): array {
                $match = $this->match($arguments['match']);
                $data = [];
                foreach ([0, 1] as $side) {
                    foreach (range(0, 7) as $position) {
                        $data['line_'.$side.'_'.$position] = $match['lineups'][$side][$position] ?? null;
                    }
                }

                return $data;
            })->schema(function (array $arguments): array {
                if (blank($arguments['match'] ?? null)) {
                    return [];
                }
                $match = $this->match($arguments['match']);
                $fields = [];
                $labels = $this->labels();
                $teams = app(TeamCompetitionService::class)->teams($this->modality());
                foreach ([0, 1] as $side) {
                    $team = $teams->get($match['teams'][$side]);
                    $options = Player::whereKey([...($team?->participantIds() ?? []), ...($team?->reserve_player_ids ?? [])])->get()->mapWithKeys(fn ($player) => [$player->id => $player->full_name]);
                    foreach (['Individual A', 'Individual B', 'Parejas · jugador 1', 'Parejas · jugador 2', 'Relevo 1', 'Relevo 2', 'Relevo 3', 'Relevo 4'] as $position => $role) {
                        $fields[] = Select::make('line_'.$side.'_'.$position)->label(($labels[$team?->id] ?? 'Equipo').' · '.$role)
                            ->options(function (Get $get) use ($options, $side, $position): array {
                                $positions = $position < 4 ? range(0, 3) : range(4, 7);
                                $used = collect($positions)->reject(fn ($peer) => $peer === $position)
                                    ->map(fn ($peer) => $get('line_'.$side.'_'.$peer))->filter()->map(fn ($id) => (int) $id)->all();

                                return $options->except($used)->all();
                            })->live()->required()->searchable();
                    }
                }

                return [Grid::make(2)->schema($fields)];
            })
            ->action(function (array $data, array $arguments, Action $action): void {
                $scores = $this->match($arguments['match'])['result']['scores'] ?? [];
                $lineups = [];
                foreach ([0, 1] as $side) {
                    foreach (range(0, 7) as $position) {
                        $lineups[$side][] = (int) $data['line_'.$side.'_'.$position];
                    }
                }
                $this->perform(fn () => app(TeamCompetitionService::class)->saveResult($this->modality(), $arguments['match'], $scores, $lineups), $action);
            });
    }

    /**
     * Programa una o varias partidas del enfrentamiento sin reservar mesas ni iniciar el juego.
     */
    public function teamScheduleAction(): Action
    {
        $rubbers = ['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'];

        return \App\Filament\Support\CompetitionMatchActions::schedule('teamSchedule')->label(function (array $arguments): string {
            $date = isset($arguments['match'], $arguments['rubber']) ? (TeamCompetitionService::rubberSchedule($this->match($arguments['match']), $arguments['rubber'])['starts_at'] ?? null) : null;

            return $date ? \Carbon\Carbon::parse($date)->format('d/m H:i') : 'Sin horario';
        })->modalHeading('Programar horario de la partida')
            ->modalWidth('lg')
            ->fillForm(function (array $arguments): array {
                $match = $this->match($arguments['match']);
                $suggested = app(TeamCompetitionService::class)->suggestedSchedule($this->state(), $match);
                $data = [];
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    $data[$key.'_table'] = TeamCompetitionService::rubberSchedule($match, $key)['table'] ?? null;
                    $data[$key.'_starts_at'] = TeamCompetitionService::rubberSchedule($match, $key)['starts_at'] ?? ($suggested[$key]['starts_at'] ?? null);
                }

                return $data;
            })->schema(function (array $arguments) use ($rubbers): array {
                $fields = [];
                foreach ($rubbers as $key => $label) {
                    if (isset($arguments['rubber']) && $arguments['rubber'] !== $key) {
                        continue;
                    }
                    $fields[] = \App\Filament\Support\CompetitionMatchFields::startsAt($key.'_starts_at', $label.' · Fecha y hora');
                }

                return [Grid::make(2)->schema($fields)];
            })
            ->action(function (array $data, array $arguments, Action $action): void {
                $match = $this->match($arguments['match']);
                $schedule = [];
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    if ($planned = TeamCompetitionService::rubberSchedule($match, $key)) {
                        $schedule[$key] = $planned;
                    }
                }
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    if (isset($arguments['rubber']) && $arguments['rubber'] !== $key) {
                        continue;
                    }
                    $schedule[$key] = ['table' => $schedule[$key]['table'] ?? null, 'starts_at' => $data[$key.'_starts_at'] ?? null];
                }
                $this->perform(fn () => app(TeamCompetitionService::class)->saveSchedule($this->modality(), $arguments['match'], $schedule), $action);
            });
    }

    /**
     * Construye la carga de tiros reglamentarios y guarda los desempates a través del servicio.
     */
    private function penaltiesAction(): Action
    {
        return Action::make('teamPenalties')->label('Tiros de desempate')->schema([
            Select::make('group')->label('Zona')->required()->options(fn () => collect($this->state()['groups'])->mapWithKeys(fn ($g) => [$g['id'] => $g['name']]))->live()
                ->afterStateUpdated(function ($state, Set $set): void {
                    $group = collect($this->state()['groups'])->firstWhere('id', $state);
                    $set('shots', collect($group['teams'] ?? [])->map(fn ($id) => ['team' => $id, 'values' => implode(',', $group['penalties'][$id] ?? [])])->all());
                }),
            Repeater::make('shots')->label('Cuatro tiros iniciales y luego tiros adicionales')->addable(false)->deletable(false)->reorderable(false)->schema([
                Select::make('team')->label('Equipo')->options(fn () => $this->labels())->disabled()->dehydrated(),
                TextInput::make('values')->label('Puntos de cada tiro separados por coma'),
            ]),
        ])->action(function (array $data, Action $action): void {
            $this->perform(fn () => app(TeamCompetitionService::class)->change($this->modality(), function (&$state) use ($data) {
                if (count($state['knockout'])) {
                    throw ValidationException::withMessages(['teams' => 'La eliminación ya está preparada.']);
                }
                $found = false;
                foreach ($state['groups'] as &$group) {
                    if ($group['id'] === $data['group']) {
                        $found = true;
                        foreach ($data['shots'] as $row) {
                            if (! in_array((int) $row['team'], $group['teams'], true)) {
                                abort(422);
                            }
                            $group['penalties'][$row['team']] = blank($row['values'] ?? null) ? [] : array_map('trim', explode(',', $row['values']));
                        }
                        app(TeamCompetitionService::class)->groupStandings($state, $group);
                    }
                }
                if (! $found) {
                    abort(404);
                }
            }), $action);
        });
    }

    /**
     * Construye la resolución manual del orden entre equipos que siguen empatados.
     */
    private function seedingAction(): Action
    {
        return Action::make('teamSeeding')->label('Resolver empate del orden general')
            ->fillForm(fn () => ['order' => collect(app(TeamCompetitionService::class)->rankedTeams($this->state())['rows'])->map(fn ($row) => ['team' => $row['id']])->all()])
            ->schema([Repeater::make('order')->label('Orden arbitral sólo para igualdad exacta de puesto, puntos y promedio')->addable(false)->deletable(false)->reorderable()->schema([
                Select::make('team')->label('Equipo')->options(fn () => $this->labels())->disabled()->dehydrated(),
            ])])->action(function (array $data, Action $action): void {
                $this->perform(fn () => app(TeamCompetitionService::class)->change($this->modality(), function (&$state) use ($data) {
                    if (count($state['knockout'])) {
                        throw ValidationException::withMessages(['teams' => 'La eliminación ya está preparada.']);
                    }
                    $ids = array_map('intval', array_column($data['order'], 'team'));
                    $expected = collect($state['groups'])->flatMap(fn ($group) => $group['teams'])->sort()->values()->all();
                    $sorted = $ids;
                    sort($sorted);
                    if ($sorted !== $expected) {
                        abort(422);
                    }
                    $state['seed_order'] = $ids;
                }), $action);
            });
    }

    /**
     * Reutiliza el acceso común de vinculación del club con el servidor de marcadores.
     */
    public function connectTeamMarkersAction(): Action
    {
        return Action::make('connectTeamMarkers')->label('Vincular marcadores')
            ->visible(fn () => app(MarkerApi::class)->availableFor((int) $this->record->id))
            ->schema([
                TextInput::make('institution')->label('Código del club')->required()->maxLength(64),
                TextInput::make('username')->label('Usuario del marcador')->required()->maxLength(80),
                TextInput::make('password')->label('Contraseña')->password()->required()->maxLength(128),
            ])->action(fn (array $data, Action $action) => $this->perform(fn () => app(TournamentMarkerService::class)->connect((int) $this->record->id, $data), $action));
    }

    /**
     * Configura qué fases, zonas y secciones se publican en la web y en la transmisión.
     */
    public function configureTeamPublicAction(): Action
    {
        $phaseOptions = ['zones' => 'Fase de zonas', 'knockout' => 'Eliminación / Grilla final'];
        $slots = fn () => app(TeamCompetitionPublication::class)->slotOptions($this->state(), $this->modality()->slots()->pluck('name', 'id')->all());
        $link = function (string $route): \Illuminate\Support\HtmlString {
            $competition = TeamCompetition::where('tournament_modality_id', $this->modalityId)->first();
            if (! $competition) {
                return new \Illuminate\Support\HtmlString('Guardá la configuración para generar el enlace.');
            }
            $url = e(route($route, $competition->public_slug));

            return new \Illuminate\Support\HtmlString('<div style="display:flex;gap:.5rem;flex-wrap:wrap"><code style="overflow-wrap:anywhere">'.$url.'</code><button type="button" data-copy-url="'.$url.'" onclick="navigator.clipboard.writeText(this.dataset.copyUrl)">Copiar</button><a href="'.$url.'" target="_blank" rel="noopener">Abrir</a></div>');
        };

        return Action::make('configureTeamPublic')->label('Configurar vista pública')->icon('heroicon-o-eye')->color('success')->modalWidth('3xl')
            ->fillForm(function (): array {
                $competition = TeamCompetition::where('tournament_modality_id', $this->modalityId)->first();

                return app(TeamCompetitionPublication::class)->defaults($this->state(), (bool) $competition?->is_public);
            })->schema([
                Toggle::make('web_enabled')->label('Publicar resultados en la web')->live(),
                CheckboxList::make('web_phase_ids')->label('Fases visibles en la web')->options($phaseOptions)->visible(fn (Get $get) => (bool) $get('web_enabled')),
                CheckboxList::make('web_zone_slot_keys')->label('Horarios de zonas visibles en la web')->options($slots)->visible(fn (Get $get) => (bool) $get('web_enabled')),
                Toggle::make('show_final_standings')->label('Mostrar posiciones finales en la web')->visible(fn (Get $get) => (bool) $get('web_enabled')),
                Placeholder::make('web_url')->label('Enlace para la web')->content(fn () => $link('team-competition.public'))->visible(fn (Get $get) => (bool) $get('web_enabled')),
                Toggle::make('enabled')->label('Habilitar presentación para transmisión en vivo')->live(),
                Toggle::make('all_phases')->label('Rotar todas las fases publicadas')->live()->visible(fn (Get $get) => (bool) $get('enabled')),
                CheckboxList::make('phase_ids')->label('Fases incluidas en la transmisión')->options($phaseOptions)->visible(fn (Get $get) => $get('enabled') && ! $get('all_phases')),
                Select::make('final_sections')->label('Mostrar en etapa final (OBS)')->options(['both' => 'Enfrentamientos y grilla final', 'pairings' => 'Sólo enfrentamientos', 'grid' => 'Sólo grilla final'])->required()->visible(fn (Get $get) => (bool) $get('enabled')),
                Toggle::make('all_zone_slots')->label('Rotar todos los horarios de zonas publicados')->live()->visible(fn (Get $get) => (bool) $get('enabled')),
                CheckboxList::make('zone_slot_keys')->label('Horarios incluidos en la transmisión')->options($slots)->visible(fn (Get $get) => $get('enabled') && ! $get('all_zone_slots')),
                TextInput::make('rotation_seconds')->label('Duración de cada pantalla')->suffix('segundos')->numeric()->integer()->minValue(4)->maxValue(60)->required()->visible(fn (Get $get) => (bool) $get('enabled')),
                Placeholder::make('broadcast_url')->label('URL para la fuente de navegador de OBS')->content(fn () => $link('team-competition.broadcast'))->visible(fn (Get $get) => (bool) $get('enabled')),
            ])->action(fn (array $data, Action $action) => $this->perform(fn () => app(TeamCompetitionPublication::class)->save($this->modality(), $data), $action));
    }

    /**
     * Reutiliza el control de reintento y envía nuevamente una asignación pendiente al marcador.
     */
    public function retryTeamCallAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::retry('retryTeamCall')
            ->action(function (array $arguments, Action $action): void {
                $this->perform(function () use ($arguments): void {
                    if (($this->match($arguments['match'])['markers'][$arguments['rubber']]['status'] ?? '') !== 'pending') {
                        throw ValidationException::withMessages(['marker' => 'No hay un llamado pendiente de reintento.']);
                    }
                    app(TeamMarkerService::class)->send($this->modality(), $arguments['match'], $arguments['rubber']);
                }, $action);
            });
    }

    /**
     * Reutiliza la cancelación del llamado y libera la asignación local después de confirmar el servidor remoto.
     */
    public function cancelTeamMarkerAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::cancel('cancelTeamMarker')
            ->fillForm(fn (array $arguments): array => ['revision' => TeamCompetitionService::revision($this->match($arguments['match']))])
            ->schema([Hidden::make('revision')->required()])
            ->requiresConfirmation()->action(function (array $data, array $arguments, Action $action): void {
                $this->perform(function () use ($data, $arguments): void {
                    $this->executeMatchOperation(new \App\Services\Competition\TeamMatchOperator($this->modality(), $arguments['match'], $arguments['rubber'], $data['revision']), 'cancel');
                }, $action);
            });
    }

    /** Reutiliza el reinicio común sobre una partida identificada por enfrentamiento, tipo y revisión. */
    public function resetTeamRubberAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::reset('resetTeamRubber')
            ->fillForm(fn (array $arguments): array => ['revision' => TeamCompetitionService::revision($this->match($arguments['match']))])
            ->schema([Hidden::make('revision')->required()])
            ->action(function (array $data, array $arguments, Action $action): void {
                $this->perform(function () use ($data, $arguments): void {
                    $this->executeMatchOperation(new \App\Services\Competition\TeamMatchOperator($this->modality(), $arguments['match'], $arguments['rubber'], $data['revision']), 'reset');
                }, $action);
            });
    }

    /**
     * Reutiliza el control de llamado, solicita una mesa disponible y delega el inicio de la partida.
     */
    public function callTeamRubberAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::call('callTeamRubber')
            ->modalHeading('Llamar partida')->modalSubmitActionLabel('Llamar e iniciar')
            ->fillForm(function (array $arguments): array {
                $match = $this->match($arguments['match']);
                $schedule = TeamCompetitionService::rubberSchedule($match, $arguments['rubber']) ?? [];

                return ['table' => $schedule['table'] ?? null, 'revision' => TeamCompetitionService::revision($match)];
            })->schema(function (array $arguments): array {
                if (blank($arguments['match'] ?? null) || blank($arguments['rubber'] ?? null)) {
                    return [];
                }
                $link = \App\Models\MarkerTournamentLink::where('tournament_id', $this->record->id)->first();
                $table = Select::make('table')->options(function () use ($link, $arguments): array {
                    try {
                        return app(TeamCompetitionService::class)->availableTableOptions($this->modality(), $arguments['match'], $arguments['rubber'], $link ? app(TournamentMarkerService::class)->tableNumbers($link) : null);
                    } catch (\RuntimeException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return [];
                    }
                })->native(false)->searchable();

                return [Hidden::make('revision')->required(), $table->label('Mesa disponible')->required()];
            })->action(function (array $data, array $arguments, Action $action): void {
                $this->perform(function () use ($data, $arguments): void {
                    $match = $this->match($arguments['match']);
                    $startsAt = TeamCompetitionService::callStartsAt($match, $arguments['rubber']);
                    app(TeamMarkerService::class)->call($this->modality(), $arguments['match'], $arguments['rubber'], (int) $data['table'], $startsAt, $data['revision']);
                }, $action);
            });
    }

    /**
     * Configura la cantidad de mesas utilizables para reservar partidas de esta competencia.
     */
    public function teamTablesAction(): Action
    {
        return Action::make('teamTables')->label('Mesas de juego')->fillForm(fn () => ['count' => app(TeamCompetitionService::class)->configuredTableCount($this->modality())])
            ->schema([TextInput::make('count')->label('Cantidad de mesas')->numeric()->integer()->minValue(1)->maxValue(1000)->required()])
            ->action(fn (array $data, Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->saveConfiguration($this->modality(), [
                'zones' => ['tables' => (int) $data['count']],
                'knockout' => ['tables' => (int) $data['count']],
            ]), $action));
    }

    /**
     * Reutiliza el control de resultados y guarda únicamente la partida seleccionada con revisión de concurrencia.
     */
    public function recordTeamRubberAction(): Action
    {
        return \App\Filament\Support\CompetitionMatchActions::result('recordTeamRubber')
            ->modalHeading('Resultado de la partida')->modalSubmitActionLabel('Guardar resultado')
            ->fillForm(function (array $arguments): array {
                $match = $this->match($arguments['match']);
                $points = $match['result']['scores'][$arguments['rubber']] ?? [null, null];

                return ['one' => $points[0], 'two' => $points[1], 'revision' => TeamCompetitionService::revision($match)];
            })->schema(function (array $arguments): array {
                if (blank($arguments['match'] ?? null) || blank($arguments['rubber'] ?? null)) {
                    return [];
                }
                $match = $this->match($arguments['match']);
                $labels = $this->labels();

                return [Hidden::make('revision')->required(), TextInput::make('one')->label($labels[$match['teams'][0]] ?? 'Equipo 1')->numeric()->integer()->minValue(0)->required(),
                    TextInput::make('two')->label($labels[$match['teams'][1]] ?? 'Equipo 2')->numeric()->integer()->minValue(0)->required()];
            })->action(fn (array $data, array $arguments, Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->recordRubber($this->modality(), $arguments['match'], $arguments['rubber'], [$data['one'], $data['two']], $data['revision']), $action));
    }

    /**
     * Consulta el marcador y presenta errores de conexión sin alterar resultados manualmente.
     */
    public function refreshTeamMarkers(): void
    {
        $this->authorizeCompetition();
        try {
            app(TeamMarkerService::class)->refresh($this->modality());
            $this->markerError = null;
        } catch (\RuntimeException|ValidationException $exception) {
            $this->markerError = $exception instanceof ValidationException ? collect($exception->errors())->flatten()->first() : $exception->getMessage();
        }
    }

    /**
     * Actualiza Organización únicamente cuando cambia el resultado persistido de la modalidad indicada.
     */
    #[On('team-competition-results-updated')]
    public function refreshTeamResults(int $modalityId): void
    {
        $this->authorizeCompetition();
        if ($modalityId !== $this->modalityId) {
            $this->skipRender();
        }
    }

    /**
     * Comprueba que el usuario actual pueda gestionar la competencia del torneo seleccionado.
     */
    private function authorizeCompetition(): void
    {
        $user = auth()->user();
        abort_unless(Filament::getCurrentPanel()?->getId() === 'admin' && $user instanceof User
            && $user->canAccessTournament('ManageTournamentCompetition', $this->record), 403);
    }

    /**
     * Prepara los datos de presentación sin recalcular reglas deportivas dentro de las plantillas.
     */
    protected function getViewData(): array
    {
        $competition = TeamCompetition::where('tournament_modality_id', $this->modalityId)->first();
        $state = $this->state();
        $service = app(TeamCompetitionService::class);
        if ($service->needsKnockoutUpdate($state) || (empty($state['knockout']) && empty($state['knockout_layout']) && count($state['groups']))) {
            $competition = $service->change($this->modality(), function (&$state): void {});
            $state = $competition->state;
        }
        $playerIds = collect([...$state['matches'], ...$state['knockout']])->flatMap(fn ($match) => collect($match['lineups'] ?? [])->flatten())->unique();

        $activeZone = collect($state['groups'])->contains('id', $this->teamZone) ? $this->teamZone : ($state['groups'][0]['id'] ?? null);

        return ['state' => $state, 'labels' => $this->labels(), 'service' => $service, 'ranked' => $service->rankedTeams($state), 'liveScores' => TeamMarkerService::liveScores($state),
            'activePhase' => in_array($this->teamPhase, ['zones', 'knockout'], true) ? $this->teamPhase : 'zones', 'activeZone' => $activeZone,
            'playerNames' => Player::whereKey($playerIds)->get()->mapWithKeys(fn ($player) => [$player->id => $player->full_name])->all(),
            'competition' => $competition, 'modalityName' => $this->modality()->modality->name,
            'slots' => $this->modality()->slots()->pluck('name', 'id')->all()];
    }
}
