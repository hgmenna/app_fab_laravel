<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Filament\Resources\Tournaments\TournamentResource;
use App\Models\Player;
use App\Models\TeamCompetition;
use App\Models\TournamentModality;
use App\Models\User;
use App\Services\MarkerApi;
use App\Services\TeamCompetitionService;
use App\Services\TeamFivePinsRules;
use App\Services\TeamMarkerService;
use App\Services\TournamentMarkerService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ManageTeamCompetition extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TournamentResource::class;

    protected string $view = 'filament.resources.tournaments.pages.manage-team-competition';

    protected static ?string $navigationLabel = 'Competencia por equipos';

    #[Locked]
    public ?int $modalityId = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $user = auth()->user();
        abort_unless(Filament::getCurrentPanel()?->getId() === 'admin'
            && $this->record->discipline?->code === 'five_quillas' && $user instanceof User
            && $user->canAccessTournament('ManageTournamentCompetition', $this->record), 403);
        $this->modalityId = $this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->value('id');
        abort_unless($this->modalityId, 404);
    }

    public function getTitle(): string
    {
        return 'Equipos · '.$this->record->name;
    }

    private function modality(): TournamentModality
    {
        return $this->record->tournamentModalities()->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->with('modality')->findOrFail($this->modalityId);
    }

    private function state(): array
    {
        return TeamCompetition::where('tournament_modality_id', $this->modalityId)->first()?->state
            ?? ['groups' => [], 'matches' => [], 'knockout' => [], 'seed_order' => []];
    }

    private function labels(): array
    {
        return app(TeamCompetitionService::class)->teams($this->modality())->mapWithKeys(fn ($team): array => [$team->id => $team->competition_name])->all();
    }

    private function perform(callable $callback, Action $action): void
    {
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

    protected function getHeaderActions(): array
    {
        return [
            $this->connectTeamMarkersAction(),
            Action::make('refreshTeamMarkers')->label('Importar resultados del marcador')
                ->action(fn (Action $action) => $this->perform(fn () => app(TeamMarkerService::class)->refresh($this->modality()), $action)),
            Action::make('teamModality')->label('Elegir modalidad')->schema([
                Select::make('id')->label('Modalidad de equipos')->required()->options(fn () => $this->record->tournamentModalities()
                    ->whereHas('modality', fn ($query) => $query->where('players_per_registration', 4))->with('modality')->get()->mapWithKeys(fn ($item) => [$item->id => $item->modality->name])),
            ])->action(function (array $data): void {
                $this->modalityId = (int) $data['id'];
                $this->modality();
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
                        Select::make('teams')->label('Equipos')->multiple()->searchable()->options(fn () => $this->labels())->maxItems(4),
                    ]),
                ])->modalWidth('5xl')->modalDescription('Se pueden guardar vacías. Al confirmar se generan todos contra todos. Reemplazar el armado borra las formaciones y horarios anteriores; sólo es posible sin resultados ni envíos al marcador pendientes.')
                ->action(fn (array $data, Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->saveGroups($this->modality(), $data['groups']), $action)),
            Action::make('confirmTeamGroups')->label('Asignar horario y confirmar zonas')->schema([
                CheckboxList::make('groups')->label('Zonas preliminares')->required()->options(fn () => collect($this->state()['groups'])->where('confirmed', false)->mapWithKeys(fn ($g) => [$g['id'] => $g['name']])->all()),
                Select::make('slot')->label('Horario')->required()->options(fn () => $this->modality()->slots()->where('is_active', true)->whereNotNull('starts_at')->pluck('name', 'id'))
                    ->createOptionForm([TextInput::make('name')->label('Nombre')->required()->maxLength(255), DateTimePicker::make('starts_at')->label('Fecha y hora')->required(), TextInput::make('max_players')->label('Cupo de equipos')->integer()->numeric()->minValue(1)->required()])
                    ->createOptionUsing(fn (array $data) => $this->modality()->slots()->create($data + ['tournament_id' => $this->record->id, 'is_active' => true])->id),
            ])->action(fn (array $data, Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->confirmGroups($this->modality(), $data['groups'], (int) $data['slot']), $action)),
            $this->penaltiesAction(), $this->seedingAction(),
            Action::make('teamKnockout')->label('Preparar eliminación')->requiresConfirmation()
                ->action(fn (Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->createKnockout($this->modality()), $action)),
            Action::make('resetTeamKnockout')->label('Retirar eliminación sin disputar')->color('danger')->requiresConfirmation()
                ->action(fn (Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->resetKnockout($this->modality()), $action)),
            Action::make('publishTeamCompetition')->label('Publicar / ocultar competencia')->requiresConfirmation()
                ->action(fn (Action $action) => $this->perform(fn () => app(TeamCompetitionService::class)->change($this->modality(), function (&$state, $competition) {
                    $competition->is_public = ! $competition->is_public;
                }), $action)),
        ];
    }

    private function match(string $id): array
    {
        return collect([...$this->state()['matches'], ...$this->state()['knockout']])->firstWhere('id', $id) ?? abort(404);
    }

    public function teamResultAction(): Action
    {
        return Action::make('teamResult')->label('Formación y resultados')->modalWidth('6xl')
            ->fillForm(function (array $arguments): array {
                $match = $this->match($arguments['match']);
                $data = [];
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    foreach ([0, 1] as $side) {
                        $data[$key.'_'.$side] = $match['result']['scores'][$key][$side] ?? null;
                    }
                }
                $teams = app(TeamCompetitionService::class)->teams($this->modality());
                foreach ([0, 1] as $side) {
                    foreach (range(0, 7) as $position) {
                        $data['line_'.$side.'_'.$position] = $match['lineups'][$side][$position] ?? null;
                    }
                }

                return $data;
            })->schema(function (array $arguments): array {
                $match = $this->match($arguments['match']);
                $fields = [];
                $labels = $this->labels();
                $teams = app(TeamCompetitionService::class)->teams($this->modality());
                foreach ([0, 1] as $side) {
                    $team = $teams->get($match['teams'][$side]);
                    $options = Player::whereKey([...($team?->participantIds() ?? []), ...($team?->reserve_player_ids ?? [])])->get()->mapWithKeys(fn ($player) => [$player->id => $player->full_name]);
                    foreach (['Individual A', 'Individual B', 'Parejas · jugador 1', 'Parejas · jugador 2', 'Relevo 1', 'Relevo 2', 'Relevo 3', 'Relevo 4'] as $position => $role) {
                        $fields[] = Select::make('line_'.$side.'_'.$position)->label(($labels[$team?->id] ?? 'Equipo').' · '.$role)->options($options)->required()->searchable();
                    }
                }
                $ko = isset($match['round']);
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    foreach ([0, 1] as $side) {
                        $target = $key === 'relay' ? ($ko ? 200 : 160) : ($ko ? 120 : 100);
                        $fields[] = TextInput::make($key.'_'.$side)->label(($labels[$match['teams'][$side]] ?? 'Equipo').' · '.match ($key) {
                            'single_1' => 'Individual 1', 'single_2' => 'Individual 2', 'double' => 'Dobles', default => 'Relevo'
                        }.' · a '.$target)
                            ->numeric()->integer()->minValue(0)->helperText('Dejar ambos puntajes vacíos si todavía no se disputó.');
                    }
                }

                return [Grid::make(2)->schema($fields)];
            })->modalDescription('D1 y D2 disputan los individuales; D3+D4 el dobles. En relevo se indican cuatro jugadores en orden. Zonas: todos los partidos; eliminación: omitir relevo únicamente con 3–0. Relevo en la misma mesa del dobles.')
            ->action(function (array $data, array $arguments, Action $action): void {
                $scores = [];
                $lineups = [];
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    $scores[$key] = [$data[$key.'_0'] ?? null, $data[$key.'_1'] ?? null];
                }
                foreach ([0, 1] as $side) {
                    foreach (range(0, 7) as $position) {
                        $lineups[$side][] = (int) $data['line_'.$side.'_'.$position];
                    }
                }
                $this->perform(fn () => app(TeamCompetitionService::class)->saveResult($this->modality(), $arguments['match'], $scores, $lineups), $action);
            });
    }

    public function teamScheduleAction(): Action
    {
        return Action::make('teamSchedule')->label('Mesas y horarios')->modalWidth('4xl')
            ->fillForm(function (array $arguments): array {
                $match = $this->match($arguments['match']);
                $data = [];
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    $data[$key.'_table'] = $match['schedule'][$key]['table'] ?? null;
                    $data[$key.'_starts_at'] = $match['schedule'][$key]['starts_at'] ?? null;
                }

                return $data;
            })->schema(function (): array {
                $fields = [];
                foreach (['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'] as $key => $label) {
                    $fields[] = TextInput::make($key.'_table')->label($label.' · Mesa')->numeric()->integer()->minValue(1)->maxValue(9999);
                    $fields[] = DateTimePicker::make($key.'_starts_at')->label($label.' · Fecha y hora')->native(false);
                }

                return [Grid::make(2)->schema($fields)];
            })->modalDescription('Cada partida tiene mesa y horario propios. El relevo usa la mesa de parejas y comienza después. En eliminación se respeta el orden A, B, parejas y relevo. El relevo queda condicionado al resultado de los tres primeros partidos.')
            ->action(function (array $data, array $arguments, Action $action): void {
                $schedule = [];
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    $schedule[$key] = ['table' => $data[$key.'_table'] ?? null, 'starts_at' => $data[$key.'_starts_at'] ?? null];
                }
                $this->perform(fn () => app(TeamCompetitionService::class)->saveSchedule($this->modality(), $arguments['match'], $schedule), $action);
            });
    }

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
                TextInput::make('values')->label('Puntos de cada tiro separados por coma')->helperText('Ejemplo: 2,0,4,6,2. Los tiros extra resuelven empates por muerte súbita.'),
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

    public function teamMarkerAction(): Action
    {
        return Action::make('teamMarker')->label('Enviar al marcador / reintentar')
            ->schema([Select::make('rubber')->label('Partida')->required()->options(['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'])])
            ->action(fn (array $data, array $arguments, Action $action) => $this->perform(fn () => app(TeamMarkerService::class)->send($this->modality(), $arguments['match'], $data['rubber']), $action));
    }

    public function cancelTeamMarkerAction(): Action
    {
        return Action::make('cancelTeamMarker')->label('Cancelar envío al marcador')
            ->requiresConfirmation()->schema([Select::make('rubber')->label('Partida')->required()->options(['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'])])
            ->action(fn (array $data, array $arguments, Action $action) => $this->perform(fn () => app(TeamMarkerService::class)->cancel($this->modality(), $arguments['match'], $data['rubber']), $action));
    }

    public function refreshTeamMarkers(): void
    {
        try {
            app(TeamMarkerService::class)->refresh($this->modality());
        } catch (\RuntimeException|ValidationException $exception) { /* El botón de importación permite consultar el error sin repetir avisos en cada refresco. */
        }
    }

    protected function getViewData(): array
    {
        $competition = TeamCompetition::where('tournament_modality_id', $this->modalityId)->first();
        $state = $this->state();
        $service = app(TeamCompetitionService::class);
        $playerIds = collect([...$state['matches'], ...$state['knockout']])->flatMap(fn ($match) => collect($match['lineups'] ?? [])->flatten())->unique();

        return ['state' => $state, 'labels' => $this->labels(), 'service' => $service, 'ranked' => $service->rankedTeams($state),
            'playerNames' => Player::whereKey($playerIds)->get()->mapWithKeys(fn ($player) => [$player->id => $player->full_name])->all(),
            'competition' => $competition, 'modalityName' => $this->modality()->modality->name,
            'slots' => $this->modality()->slots()->pluck('name', 'id')->all()];
    }
}
