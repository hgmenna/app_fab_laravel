<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListUsers integrado al ciclo de vida y autorización de Filament. */
class ListUsers extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = UserResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Usuarios'; 

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListUsers.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nuevo'),
        ];
    }
}
