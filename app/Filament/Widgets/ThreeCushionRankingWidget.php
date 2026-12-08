<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ThreeCushionRankings\Tables\ThreeCushionRankingsTable;
use App\Services\ThreeCushionRankingService;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Componente administrativo ThreeCushionRankingWidget integrado al ciclo de vida y autorización de Filament. */
class ThreeCushionRankingWidget extends TableWidget
{
    /** Indica si el panel difiere la carga del componente hasta que sea necesario mostrarlo. */
    protected static bool $isLazy = false;

    /** Encabezado visible del componente o página. */
    protected static ?string $heading = 'Ranking Carambola 3 Bandas';

    /** Posición del componente dentro del conjunto de indicadores del panel. */
    protected static ?int $sort = 20;

    /** Intervalo de consulta periódica utilizado para actualizar el componente. */
    protected ?string $pollingInterval = null;

    /** Cantidad de columnas que ocupa el componente en la distribución del panel. */
    protected int|string|array $columnSpan = 'full';

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: ThreeCushionRankingWidget.
     */
    public function table(Table $table): Table
    {
        $service = app(ThreeCushionRankingService::class);
        $discipline = $service->discipline();

        if ($discipline) {
            $service->syncSeason((int) now()->year, (int) $discipline->id);
        }

        return ThreeCushionRankingsTable::configure($table);
    }
}
