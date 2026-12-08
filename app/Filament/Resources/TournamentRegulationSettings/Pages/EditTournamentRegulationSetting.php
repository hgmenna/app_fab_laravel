<?php

namespace App\Filament\Resources\TournamentRegulationSettings\Pages;

use App\Filament\Resources\TournamentRegulationSettings\TournamentRegulationSettingResource;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditTournamentRegulationSetting integrado al ciclo de vida y autorización de Filament. */
class EditTournamentRegulationSetting extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentRegulationSettingResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditTournamentRegulationSetting.
     */
    protected function getHeaderActions(): array
    {
        return [
            AdminNotifier::notifyAction(
                DeleteAction::make(),
                $this,
                'eliminó',
                ['discipline.name'],
                'Configuración reglamentaria',
            ),
        ];
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditTournamentRegulationSetting.
     */
    protected function afterSave(): void
    {
        AdminNotifier::send($this, $this->record, 'actualizó', ['discipline.name'], 'Configuración reglamentaria');
    }
}
