<?php

namespace App\Filament\Resources\DisciplineModalities\Pages;

use App\Filament\Resources\DisciplineModalities\DisciplineModalityResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListDisciplineModalities integrado al ciclo de vida y autorización de Filament. */
class ListDisciplineModalities extends ListRecords
{
    protected static string $resource = DisciplineModalityResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListDisciplineModalities.
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nueva modalidad')];
    }
}
