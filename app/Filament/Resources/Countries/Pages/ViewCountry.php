<?php

namespace App\Filament\Resources\Countries\Pages;

use App\Filament\Resources\Countries\CountryResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** Componente administrativo ViewCountry integrado al ciclo de vida y autorización de Filament. */
class ViewCountry extends ViewRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = CountryResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ViewCountry.
     */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
