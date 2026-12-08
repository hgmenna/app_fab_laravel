<?php

namespace App\Filament\Resources\TournamentTypes\Pages;

use App\Filament\Resources\TournamentTypes\TournamentTypeResource;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditTournamentType integrado al ciclo de vida y autorización de Filament. */
class EditTournamentType extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentTypeResource::class;

    /** Indica si el ciclo de guardado del recurso se ejecuta dentro de una transacción. */
    protected ?bool $hasDatabaseTransactions = true;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditTournamentType.
     */
    protected function getHeaderActions(): array
    {
        return [
            AdminNotifier::notifyAction(DeleteAction::make(), $this, 'eliminó', ['name']),
            AdminNotifier::notifyAction(ForceDeleteAction::make(), $this, 'eliminó definitivamente', ['name']),
            AdminNotifier::notifyAction(RestoreAction::make(), $this, 'restauró', ['name']),
        ];
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditTournamentType.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditTournamentType.
     */
    protected function afterSave(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'actualizó', ['name']);
    }
}
