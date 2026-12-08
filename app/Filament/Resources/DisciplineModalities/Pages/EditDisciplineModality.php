<?php

namespace App\Filament\Resources\DisciplineModalities\Pages;

use App\Filament\Resources\DisciplineModalities\DisciplineModalityResource;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditDisciplineModality integrado al ciclo de vida y autorización de Filament. */
class EditDisciplineModality extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = DisciplineModalityResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditDisciplineModality.
     */
    protected function getHeaderActions(): array
    {
        return [AdminNotifier::notifyAction(DeleteAction::make(), $this, 'eliminó', ['name'])];
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditDisciplineModality.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditDisciplineModality.
     */
    protected function afterSave(): void
    {
        AdminNotifier::send($this, $this->record, 'actualizó', ['name']);
    }
}
