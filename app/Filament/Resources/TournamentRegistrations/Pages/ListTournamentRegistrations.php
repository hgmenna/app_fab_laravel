<?php

namespace App\Filament\Resources\TournamentRegistrations\Pages;

use App\Filament\Resources\TournamentRegistrations\TournamentRegistrationResource;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListTournamentRegistrations integrado al ciclo de vida y autorización de Filament. */
class ListTournamentRegistrations extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentRegistrationResource::class;
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Inscripciones';
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Inscripciones'; 
}

