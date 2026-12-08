<?php

namespace App\Filament\Resources\BankTransferSettings\Pages;

use App\Filament\Resources\BankTransferSettings\BankTransferSettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListBankTransferSettings integrado al ciclo de vida y autorización de Filament. */
class ListBankTransferSettings extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = BankTransferSettingResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Cuenta para transferencias';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListBankTransferSettings.
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Configurar cuenta')];
    }
}
