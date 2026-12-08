<?php

namespace App\Http\Controllers;

use App\Models\TeamCompetition;
use App\Services\TeamCompetitionPublication;
use App\Services\TeamCompetitionService;
use App\Services\TeamMarkerService;

/** Controlador de consulta pública del formato por equipos; coordina publicación, dominio y presentación sin guardar resultados recibidos del navegador. */
class TeamCompetitionPublicController extends Controller
{
    /**
     * Atiende la consulta pública después de resolver la competencia publicada para el identificador solicitado.
     */
    public function __invoke(string $slug)
    {
        return $this->page($slug, false);
    }

    /**
     * Entrega la página de transmisión únicamente si ese canal está publicado.
     */
    public function broadcast(string $slug)
    {
        return $this->page($slug, true);
    }

    /**
     * Entrega el fragmento actualizado de la web pública respetando las zonas y fases publicadas.
     */
    public function live(string $slug)
    {
        return $this->snapshot($slug, false);
    }

    /**
     * Entrega la actualización de transmisión respetando la visibilidad configurada.
     */
    public function broadcastLive(string $slug)
    {
        return $this->snapshot($slug, true);
    }

    /**
     * Resuelve una competencia publicada y comprueba que el canal solicitado esté habilitado.
     */
    private function competition(string $slug, bool $broadcast): TeamCompetition
    {
        $competition = TeamCompetition::where('public_slug', $slug)->where('is_public', true)->with('tournamentModality.tournament')->firstOrFail();
        if ($broadcast) {
            abort_unless((bool) ($competition->state['publication']['enabled'] ?? false), 404);
        }

        return $competition;
    }

    /**
     * Coordina los datos del servicio con la plantilla del canal público solicitado.
     */
    private function page(string $slug, bool $broadcast)
    {
        $data = $this->viewData($this->competition($slug, $broadcast), $broadcast);
        if (! $broadcast) {
            $data['tournamentInfo'] = app(\App\Services\CompetitionPublicPresentation::class)->tournamentInfo($data['competition']->tournamentModality->tournament);
        }

        return response()->view($broadcast ? 'public.team-competition-broadcast' : 'public.team-competition', $data)->header('Cache-Control', 'no-store');
    }

    /**
     * Genera la actualización de presentación publicada sin permitir que el cliente cambie resultados.
     */
    private function snapshot(string $slug, bool $broadcast)
    {
        $data = $this->viewData($this->competition($slug, $broadcast), $broadcast);

        return response()->json(['html' => view($broadcast ? 'partials.team-broadcast-slides' : 'partials.team-competition', $data)->render(),
            'rotationSeconds' => $data['publication']['rotation_seconds'], 'markerUnavailable' => $data['markerUnavailable']])->header('Cache-Control', 'no-store');
    }

    /**
     * Prepara las clasificaciones, etiquetas y puntajes visibles del canal usando servicios de dominio.
     */
    private function viewData(TeamCompetition $competition, bool $broadcast): array
    {
        $modality = $competition->tournamentModality;
        $markerUnavailable = false;
        if (\Illuminate\Support\Facades\Schema::hasTable('marker_tournament_links') && \App\Models\MarkerTournamentLink::where('tournament_id', $modality->tournament_id)->exists()) {
            try {
                app(TeamMarkerService::class)->refresh($modality);
            } catch (\RuntimeException|\Illuminate\Validation\ValidationException) {
                $markerUnavailable = true;
            }
            $competition->refresh();
        }
        $source = $competition->state;
        abort_unless($competition->is_public && (! $broadcast || ($source['publication']['enabled'] ?? false)), 404);
        $service = app(TeamCompetitionService::class);
        if ($service->needsKnockoutUpdate($source)) {
            $competition = $service->change($modality, function (&$state): void {});
            $source = $competition->state;
        }
        $publisher = app(TeamCompetitionPublication::class);
        $settings = $publisher->defaults($source, true);
        [$state, $phases] = $publisher->visibleState($source, $settings, $broadcast);
        $ranked = $service->rankedTeams($state);
        if (count($state['groups']) !== count($source['groups'])) {
            $ranked['ready'] = false;
        }
        $playerIds = collect([...$state['matches'], ...$state['knockout']])->flatMap(fn ($match) => collect($match['lineups'] ?? [])->flatten())->unique();

        return [
            'competition' => $competition, 'state' => $state, 'sourceState' => $source, 'service' => $service, 'ranked' => $ranked,
            'publication' => $settings, 'visiblePhases' => $phases, 'showFinalStandings' => $settings['show_final_standings'],
            'markerUnavailable' => $markerUnavailable,
            'activePhase' => $phases[0] ?? 'zones', 'liveScores' => TeamMarkerService::liveScores($state),
            'playerNames' => \App\Models\Player::whereKey($playerIds)->get()->mapWithKeys(fn ($player) => [$player->id => $player->full_name])->all(),
            'labels' => $modality->registrations()->with('participants.player')->get()->mapWithKeys(fn ($team) => [$team->id => $team->competition_name])->all(),
            'slots' => $modality->slots()->pluck('name', 'id')->all(), 'editable' => false,
        ];
    }
}
