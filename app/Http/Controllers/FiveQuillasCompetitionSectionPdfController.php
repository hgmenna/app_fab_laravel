<?php

namespace App\Http\Controllers;

use App\Models\FiveQuillasCompetition;
use App\Services\FiveQuillasCompetitionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Genera el PDF de una sección de resultados con encabezado y pie institucional.
 */
class FiveQuillasCompetitionSectionPdfController extends Controller
{
    /**
     * Atiende la solicitud después de resolver autorización y datos publicados.
     */
    public function __invoke(Request $request, string $slug, string $section): Response
    {
        $competition = FiveQuillasCompetition::query()
            ->where('public_slug', $slug)
            ->with([
                'tournament.type.publicationFederation',
                'tournament.venue.city.state.federation',
                'tournament.externalVenueState.federation',
                'tournament.tournamentModalities.modality',
                'phases' => fn ($query) => $query->where('is_public', true)->where('is_enabled', true),
                'phases.groups' => fn ($query) => $query->where('is_public', true),
                'phases.groups.slot',
                'phases.groups.groupEntries.entry.player.club',
                'phases.groups.matches.playerOne.player',
                'phases.groups.matches.playerTwo.player',
                'phases.matches' => fn ($query) => $query->where('is_public', true),
                'phases.matches.playerOne.player', 'phases.matches.playerTwo.player', 'phases.matches.winner.player',
                'entries.player.club', 'entries.player.category', 'entries.registration',
            ])->firstOrFail();

        $canManageCompetition = auth()->user()?->canAccessTournament(
            'ManageTournamentCompetition',
            $competition->tournament,
        ) ?? false;

        if (! $competition->is_public && ! $canManageCompetition) {
            return response()->view('public.five-quillas-competition-unavailable', [
                'competition' => $competition,
            ], 403);
        }

        // El PDF administrativo debe incluir la sección completa aunque todavía
        // no esté publicada. La restricción pública continúa vigente para quien
        // abre el mismo enlace sin permisos de gestión de la competencia.
        if ($canManageCompetition) {
            $competition->unsetRelation('phases')->load([
                'phases',
                'phases.groups',
                'phases.groups.slot',
                'phases.groups.groupEntries.entry.player.club',
                'phases.groups.matches.playerOne.player',
                'phases.groups.matches.playerTwo.player',
                'phases.matches',
                'phases.matches.playerOne.player',
                'phases.matches.playerTwo.player',
                'phases.matches.winner.player',
            ]);
        }

        $isQualified = str_starts_with($section, 'qualified-');
        $phase = null;
        if ($section !== 'positions') {
            abort_unless(preg_match('/^(?:phase|qualified)-([0-9]+)$/D', $section, $matches), 404);
            $phaseId = (int) $matches[1];
            $phase = $competition->phases->firstWhere('id', $phaseId);

            if (! $phase && ! $canManageCompetition && $competition->phases()->whereKey($phaseId)->exists()) {
                return response()->view('public.five-quillas-competition-unavailable', [
                    'competition' => $competition,
                ], 403);
            }

            abort_unless($phase, 404);
        }

        if (! $isQualified && $phase?->phase_type === 'zones' && $request->has('slot')) {
            $validated = $request->validate(['slot' => ['required', 'integer', 'min:0']]);
            $groups = $phase->groups->filter(
                fn ($group) => (int) ($group->tournament_slot_id ?? 0) === (int) $validated['slot']
            )->values();
            abort_if($groups->isEmpty(), 404);
            $phase->setRelation('groups', $groups);
        }

        $tournament = $competition->tournament;
        $logoPath = $tournament->publicationLogoPath();
        $logoFile = $logoPath ? Storage::disk('public_path')->path($logoPath) : null;
        $service = app(FiveQuillasCompetitionService::class);
        $qualifiedRows = $isQualified ? collect($service->qualifiedParticipantRows($phase)) : collect();
        $finalRows = collect();
        if (! $isQualified) {
            $service->ensureFinalStandingsOrder($competition);
        }
        if ($section === 'positions') {
            $competition->unsetRelation('entries')->load([
                'entries.player.club', 'entries.player.category', 'entries.registration',
            ]);
            $finalRows = $competition->entries->whereNotNull('final_position')->sortBy('final_position')
                ->map(function ($entry) use ($competition, $service): array {
                    $performance = $service->finalStandingPerformance($competition, (int) $entry->id);

                    return [
                        'position' => $entry->final_position,
                        'player' => $entry->player?->full_name,
                        'club' => $entry->player?->club?->name,
                        'category' => $entry->player?->category?->code ?: $entry->player?->category?->name,
                        'instance' => $this->finalInstance($competition, $entry),
                        'sets_difference' => $performance['sets_difference'],
                        'average' => number_format($performance['average'], 3, ',', '.'),
                        'penalty' => $entry->registration?->penalty_points ?? 0,
                        'points' => $entry->registration?->points,
                    ];
                });
        }

        $isBracket = ! $isQualified && $phase?->phase_type === 'bracket';
        $maxRoundMatches = $isBracket
            ? max(1, (int) $phase->matches->groupBy('round_number')->max(fn ($roundMatches) => $roundMatches->count()))
            : 1;
        // La grilla debe conservar todas sus rondas alineadas en una misma hoja.
        // A3 horizontal aporta el alto necesario; cada ronda usa exactamente la
        // misma altura total y centra sus partidos respecto de la ronda anterior.
        $bracketSlotHeight = $isBracket
            ? max(18, min(42, (int) floor(620 / $maxRoundMatches)))
            : 42;

        return Pdf::loadView('pdf.five-quillas-competition-section', [
            'competition' => $competition,
            'phase' => $phase,
            'section' => $section,
            'isQualified' => $isQualified,
            'qualifiedRows' => $qualifiedRows,
            'logoFile' => $logoFile && is_file($logoFile) ? $logoFile : null,
            'finalRows' => $finalRows,
            'maxRoundMatches' => $maxRoundMatches,
            'bracketSlotHeight' => $bracketSlotHeight,
            'tournamentInfo' => [
                'name' => $tournament->name,
                'venue' => $tournament->venueName(),
                'date' => $tournament->start_date
                    ? ($tournament->end_date && ! $tournament->end_date->isSameDay($tournament->start_date)
                        ? $tournament->start_date->format(config('cliente.formato_fecha')).' al '.$tournament->end_date->format(config('cliente.formato_fecha'))
                        : $tournament->start_date->format(config('cliente.formato_fecha'))) : 'Sin fecha',
                'type' => $tournament->type?->name ?? 'Sin tipo',
                'official' => $tournament->type?->is_official ? 'Oficial' : 'No oficial',
                'modality' => $tournament->tournamentModalities->pluck('modality.name')->filter()->implode(', ') ?: 'Sin modalidad',
            ],
        ])->setPaper($isBracket ? 'a3' : 'a4', 'landscape')->stream(
            str($tournament->name.'-'.($isQualified ? 'clasificados-'.$phase->name : ($phase?->name ?? 'posiciones-finales')))->slug().'.pdf',
            ['Attachment' => false]
        );
    }

