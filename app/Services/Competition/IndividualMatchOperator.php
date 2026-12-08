<?php

namespace App\Services\Competition;

use App\Models\FiveQuillasMatch;
use App\Models\MarkerTournamentLink;
use App\Services\FiveQuillasCompetitionService;
use App\Services\TournamentMarkerService;

/** Adapta una partida individual al contrato común sin reproducir sus reglas deportivas. */
final class IndividualMatchOperator extends MatchOperator
{
    /** Recibe una partida autorizada, la revisión del formulario y su vínculo remoto si existe. */
    public function __construct(private FiveQuillasMatch $match, private ?string $revision = null, private ?MarkerTournamentLink $link = null) {}

    /** Delega la cancelación local y remota; la transacción heredada revierte el cambio local si falla el marcador. */
    protected function cancelMatch(): void
    {
        app(FiveQuillasCompetitionService::class)->cancelMatchCall($this->match, $this->revision);
        if ($this->link) {
            app(TournamentMarkerService::class)->cancel($this->link, $this->match);
        }
    }

    /** Delega el reinicio en las reglas y propagaciones ya existentes para individuales. */
    protected function resetMatch(): void
    {
        app(FiveQuillasCompetitionService::class)->resetMatchResult($this->match, $this->revision);
    }
}
