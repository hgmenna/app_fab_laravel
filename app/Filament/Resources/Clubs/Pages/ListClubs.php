<?php

namespace App\Filament\Resources\Clubs\Pages;

use App\Filament\Resources\Clubs\ClubResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListClubs integrado al ciclo de vida y autorización de Filament. */
class ListClubs extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = ClubResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Listado de Clubes';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListClubs.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nuevo Club'),
        ];
    }
}
