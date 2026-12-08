<?php

namespace App\Filament\Resources\BankTransferOrders\Pages;

use App\Filament\Resources\BankTransferOrders\BankTransferOrderResource;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListBankTransferOrders integrado al ciclo de vida y autorización de Filament. */
class ListBankTransferOrders extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = BankTransferOrderResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Pagos por transferencia';
}
