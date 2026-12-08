<?php

namespace App\Filament\Resources\TournamentInstances\Pages;

use App\Filament\Resources\TournamentInstances\TournamentInstanceResource;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditTournamentInstance integrado al ciclo de vida y autorización de Filament. */
class EditTournamentInstance extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentInstanceResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditTournamentInstance.
     */
    protected function getHeaderActions(): array
    {
        return [
            AdminNotifier::notifyAction(DeleteAction::make(), $this, 'eliminó', ['code', 'description']),
        ];
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditTournamentInstance.
     */
    protected function afterSave(): void
    {
        AdminNotifier::send($this, $this->record, 'actualizó', ['code', 'description']);
    }
}
