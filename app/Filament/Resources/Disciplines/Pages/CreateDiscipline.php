<?php

namespace App\Filament\Resources\Disciplines\Pages;

use App\Filament\Resources\Disciplines\DisciplineResource;
use Filament\Resources\Pages\CreateRecord;
use App\Services\AdminNotifier;

/** Componente administrativo CreateDiscipline integrado al ciclo de vida y autorización de Filament. */
class CreateDiscipline extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = DisciplineResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateDiscipline.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateDiscipline.
     */
    protected function afterCreate(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
