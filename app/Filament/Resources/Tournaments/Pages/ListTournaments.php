<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Filament\Resources\Tournaments\TournamentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListTournaments integrado al ciclo de vida y autorización de Filament. */
class ListTournaments extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentResource::class;

    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Torneos';

    /**
     * Resuelve el registro solicitado y prepara el estado inicial del componente antes de mostrarlo.
     */
    public function mount(): void
    {
        parent::mount();

        $this->tableSort = 'start_date:asc';
    }

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListTournaments.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nuevo Torneo'),
        ];
    }
}
