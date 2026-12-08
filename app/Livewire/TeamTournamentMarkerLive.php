<?php

namespace App\Livewire;

use App\Models\MarkerTournamentLink;
use App\Models\TeamCompetition;
use App\Models\TournamentModality;
use App\Models\User;
use App\Services\TeamMarkerService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/** Sincroniza el adaptador de equipos desde un componente aislado, con autorización y aviso de cambios persistidos. */
#[Isolate]
class TeamTournamentMarkerLive extends Component
{
    /** Identificador de la configuración de modalidad seleccionada. */
    #[Locked]
    public int $modalityId;

    /** Mensaje de error de presentación correspondiente a la última operación del componente. */
    #[Locked]
    public ?string $error = null;

    /** Revisión conocida del estado para detectar cambios persistidos o formularios desactualizados. */
    #[Locked]
    public ?string $revision = null;

    /**
     * Resuelve el registro solicitado y prepara el estado inicial del componente antes de mostrarlo.
     */
    public function mount(int $modalityId): void
    {
        $this->modalityId = $modalityId;
        $this->pollScores();
    }

    /**
     * Autoriza la consulta, sincroniza puntajes y notifica cambios sin reconstruir toda la página operativa.
     */
    public function pollScores(): void
    {
        $modality = TournamentModality::with(['tournament', 'modality'])->findOrFail($this->modalityId);
        $user = auth()->user();
        abort_unless($user instanceof User && $user->canAccessTournament('ManageTournamentCompetition', $modality->tournament), 403);
        abort_unless((int) $modality->modality->players_per_registration === 4, 404);
        $this->error = null;
        if (! MarkerTournamentLink::where('tournament_id', $modality->tournament_id)->exists()) {
            return;
        }
        try {
            $imported = app(TeamMarkerService::class)->refresh($modality);
            $state = TeamCompetition::where('tournament_modality_id', $this->modalityId)->first()?->state;
            $revision = hash('sha256', json_encode([$state['matches'] ?? [], $state['knockout'] ?? []]));
            $this->dispatch('team-marker-live', modalityId: $this->modalityId, scores: (object) ($state ? TeamMarkerService::liveScores($state) : []));
            if ($imported > 0 || ($this->revision !== null && $this->revision !== $revision)) {
                $this->dispatch('team-competition-results-updated', modalityId: $this->modalityId);
            }
            $this->revision = $revision;
        } catch (RuntimeException|ValidationException $exception) {
            $this->error = $exception instanceof ValidationException ? collect($exception->errors())->flatten()->first() : $exception->getMessage();
        }
    }

    /**
     * Entrega la plantilla del componente con su estado de presentación actual.
     */
    public function render()
    {
        return view('livewire.team-tournament-marker-live');
    }
}
