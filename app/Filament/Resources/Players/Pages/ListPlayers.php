<?php

namespace App\Filament\Resources\Players\Pages;


use App\Filament\Resources\Players\PlayerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Maatwebsite\Excel\Facades\Excel;

/** Componente administrativo ListPlayers integrado al ciclo de vida y autorización de Filament. */
class ListPlayers extends ListRecords
{
    protected static string $resource = PlayerResource::class;
    protected static ?string $title = 'Listado de Jugadores';

    /**
     * Selecciona los indicadores que se muestran en el encabezado de la página.
     */
    protected function getHeaderWidgets(): array
    {
        return [
            //PlayerChart::class, // Registra el widget aquí
           // PlayerStats::class,
        ];
    }

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListPlayers.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nuevo'),
            PlayerResource::bulkCreateAction(),
        ];
    }


}
