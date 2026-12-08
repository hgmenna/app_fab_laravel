<?php

namespace App\Filament\Widgets;

use App\Models\GeneralRanking;
use App\Models\Player;
use App\Models\RankingHistory;
use App\Models\RankingSpecialPosition;
use App\Models\Tournament;
use App\Services\RankingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;

/** Componente administrativo RankingGeneralWidget integrado al ciclo de vida y autorización de Filament. */
class RankingGeneralWidget extends TableWidget
{
    /** Indica si el panel difiere la carga del componente hasta que sea necesario mostrarlo. */
    protected static bool $isLazy = false;

    /** Encabezado visible del componente o página. */
    protected static ?string $heading = 'Ranking Circuito Argentino de 5 Quillas';

    /** Posición del componente dentro del conjunto de indicadores del panel. */
    protected static ?int $sort = 10;

    /** Altura máxima del componente gráfico dentro del panel. */
    protected static ?string $maxHeight = '600px'; // ajustable

    // protected static bool $isScrollable = false; // scroll interno
    /** Cantidad de columnas que ocupa el componente en la distribución del panel. */
    protected int|string|array $columnSpan = 'full';

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: RankingGeneralWidget.
     */
    public function table(Table $table): Table
    {

        $latestRankingTournament = Tournament::query()
            ->whereHas('discipline', fn ($q) => $q->where('code', 'five_quillas'))
            ->whereHas('type', fn ($q) => $q->where('affects_ranking', true))
            ->whereIn('stage_number', [1, 2, 3, 4])
            ->where('end_date', '<=', now())
            ->orderByDesc('end_date')
            ->first();

        $currentSeason = $latestRankingTournament?->end_date?->year ?? now()->year;
        $previousSeason = $currentSeason - 1;

        return $table
            ->query(
                GeneralRanking::query()
                    ->select('general_rankings.*')
                    ->addSelect([
                        'previous_rank' => RankingHistory::query()
                            ->select('RG')
                            ->whereColumn('player_id', 'general_rankings.player_id')
                            ->where('season', $previousSeason)
                            ->limit(1),
                    ])
            )
            ->paginated([5, 10, 25, 50])
            ->extremePaginationLinks()
            ->defaultPaginationPageOption(Filament::getCurrentPanel()?->getId() === 'guest' ? 5 : 10)
            ->striped()
            ->extraAttributes(['class' => 'text-center'])
            ->headerActions([
                Action::make('campeonatoArgentino')
                    ->label('Campeonato Argentino')
                    ->icon('heroicon-o-trophy')
                    ->color('warning')
                    ->visible(function (): bool {
                        $user = Auth::user();

                        return $user instanceof \App\Models\User
                            && $user->hasRole('super-admin');
                    })
                    ->schema([
                        TextInput::make('season')
                            ->label('Temporada')
                            ->numeric()
                            ->required()
                            ->default(function (): int {
                                $latestRankingTournament = Tournament::query()
                                    ->whereHas('discipline', fn ($q) => $q->where('code', 'five_quillas'))
                                    ->whereHas('type', fn ($q) => $q->where('affects_ranking', true))
                                    ->whereIn('stage_number', [1, 2, 3, 4])
                                    ->where('end_date', '<=', now())
                                    ->orderByDesc('end_date')
                                    ->first();

                                return $latestRankingTournament?->end_date?->year ?? now()->year;
                            })
                            ->readOnly(),

                        Select::make('champion_player_id')
                            ->label('Campeón')
                            ->options(
                                Player::query()
                                    ->orderBy('last_name')
                                    ->orderBy('first_name')
                                    ->get()
                                    ->mapWithKeys(fn ($player) => [
                                        $player->id => $player->last_name.' '.$player->first_name,
                                    ])
                                    ->all()
                            )
                            ->searchable()
                            ->required(),

                        Select::make('runner_up_player_id')
                            ->label('Subcampeón')
                            ->options(
                                Player::query()
                                    ->orderBy('last_name')
                                    ->orderBy('first_name')
                                    ->get()
                                    ->mapWithKeys(fn ($player) => [
                                        $player->id => $player->last_name.' '.$player->first_name,
                                    ])
                                    ->all()
                            )
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        if ((int) $data['champion_player_id'] === (int) $data['runner_up_player_id']) {
                            Notification::make()
                                ->title('El campeón y el subcampeón no pueden ser el mismo jugador.')
                                ->danger()
                                ->send();

                            return;
                        }

                        RankingSpecialPosition::updateOrCreate(
                            ['season' => (int) $data['season']],
                            [
                                'champion_player_id' => (int) $data['champion_player_id'],
                                'runner_up_player_id' => (int) $data['runner_up_player_id'],
                            ]
                        );

                        RankingService::syncGeneralRanking();

                        Notification::make()
                            ->title('Posiciones especiales guardadas correctamente.')
                            ->success()
                            ->send();
                    }),

                Action::make('descargarPdf')
                    ->label('Exportar PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(function () {
                        // SOLUCIÓN TÉCNICA: Aumentar memoria y tiempo de ejecución
                        ini_set('memory_limit', '512M'); // Subimos a 512MB
                        set_time_limit(300);             // Damos 5 minutos de margen

                        // Se obtienen los registros respetando filtros y búsquedas aplicadas [1]
                        $records = $this->getFilteredTableQuery()->get();

                        $pdf = Pdf::loadView('pdf.ranking', [
                            'records' => $records,
                        ])->setPaper('a4', 'landscape');

                        return response()->streamDownload(function () use ($pdf) {
                            echo $pdf->stream();
                        }, 'ranking-actual.pdf');
                    }
                    ),
            ])

