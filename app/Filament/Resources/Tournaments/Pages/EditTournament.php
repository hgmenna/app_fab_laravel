<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Exceptions\TournamentRegulationBlockedException;
use App\Filament\Resources\Tournaments\Pages\Concerns\InteractsWithTournamentRegulationModal;
use App\Filament\Resources\Tournaments\TournamentResource;
use App\Services\AdminNotifier;
use App\Services\TournamentRegulationEvaluation;
use App\Services\TournamentRegulationWorkflow;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Componente administrativo EditTournament integrado al ciclo de vida y autorización de Filament. */
class EditTournament extends EditRecord
{
    use InteractsWithTournamentRegulationModal;

    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentResource::class;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Datos del torneo';

    /** Resultado de la última comprobación reglamentaria del formulario de torneo. */
    private ?TournamentRegulationEvaluation $regulationEvaluation = null;

    /** Indica si existe una excepción reglamentaria autorizada para la operación actual. */
    private bool $regulationOverridden = false;

    /**
     * Normaliza los datos del formulario antes de actualizar el registro. Contexto: EditTournament.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->enforceClubScope($data);
        $data['categories'] = $this->selectedCategoryIds();
        $workflow = app(TournamentRegulationWorkflow::class);

        if (! $workflow->shouldRevalidateUpdate($data, $this->record)) {
            return $data;
        }

        try {
            [$data, $this->regulationEvaluation, $this->regulationOverridden] = $workflow
                ->validate($data, Auth::user(), 'update', $this->record);
        } catch (TournamentRegulationBlockedException $exception) {
            $this->showRegulatoryConflictModal($exception);
        }

        return $data;
    }

    /**
     * Restringe el club seleccionado al alcance institucional permitido al usuario actual.
     */
    private function enforceClubScope(array &$data): void
    {
        $user = Auth::user();
        $disciplineId = $data['discipline_id'] ?? $this->record->discipline_id;

        if (! $user?->hasClubScopeForDiscipline($disciplineId, 'Update:Tournament')) {
            return;
        }

        $clubIds = $user->allowedClubIds('Update:Tournament', $disciplineId);

        if (! in_array((int) ($data['organizer_club_id'] ?? 0), $clubIds, true)) {
            throw ValidationException::withMessages([
                'data.organizer_club_id' => 'Solo podés modificar torneos del club asignado a tu usuario.',
            ]);
        }
    }

    /**
     * Normaliza los identificadores de categorías seleccionadas para comprobar la configuración del torneo.
     */
    private function selectedCategoryIds(): array
    {
        return collect($this->form->getRawState()['tournamentModalities'] ?? [])
            ->flatMap(fn (array $modality): array => $modality['categories'] ?? [])
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditTournament.
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->regulatoryConflictAction(),
            AdminNotifier::notifyAction(DeleteAction::make(), $this, 'eliminó', ['name']),
            AdminNotifier::notifyAction(ForceDeleteAction::make(), $this, 'eliminó definitivamente', ['name']),
            AdminNotifier::notifyAction(RestoreAction::make(), $this, 'restauró', ['name']),
        ];
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditTournament.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditTournament.
     */
    protected function afterSave(): void
    {
        if ($this->regulationEvaluation) {
            app(TournamentRegulationWorkflow::class)->audit(
                $this->record,
                Auth::user(),
                'update',
                ! $this->record->hasAssignedVenue()
                    ? 'pending'
                    : ($this->regulationOverridden ? 'overridden' : 'approved'),
                $this->regulationOverridden,
                $this->record->regulatory_override_reason,
                $this->record->getAttributes(),
                $this->regulationEvaluation,
            );
        }

        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'actualizó', ['name']);
    }
}
