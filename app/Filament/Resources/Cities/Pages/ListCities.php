<?php

namespace App\Filament\Resources\Cities\Pages;

use App\Filament\Resources\Cities\CityResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListCities integrado al ciclo de vida y autorización de Filament. */
class ListCities extends ListRecords
{
    protected static string $resource = CityResource::class;
    protected static ?string $title = 'Ciudades';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListCities.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nueva Localidad'),
        ];
    }
}
