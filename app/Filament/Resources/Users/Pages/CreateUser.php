<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use App\Services\AdminNotifier;

/** Componente administrativo CreateUser integrado al ciclo de vida y autorización de Filament. */
class CreateUser extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = UserResource::class;

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateUser.
     */
    protected function afterCreate(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
