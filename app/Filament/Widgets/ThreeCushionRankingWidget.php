<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ThreeCushionRankings\Tables\ThreeCushionRankingsTable;
use App\Services\ThreeCushionRankingService;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Componente administrativo ThreeCushionRankingWidget integrado al ciclo de vida y autorización de Filament. */
class ThreeCushionRankingWidget extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?string $heading = 'Ranking Carambola 3 Bandas';

    protected static ?int $sort = 20;

    protected ?string $pollingInterval = null;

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
