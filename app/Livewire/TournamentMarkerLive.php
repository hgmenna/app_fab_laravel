<?php

namespace App\Livewire;

use App\Models\MarkerTournamentLink;
use App\Models\Tournament;
use App\Models\User;
use App\Services\MarkerApi;
use App\Services\TournamentMarkerService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/** Sincroniza el adaptador individual desde un componente aislado, conservando controles y autorización de Organización. */
#[Isolate]
class TournamentMarkerLive extends Component
{
    /** Identificador del torneo cuyo estado administra o consulta el componente. */
    #[Locked]
    public int $tournamentId;

    /** Mensaje de error de presentación correspondiente a la última operación del componente. */
    #[Locked]
    public ?string $error = null;

    /** Cantidad de asignaciones del marcador que requieren revisar su correspondencia con el torneo. */
    #[Locked]
    public int $conflicts = 0;

    /**
     * Resuelve el registro solicitado y prepara el estado inicial del componente antes de mostrarlo.
     */
    public function mount(int $tournamentId): void
    {
        $this->tournamentId = $tournamentId;
        $this->pollScores();
    }

    /**
     * Autoriza la consulta, sincroniza puntajes y notifica cambios sin reconstruir toda la página operativa.
     */
    public function pollScores(): void
    {
        $user = Auth::user();
        $tournament = Tournament::query()->findOrFail($this->tournamentId);
        abort_unless($user instanceof User && $user->canAccessTournament('ManageTournamentCompetition', $tournament), 403);

        if (! app(MarkerApi::class)->availableFor($this->tournamentId)) {
            $this->error = 'El marcador de prueba ya no está disponible para este torneo.';
            $this->dispatch('marker-live', scores: (object) []);

            return;
        }
        $link = MarkerTournamentLink::query()->where('tournament_id', $this->tournamentId)->firstOrFail();
        $this->error = null;
        $marker = app(TournamentMarkerService::class);

        $scores = [];
        try {
            $assignments = $link->assignments()->whereIn('status', ['pending', 'sent'])->with('match')->get();
            $live = $marker->live($link, $assignments);
            $active = $assignments->filter(fn ($assignment) => in_array($assignment->match?->status, ['called', 'in_progress'], true));
            $missing = $active->reject(fn ($assignment) => isset($live[$assignment->id]));
            if ($missing->isNotEmpty()) {
                $this->error = 'El marcador no devolvió datos para las mesas '.$missing->pluck('table_number')->unique()->implode(', ').'.';
            }
            foreach ($assignments as $assignment) {
                if (isset($live[$assignment->id])) {
                    $scores[(string) $assignment->five_quillas_match_id] = $live[$assignment->id];
                }
            }
        } catch (RuntimeException $exception) {
            $this->error = $exception->getMessage();

            return;
        }
        $this->conflicts = $link->assignments()->where('status', 'conflict')->count();

        $this->dispatch('marker-live', scores: (object) $scores);
    }

    /**
     * Entrega la plantilla del componente con su estado de presentación actual.
     */
    public function render()
    {
        return view('livewire.tournament-marker-live');
    }
}
