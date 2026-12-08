<?php

namespace App\Filament\Resources\TournamentTypes\Pages;

use App\Filament\Resources\TournamentTypes\TournamentTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListTournamentTypes integrado al ciclo de vida y autorización de Filament. */
class ListTournamentTypes extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentTypeResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Tipos de Torneo';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListTournamentTypes.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nuevo'),
        ];
    }
}
