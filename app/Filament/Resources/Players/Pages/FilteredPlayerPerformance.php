<?php

namespace App\Filament\Resources\Players\Pages;

use App\Filament\Resources\Players\PlayerResource;
use App\Models\Discipline;
use App\Models\Category;
use App\Models\Federation;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentRegistration;
use App\Models\TournamentType;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/** Componente administrativo FilteredPlayerPerformance integrado al ciclo de vida y autorización de Filament. */
class FilteredPlayerPerformance extends Page
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = PlayerResource::class;

    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Desempeño de jugadores';

    /** Plantilla Blade que presenta el estado del componente o página. */
    protected string $view = 'filament.resources.players.pages.filtered-player-performance';

    /** Identificadores de jugadores seleccionados para el filtro o la operación actual. */
    #[Locked]
    public array $playerIds = [];

    /** Texto de búsqueda del jugador dentro del directorio o filtro de rendimiento. */
    public string $searchPlayer = '';

    /** Disciplina seleccionada para delimitar los datos y sus opciones dependientes. */
    public string $disciplineId = '';

    /** Federación seleccionada para delimitar la consulta. */
    public string $federationId = '';

    /** Categoría seleccionada para filtrar el rendimiento deportivo. */
    public string $categoryId = '';

    /** Tipos de torneo seleccionados para delimitar el rendimiento consultado. */
    public array $typeIds = [];

    /** Fecha inicial del intervalo de consulta. */
    public string $fromDate = '';

    /** Fecha final del intervalo de consulta. */
    public string $untilDate = '';

    /** Límite inferior de puntos admitido por el filtro. */
    public string $minPoints = '';

    /** Límite superior de puntos admitido por el filtro. */
    public string $maxPoints = '';

    /** Indica si la consulta debe limitarse a jugadores con participación registrada. */
    public bool $onlyParticipants = true;

    /** Identificador de la solicitud de exportación para coordinar su estado y descarga. */
    #[Locked]
    public ?string $pdfExportToken = null;

    /**
     * Resuelve el registro solicitado y prepara el estado inicial del componente antes de mostrarlo.
     */
    public function mount(string $report): void
    {
        $selection = session("player-performance-reports.{$report}");
        $panelId = Filament::getCurrentPanel()?->getId();

        abort_unless(
            is_array($selection)
                && ($selection['panel_id'] ?? null) === $panelId
                && ($panelId === 'guest' || ($selection['user_id'] ?? null) === Auth::id())
                && is_array($selection['player_ids'] ?? null),
            404
        );

        $this->playerIds = array_map('intval', $selection['player_ids']);
    }

    /**
     * Obtiene las disciplinas permitidas para el filtro de la pantalla.
     */
    public function disciplineOptions(): array
    {
        return Discipline::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Obtiene los tipos de torneo compatibles con los filtros de rendimiento actuales.
     */
    public function typeOptions(): array
    {
        return TournamentType::query()
            ->where('assigns_points', true)
            ->when($this->disciplineId !== '', fn (Builder $query) => $query->where('discipline_id', $this->disciplineId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Obtiene las federaciones disponibles para los filtros y permisos actuales.
     */
    public function federationOptions(): array
    {
        return Federation::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Obtiene las categorías compatibles con la disciplina y los filtros seleccionados.
     */
    public function categoryOptions(): array
    {
        return Category::query()
            ->when($this->disciplineId !== '', fn (Builder $query) => $query->where('discipline_id', $this->disciplineId))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Actualiza los filtros dependientes cuando cambia la disciplina seleccionada.
     */
    public function updatedDisciplineId(): void
    {
        $this->typeIds = [];
        $this->categoryId = '';
    }

    /**
     * La pantalla y el PDF comparten exactamente la misma selección.
     */
    public function reportData(): array
    {
        $players = Player::query()
            ->whereIn('id', $this->playerIds)
            ->when($this->categoryId !== '', fn (Builder $query) => $query->where('category_id', $this->categoryId))
            ->when($this->federationId !== '', function (Builder $query): void {
                $query->where(fn (Builder $affiliations) => $affiliations
                    ->whereHas('discipline', fn (Builder $discipline) => $discipline
                        ->where('affiliation_mode', 'direct')->where('direct_federation_id', $this->federationId))
                    ->orWhere(fn (Builder $provincial) => $provincial
                        ->whereHas('discipline', fn (Builder $discipline) => $discipline->where('affiliation_mode', 'provincial'))
                        ->whereHas('club.city.state', fn (Builder $state) => $state->where('federation_id', $this->federationId))));
            })
            ->when(trim($this->searchPlayer) !== '', function (Builder $query): void {
                $search = trim($this->searchPlayer);
                $query->where(fn (Builder $names) => $names
                    ->where('last_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%"));
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'last_name', 'first_name']);

        $rows = TournamentRegistration::query()
            ->whereHas('participants', fn (Builder $query) => $query->whereIn('player_id', $players->pluck('id')))
            ->whereHas('tournament', function (Builder $tournament): void {
                $tournament
                    ->whereDate('end_date', '<=', today())
                    ->whereHas('type', fn (Builder $type) => $type->where('assigns_points', true));

                if ($this->disciplineId !== '') {
                    $tournament->where('discipline_id', $this->disciplineId);
                }
                if ($this->typeIds !== []) {
                    $tournament->whereIn('tournament_type_id', $this->typeIds);
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->fromDate)) {
                    $tournament->whereDate('end_date', '>=', $this->fromDate);
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->untilDate)) {
                    $tournament->whereDate('end_date', '<=', $this->untilDate);
                }
            })
            ->with(['tournament.type', 'tournamentInstance', 'participants'])
            ->orderByDesc(Tournament::query()
                ->select('end_date')
                ->whereColumn('tournaments.id', 'tournament_registrations.tournament_id')
                ->limit(1))
            ->orderByDesc('id')
            ->get();

        $minimum = is_numeric($this->minPoints) ? (float) $this->minPoints : null;
        $maximum = is_numeric($this->maxPoints) ? (float) $this->maxPoints : null;
        if ($minimum !== null || $maximum !== null) {
            $rows = $rows->filter(function (TournamentRegistration $registration) use ($minimum, $maximum): bool {
                $points = $registration->performance_score['points'];

                return $points !== null
                    && ($minimum === null || $points >= $minimum)
                    && ($maximum === null || $points <= $maximum);
            });
        }

        $counts = DB::table('tournament_registrations')->whereIn('tournament_id', $rows->pluck('tournament_id')->unique())
            ->groupBy('tournament_id')->selectRaw('tournament_id, COUNT(*) as total')->pluck('total', 'tournament_id');
        $rowsByPlayer = [];
        foreach ($rows as $registration) {
            $registration->setAttribute('participant_count', (int) ($counts[$registration->tournament_id] ?? 0));
            foreach ($registration->participantIds() as $id) {
                $rowsByPlayer[$id][] = $registration;
            }
        }

        $summaries = $players->map(function (Player $player) use ($rowsByPlayer): array {
            $playerRows = collect($rowsByPlayer[(int) $player->id] ?? []);

            return [
                'id' => $player->id,
                'name' => $player->full_name,
                'tournaments' => $playerRows->count(),
                'results' => $playerRows->filter(fn (TournamentRegistration $row): bool => $row->result_code !== null || $row->tournament_instance_id !== null)->count(),
                'points' => $playerRows->sum(fn (TournamentRegistration $row): float => (float) $row->performance_score['points']),
                'rows' => $playerRows,
            ];
        })->when(
            $this->onlyParticipants,
            fn ($summaries) => $summaries->filter(fn (array $player): bool => $player['tournaments'] > 0)->values()
        )->sortByDesc('points')->values();

        return [
            'players' => $summaries,
            'totals' => [
                'players' => $summaries->count(),
                'tournaments' => $summaries->sum('tournaments'),
                'results' => $summaries->sum('results'),
                'points' => $summaries->sum('points'),
            ],
        ];
    }

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: FilteredPlayerPerformance.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportPdf')
                ->label('Exportar PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->disabled(fn (): bool => $this->pdfExportToken !== null)
                ->action(fn () => $this->startPdfExport()),
        ];
    }

    /**
     * Inicia la exportación del rendimiento con los filtros actuales y prepara su estado de descarga.
     */
    public function startPdfExport(): void
    {
        if ($this->pdfExportToken !== null) return;
        $token = (string) Str::uuid();
        $snapshot = collect(['playerIds', 'searchPlayer', 'disciplineId', 'federationId', 'categoryId',
            'typeIds', 'fromDate', 'untilDate', 'minPoints', 'maxPoints', 'onlyParticipants'])
            ->mapWithKeys(fn ($key) => [$key => $this->$key])->all();
        session()->put('player-performance-pdf.'.$token, [
            'user_id' => Auth::id(), 'expires_at' => now()->addHour()->timestamp, 'filters' => $snapshot,
        ]);
        $this->pdfExportToken = $token;
        $this->dispatch('player-performance-pdf-requested', url: route('players.performance-pdf', ['token' => $token]),
            token: $token, filename: 'desempeno-jugadores-'.now()->format('Y-m-d').'.pdf');
    }

    /**
     * Finaliza el estado de exportación y permite una nueva solicitud del documento.
     */
    public function finishPdfExport(string $token, bool $successful): void
    {
        if ($token !== $this->pdfExportToken) return;
        $this->pdfExportToken = null;
        if (! $successful) {
            \Filament\Notifications\Notification::make()->danger()->title('No se pudo generar el PDF')
                ->body('La descarga no se completó. Volvé a intentar la exportación.')->persistent()->send();
        }
    }

}
