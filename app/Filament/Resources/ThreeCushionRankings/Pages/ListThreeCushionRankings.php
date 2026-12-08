<?php

namespace App\Filament\Resources\ThreeCushionRankings\Pages;

use App\Filament\Resources\ThreeCushionRankings\ThreeCushionRankingResource;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListThreeCushionRankings integrado al ciclo de vida y autorización de Filament. */
class ListThreeCushionRankings extends ListRecords
{
    protected static string $resource = ThreeCushionRankingResource::class;

    /**
     * Entrega el título usado por el panel para identificar la página de competencia.
     */
    public function getTitle(): string
    {
        return 'Ranking Carambola 3 Bandas por categoría';
    }
}
