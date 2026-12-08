<?php

namespace App\Filament\Resources\Cities\Pages;

use App\Filament\Resources\Cities\CityResource;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditCity integrado al ciclo de vida y autorización de Filament. */
class EditCity extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = CityResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditCity.
     */
    protected function getHeaderActions(): array
    {
        return [
            AdminNotifier::notifyAction(DeleteAction::make(), $this, 'eliminó', ['name']),
        ];
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditCity.
     */
    protected function afterSave(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'actualizó', ['name']);
    }
}
