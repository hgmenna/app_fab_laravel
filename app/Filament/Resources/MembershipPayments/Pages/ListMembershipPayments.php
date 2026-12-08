<?php

namespace App\Filament\Resources\MembershipPayments\Pages;

use App\Filament\Resources\MembershipPayments\MembershipPaymentResource;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListMembershipPayments integrado al ciclo de vida y autorización de Filament. */
class ListMembershipPayments extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = MembershipPaymentResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Movimientos de membresías';
}
