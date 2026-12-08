<?php

namespace App\Filament\Resources\TournamentRegulationSettings\Pages;

use App\Filament\Resources\TournamentRegulationSettings\TournamentRegulationSettingResource;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;

/** Componente administrativo CreateTournamentRegulationSetting integrado al ciclo de vida y autorización de Filament. */
class CreateTournamentRegulationSetting extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentRegulationSettingResource::class;

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateTournamentRegulationSetting.
     */
    protected function afterCreate(): void
    {
        AdminNotifier::send($this, $this->record, 'creó', ['discipline.name'], 'Configuración reglamentaria');
    }
}
