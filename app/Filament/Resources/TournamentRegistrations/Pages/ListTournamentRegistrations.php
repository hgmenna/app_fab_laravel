<?php

namespace App\Filament\Resources\TournamentRegistrations\Pages;

use App\Filament\Resources\TournamentRegistrations\TournamentRegistrationResource;
use Filament\Resources\Pages\ListRecords;

/** Componente administrativo ListTournamentRegistrations integrado al ciclo de vida y autorización de Filament. */
class ListTournamentRegistrations extends ListRecords
{
    protected static string $resource = TournamentRegistrationResource::class;
    protected static ?string $navigationLabel = 'Inscripciones';
    protected static ?string $title = 'Inscripciones'; 
}

