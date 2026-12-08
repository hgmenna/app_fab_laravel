<?php

namespace App\Filament\Resources\TournamentInstances\Pages;

use App\Filament\Resources\TournamentInstances\TournamentInstanceResource;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;

/** Componente administrativo CreateTournamentInstance integrado al ciclo de vida y autorización de Filament. */
class CreateTournamentInstance extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentInstanceResource::class;

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateTournamentInstance.
     */
    protected function afterCreate(): void
    {
        AdminNotifier::send($this, $this->record, 'creó', ['code', 'description']);
    }
}