    /**
     * Determina la instancia final alcanzada por una inscripción para presentar su rendimiento.
     */
    private function finalInstance(FiveQuillasCompetition $competition, $entry): string
    {
        return app(FiveQuillasCompetitionService::class)->finalInstanceForEntry($competition, $entry);
    }

    /**
     * Prepara los resultados y estadísticas deportivos de una inscripción dentro de la competencia.
     */
    private function entryPerformance(FiveQuillasCompetition $competition, int $entryId): array
    {
        $setsFor = $setsAgainst = $pointsFor = $pointsAgainst = 0;
        foreach ($competition->phases->flatMap->matches->where('status', 'completed') as $match) {
            $isOne = (int) $match->player_one_entry_id === $entryId;
            $isTwo = (int) $match->player_two_entry_id === $entryId;
            if (! $isOne && ! $isTwo) {
                continue;
            }
            $setsFor += $isOne ? (int) $match->player_one_computed_sets : (int) $match->player_two_computed_sets;
            $setsAgainst += $isOne ? (int) $match->player_two_computed_sets : (int) $match->player_one_computed_sets;
            $pointsFor += $isOne ? (int) $match->player_one_points : (int) $match->player_two_points;
            $pointsAgainst += $isOne ? (int) $match->player_two_points : (int) $match->player_one_points;
        }

        return ['sets_difference' => $setsFor - $setsAgainst, 'average' => $pointsAgainst > 0 ? $pointsFor / $pointsAgainst : 0];
    }
}
