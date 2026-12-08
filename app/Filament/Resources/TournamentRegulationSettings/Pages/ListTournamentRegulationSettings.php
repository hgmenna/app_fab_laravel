<?php
namespace App\Filament\Resources\TournamentRegulationSettings\Pages;
use App\Filament\Resources\TournamentRegulationSettings\TournamentRegulationSettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
/** Componente administrativo ListTournamentRegulationSettings integrado al ciclo de vida y autorización de Filament. */
class ListTournamentRegulationSettings extends ListRecords
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentRegulationSettingResource::class;
    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListTournamentRegulationSettings.
     */
    protected function getHeaderActions(): array { return [CreateAction::make()]; }
}
