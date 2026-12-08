<?php

namespace App\Filament\Resources\Disciplines\Pages;

use App\Filament\Resources\Disciplines\DisciplineResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListDisciplines integrado al ciclo de vida y autorización de Filament. */
class ListDisciplines extends ListRecords
{
    protected static string $resource = DisciplineResource::class;
    protected static ?string $title = 'Disciplinas';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListDisciplines.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nueva Disciplina'),
        ];
    }
}
