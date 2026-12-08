<?php

namespace App\Filament\Resources\Federations\Pages;

use App\Filament\Resources\Federations\FederationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListFederations integrado al ciclo de vida y autorización de Filament. */
class ListFederations extends ListRecords
{
    protected static string $resource = FederationResource::class;
    protected static ?string $title = 'Federaciones';
    

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListFederations.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Agregar Federacion'),
        ];
    }
}
