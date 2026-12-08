<?php

namespace App\Filament\Resources\States\Pages;

use App\Filament\Resources\States\StateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListStates integrado al ciclo de vida y autorización de Filament. */
class ListStates extends ListRecords
{
    protected static string $resource = StateResource::class;
    protected static ?string $title = 'Provincias';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListStates.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
