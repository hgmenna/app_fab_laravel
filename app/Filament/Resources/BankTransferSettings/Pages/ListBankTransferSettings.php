<?php

namespace App\Filament\Resources\BankTransferSettings\Pages;

use App\Filament\Resources\BankTransferSettings\BankTransferSettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListBankTransferSettings integrado al ciclo de vida y autorización de Filament. */
class ListBankTransferSettings extends ListRecords
{
    protected static string $resource = BankTransferSettingResource::class;
    protected static ?string $title = 'Cuenta para transferencias';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListBankTransferSettings.
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Configurar cuenta')];
    }
}
