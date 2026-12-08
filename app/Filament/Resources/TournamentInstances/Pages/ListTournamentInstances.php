<?php

namespace App\Filament\Resources\TournamentInstances\Pages;

use App\Filament\Resources\TournamentInstances\TournamentInstanceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListTournamentInstances integrado al ciclo de vida y autorización de Filament. */
class ListTournamentInstances extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentInstanceResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Puntuaciones de Torneos';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListTournamentInstances.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nueva Puntuacion'),
        ];
    }
}
