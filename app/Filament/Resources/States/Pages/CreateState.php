<?php

namespace App\Filament\Resources\States\Pages;

use App\Filament\Resources\States\StateResource;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;

/** Componente administrativo CreateState integrado al ciclo de vida y autorización de Filament. */
class CreateState extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = StateResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateState.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateState.
     */
    protected function afterCreate(): void
    {
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
