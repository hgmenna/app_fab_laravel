<?php

namespace App\Http\Controllers;

use App\Helpers\CompetitionViewVersion;
use App\Models\FiveQuillasCompetition;
use App\Services\CompetitionPublicPresentation;
use Illuminate\Http\Response;

/**
 * Renderiza la página pública de una competencia de cinco quillas.
 */
class FiveQuillasCompetitionPageController extends Controller
{
    /**
     * Atiende la solicitud después de resolver autorización y datos publicados.
     */
    public function __invoke(string $slug): Response
    {
        $competition = FiveQuillasCompetition::query()
            ->where('public_slug', $slug)
            ->with([
                'tournament.type.publicationFederation',
                'tournament.venue.city.state.federation',
                'tournament.externalVenueState.federation',
                'tournament.tournamentModalities.modality',
            ])->firstOrFail();

        if (! $competition->is_public) {
            return response()->view('public.five-quillas-competition-unavailable', [
                'competition' => $competition,
            ])->header('Cache-Control', 'no-store');
        }

        $tournament = $competition->tournament;

        return response()->view('public.five-quillas-competition', [
            'competition' => $competition,
            'viewVersion' => CompetitionViewVersion::current(),
            'jsonUrl' => route('five-quillas-competition.public', ['slug' => $slug]),
            'pdfBaseUrl' => url('/torneos/5-quillas/'.$slug.'/secciones'),
            'tournamentInfo' => app(CompetitionPublicPresentation::class)->tournamentInfo($tournament),
        ])->header('Cache-Control', 'no-store');
    }
}
