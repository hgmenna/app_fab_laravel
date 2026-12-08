<?php

namespace App\Filament\Resources\Countries\Pages;

use App\Filament\Resources\Countries\CountryResource;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;

/** Componente administrativo CreateCountry integrado al ciclo de vida y autorización de Filament. */
class CreateCountry extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = CountryResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateCountry.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateCountry.
     */
    protected function afterCreate(): void
    {
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
