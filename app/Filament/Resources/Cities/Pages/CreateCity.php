<?php

namespace App\Filament\Resources\Cities\Pages;

use App\Filament\Resources\Cities\CityResource;
use Filament\Resources\Pages\CreateRecord;
use App\Services\AdminNotifier;

/** Componente administrativo CreateCity integrado al ciclo de vida y autorización de Filament. */
class CreateCity extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = CityResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateCity.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateCity.
     */
    protected function afterCreate(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }


}
