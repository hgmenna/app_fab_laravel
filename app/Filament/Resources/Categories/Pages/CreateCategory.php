<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;

/** Componente administrativo CreateCategory integrado al ciclo de vida y autorización de Filament. */
class CreateCategory extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = CategoryResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateCategory.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateCategory.
     */
    protected function afterCreate(): void
    {
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
