<?php

namespace App\Http\Controllers;

use App\Models\TeamCompetition;
use App\Services\TeamCompetitionService;

class TeamCompetitionPublicController extends Controller
{
    public function __invoke(string $slug)
    {
        $competition = TeamCompetition::where('public_slug', $slug)->where('is_public', true)->with('tournamentModality.tournament')->firstOrFail();
        $modality = $competition->tournamentModality;
        $state = $competition->state;
        $state['groups'] = array_values(array_filter($state['groups'], fn ($group) => $group['confirmed']));
        $service = app(TeamCompetitionService::class);
        $ranked = $service->rankedTeams($state);
        if (count($state['groups']) !== count($competition->state['groups'])) {
            $ranked['ready'] = false;
        }
        $playerIds = collect([...$state['matches'], ...$state['knockout']])->flatMap(fn ($match) => collect($match['lineups'] ?? [])->flatten())->unique();

        return response()->view('public.team-competition', [
            'competition' => $competition, 'state' => $state, 'service' => $service, 'ranked' => $ranked,
            'liveScores' => \App\Services\TeamMarkerService::liveScores($state),
            'playerNames' => \App\Models\Player::whereKey($playerIds)->get()->mapWithKeys(fn ($player) => [$player->id => $player->full_name])->all(),
            'labels' => $modality->registrations()->with('participants.player')->get()->mapWithKeys(fn ($team) => [$team->id => $team->competition_name])->all(),
            'slots' => $modality->slots()->pluck('name', 'id')->all(), 'editable' => false,
        ])->header('Cache-Control', 'no-store');
    }
}
