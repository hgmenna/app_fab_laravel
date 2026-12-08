<?php

namespace App\Filament\Resources\DisciplineModalities\Pages;

use App\Filament\Resources\DisciplineModalities\DisciplineModalityResource;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;

/** Componente administrativo CreateDisciplineModality integrado al ciclo de vida y autorización de Filament. */
class CreateDisciplineModality extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = DisciplineModalityResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateDisciplineModality.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateDisciplineModality.
     */
    protected function afterCreate(): void
    {
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
