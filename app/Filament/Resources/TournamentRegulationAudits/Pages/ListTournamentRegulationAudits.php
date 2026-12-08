<?php
namespace App\Filament\Resources\TournamentRegulationAudits\Pages;
use App\Filament\Resources\TournamentRegulationAudits\TournamentRegulationAuditResource;
use Filament\Resources\Pages\ListRecords;
/** Componente administrativo ListTournamentRegulationAudits integrado al ciclo de vida y autorización de Filament. */
class ListTournamentRegulationAudits extends ListRecords
{
    /** Recurso que aporta los registros y permisos de consulta de las auditorías reglamentarias. */
    protected static string $resource = TournamentRegulationAuditResource::class;
}