            ->columns([
                ColumnGroup::make('Ranking', [
                    TextColumn::make('RG')
                        ->label('RG')
                        ->alignment('center')
                        ->limit(3)
                        ->width('7px'),

                    TextColumn::make('RC')
                        ->label('RC')
                        ->alignment('center')
                        ->limit(3)
                        ->width('7px')
                        ->extraCellAttributes(fn ($record) => $record['RC'] === 1
                            ? ['style' => 'background-color: #065f46 !important; color: #ffffff !important; font-weight: 700 !important; border-left: 1px solid #047857;']
                            : []
                        ),

                ]),

                ColumnGroup::make('Datos Personales', [
                    TextColumn::make('last_name')
                        ->label('Apellido')
                        ->width('60px')
                        ->wrap()
                        ->alignment('center')
                        ->searchable(),

                    TextColumn::make('first_name')
                        ->label('N')
                        ->alignment('center')
                        ->limit(1, '')
                        ->width('5px'),

                    TextColumn::make('club')
                        ->label('Club')
                        ->alignment('center')
                        ->width('150px')
                        ->wrap()
                        ->limit(20)
                        ->searchable(),

                    TextColumn::make('category')
                        ->label('Cat')
                        ->alignment('center')
                        ->limit(3)
                        ->width('7px')
                        ->searchable(),

                    TextColumn::make('fed')
                        ->label('Fed')
                        ->alignment('center')
                        ->width('30px')
                        ->searchable(),

                    TextColumn::make('previous_rank')
                        ->label('R. Ant')
                        ->alignment('center')
                        ->placeholder('-')
                        ->width('25px'),

                    TextColumn::make('total_penalties')
                        ->label('Pen')
                        ->alignment('center')
                        ->color('danger') // Color rojo para indicar descuento
                        ->width('25px'),

                    TextColumn::make('total_puntos')
                        ->label('Tot')
                        ->alignment('center')
                        ->extraCellAttributes([
                            'style' => 'background-color: #065f46 !important; color: #ffffff !important; font-weight: 700 !important; border-left: 1px solid #047857;', ])// El "!" asegura que el color de fondo sobresalga
                        ->limit(3, '')
                        ->width('25px')
                        ->numeric(),
                ]),

                ColumnGroup::make('Etapa 1', [
                    TextColumn::make('pos_1')->label('Pos')->limit(7)->alignment('center')->width('20px'),
                    TextColumn::make('ptos_1')->label('Pts')->numeric(decimalPlaces: 0)->alignment('center')->width('10px'),
                ]),

                ColumnGroup::make('Etapa 2', [
                    TextColumn::make('pos_2')->label('Pos')->limit(7)->alignment('center')->width('20px'),
                    TextColumn::make('ptos_2')->label('Pts')->numeric(decimalPlaces: 0)->limit(2)->alignment('center')->width('10px'),
                ]),

                ColumnGroup::make('Etapa 3', [
                    TextColumn::make('pos_3')->label('Pos')->limit(7)->alignment('center')->width('20px'),
                    TextColumn::make('ptos_3')->label('Pts')->numeric(decimalPlaces: 0)->limit(2)->alignment('center')->width('10px'),
                ]),

                ColumnGroup::make('Etapa 4', [
                    TextColumn::make('pos_4')->label('Pos')->limit(7)->alignment('center')->width('20px'),
                    TextColumn::make('ptos_4')->label('Pts')->numeric(decimalPlaces: 0)->limit(2)->alignment('center')->width('10px'),
                ]),

            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Categoría')
                    ->options([
                        'M' => 'Master',
                        'N' => 'Nacional',
                        'P' => 'Primera',
                        'S' => 'Segunda',
                        'T' => 'Tercera',
                        'PR' => 'Promocional',
                    ]),

                SelectFilter::make('fed')
                    ->label('Federación')
                    ->options(
                        GeneralRanking::query()
                            ->whereNotNull('fed')
                            ->where('fed', '<>', '')
                            ->distinct()
                            ->orderBy('fed')
                            ->pluck('fed', 'fed')
                            ->all()
                    )
                    ->searchable(),

                SelectFilter::make('club')
                    ->label('Club')
                    ->options(
                        GeneralRanking::query()
                            ->whereNotNull('club')
                            ->where('club', '<>', '')
                            ->distinct()
                            ->orderBy('club')
                            ->pluck('club', 'club')
                            ->all()
                    )
                    ->searchable(),

                Filter::make('total_puntos')
                    ->label('Total de puntos')
                    ->schema([
                        TextInput::make('min')
                            ->label('Mínimo')
                            ->numeric(),

                        TextInput::make('max')
                            ->label('Máximo')
                            ->numeric(),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when(
                                filled($data['min'] ?? null),
                                fn ($query) => $query->where('total_puntos', '>=', $data['min'])
                            )
                            ->when(
                                filled($data['max'] ?? null),
                                fn ($query) => $query->where('total_puntos', '<=', $data['max'])
                            );
                    }),

            ]);
        /**
         * MODIFICACIÓN: Extraemos el estado de los filtros y la búsqueda
         * directamente de las propiedades del componente Livewire.
         **/
    }
}
