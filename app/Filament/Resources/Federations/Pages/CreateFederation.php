<?php

namespace App\Filament\Resources\Federations\Pages;

use App\Filament\Resources\Federations\FederationResource;
use Filament\Resources\Pages\CreateRecord;
use App\Services\AdminNotifier;

/** Componente administrativo CreateFederation integrado al ciclo de vida y autorización de Filament. */
class CreateFederation extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = FederationResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateFederation.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateFederation.
     */
    protected function afterCreate(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
