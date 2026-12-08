<?php

namespace App\Filament\Resources\TournamentTypes\Pages;

use App\Filament\Resources\TournamentTypes\TournamentTypeResource;
use Filament\Resources\Pages\CreateRecord;
use App\Services\AdminNotifier;

/** Componente administrativo CreateTournamentType integrado al ciclo de vida y autorización de Filament. */
class CreateTournamentType extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentTypeResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateTournamentType.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateTournamentType.
     */
    protected function afterCreate(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
