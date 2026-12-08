<?php

namespace App\Services\Competition;

use App\Models\TeamCompetition;
use App\Models\TournamentModality;
use App\Services\TeamCompetitionService;
use App\Services\TeamMarkerService;

/** Adapta una partida de un enfrentamiento por equipos al mismo contrato operativo de individuales. */
final class TeamMatchOperator extends MatchOperator
{
    /** Recibe modalidad autorizada, enfrentamiento, partida interna y revisión del formulario. */
    public function __construct(private TournamentModality $modality, private string $matchId, private string $rubber, private ?string $revision = null) {}

    /** Cancela la reserva con control de revisión y coordina la cancelación remota dentro de la transacción heredada. */
    protected function cancelMatch(): void
    {
        $competition = TeamCompetition::where('tournament_modality_id', $this->modality->id)->firstOrFail();
        $match = collect([...$competition->state['matches'], ...$competition->state['knockout']])->firstWhere('id', $this->matchId);
        $revision = $this->revision;
        if (in_array($match['markers'][$this->rubber]['status'] ?? '', ['pending', 'sent'], true)) {
            app(TeamMarkerService::class)->cancel($this->modality, $this->matchId, $this->rubber, $revision);
            $revision = null; // La revisión ya se validó bajo el bloqueo antes de cancelar el envío remoto.
        }
        app(TeamCompetitionService::class)->cancelRubberCall($this->modality, $this->matchId, $this->rubber, $revision);
    }

    /** Delega el reinicio deportivo; no reproduce la política común de estados o dependencias. */
    protected function resetMatch(): void
    {
        app(TeamCompetitionService::class)->resetRubberResult($this->modality, $this->matchId, $this->rubber, $this->revision);
    }
}
