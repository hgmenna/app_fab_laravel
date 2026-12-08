<?php

namespace App\Filament\Resources\ThreeCushionRankings\Pages;

use App\Filament\Resources\ThreeCushionRankings\ThreeCushionRankingResource;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListThreeCushionRankings integrado al ciclo de vida y autorización de Filament. */
class ListThreeCushionRankings extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = ThreeCushionRankingResource::class;

    /**
     * Entrega el título de la página administrativa según el registro y contexto actual.
     */
    public function getTitle(): string
    {
        return 'Ranking Carambola 3 Bandas por categoría';
    }
}
