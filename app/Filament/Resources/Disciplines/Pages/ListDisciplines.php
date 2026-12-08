<?php

namespace App\Filament\Resources\Disciplines\Pages;

use App\Filament\Resources\Disciplines\DisciplineResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListDisciplines integrado al ciclo de vida y autorización de Filament. */
class ListDisciplines extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = DisciplineResource::class;
    /** Título de presentación del componente o página. */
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
