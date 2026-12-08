<?php

namespace App\Filament\Resources\Clubs\Pages;

use App\Filament\Resources\Clubs\ClubResource;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditClub integrado al ciclo de vida y autorización de Filament. */
class EditClub extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = ClubResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditClub.
     */
    protected function getHeaderActions(): array
    {
        return [
            AdminNotifier::notifyAction(DeleteAction::make()->label('Eliminar'), $this, 'eliminó', ['name']),
            AdminNotifier::notifyAction(ForceDeleteAction::make(), $this, 'eliminó definitivamente', ['name']),
            AdminNotifier::notifyAction(RestoreAction::make()->label('Restaurar'), $this, 'restauró', ['name']),
        ];
    }

    /**
     * Entrega el título de la página administrativa según el registro y contexto actual.
     */
    public function getTitle(): string
    {
        return 'Actualizar: '.$this->record->name;
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditClub.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditClub.
     */
    protected function afterSave(): void
    {
        AdminNotifier::send($this, $this->record, 'actualizó', ['name']);
    }
}
