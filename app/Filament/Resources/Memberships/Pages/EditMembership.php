<?php

namespace App\Filament\Resources\Memberships\Pages;

use App\Filament\Resources\Memberships\MembershipResource;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditMembership integrado al ciclo de vida y autorización de Filament. */
class EditMembership extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = MembershipResource::class;

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditMembership.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
