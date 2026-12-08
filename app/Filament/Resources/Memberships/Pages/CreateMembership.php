<?php

namespace App\Filament\Resources\Memberships\Pages;

use App\Filament\Resources\Memberships\MembershipResource;
use Filament\Resources\Pages\CreateRecord;

/** Componente administrativo CreateMembership integrado al ciclo de vida y autorización de Filament. */
class CreateMembership extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = MembershipResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateMembership.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
