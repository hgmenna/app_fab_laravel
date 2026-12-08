<?php

namespace App\Filament\Resources\TournamentInstances\Pages;

use App\Filament\Resources\TournamentInstances\TournamentInstanceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListTournamentInstances integrado al ciclo de vida y autorización de Filament. */
class ListTournamentInstances extends ListRecords
{
    protected static string $resource = TournamentInstanceResource::class;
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
