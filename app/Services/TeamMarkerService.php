<?php

namespace App\Services;

use App\Models\MarkerTournamentLink;
use App\Models\Player;
use App\Models\TeamCompetition;
use App\Models\TournamentModality;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Cada partida conserva su envío, formación e identificador para permitir reintentos seguros. */
class TeamMarkerService
{
    public function __construct(private MarkerApi $api, private TeamCompetitionService $competition) {}

    public function call(TournamentModality $modality, string $matchId, string $rubber, int $table, string $startsAt, string $revision): void
    {
        $link = MarkerTournamentLink::where('tournament_id', $modality->tournament_id)->first();
        $tables = null;
        if ($link) {
            $link = $this->link($modality);
            $tables = app(TournamentMarkerService::class)->tableNumbers($link)['available'];
            if (! in_array($table, $tables, true)) {
                $this->fail('La mesa ya no está disponible.');
            }
        }
        $this->competition->callRubber($modality, $matchId, $rubber, $table, $startsAt, $revision, $tables);
        if ($link) {
            try {
                $this->send($modality, $matchId, $rubber);
            } catch (\RuntimeException $exception) {
                throw new \RuntimeException('La mesa quedó asignada y el envío está pendiente. Reintentá el llamado. '.$exception->getMessage(), previous: $exception);
            }
        }
    }

    public static function liveScores(array $state): array
    {
        $scores = [];
        foreach ([...$state['matches'], ...$state['knockout']] as $match) {
            foreach ($match['markers'] ?? [] as $assignment) {
                if (! in_array($assignment['status'], ['pending', 'sent'], true)) {
                    continue;
                }
                $score = \Illuminate\Support\Facades\Cache::get('team-marker-live:'.$assignment['id']);
                if (is_array($score)) {
                    $scores[$assignment['id']] = $score;
                }
            }
        }

        return $scores;
    }

    private function link(TournamentModality $modality): MarkerTournamentLink
    {
        $link = MarkerTournamentLink::where('tournament_id', $modality->tournament_id)->first();
        if (! $link || $link->expires_at?->isPast()) {
            $this->fail('Vinculá nuevamente el club de marcadores.');
        }

        return $link;
    }

    public function send(TournamentModality $modality, string $matchId, string $rubber): void
    {
        if (! in_array($rubber, TeamFivePinsRules::RUBBERS, true)) {
            $this->fail('Elegí una partida del enfrentamiento.');
        }
        $link = $this->link($modality);
        $assignment = null;
        $this->competition->change($modality, function (&$state) use ($modality, $matchId, $rubber, $link, &$assignment) {
            [$stage, $index] = $this->locate($state, $matchId);
            $match = &$state[$stage][$index];
            $previous = $match['markers'][$rubber] ?? null;
            if ($previous && in_array($previous['status'], ['pending', 'sent'], true)) {
                if ($previous['link'] !== $link->external_id) {
                    $this->fail('La partida pertenece a otro club vinculado.');
                }
                $assignment = $previous;

                return;
            }
            if (isset($match['result']['scores'][$rubber][0]) || ($match['bye'] ?? false)) {
                $this->fail('La partida ya tiene resultado o no se disputa.');
            }
            $table = $match['schedule'][$rubber]['table'] ?? null;
            if (! is_int($table) || $table < 1 || $table > 1000 || ! isset($match['lineups'])) {
                $this->fail('Guardá primero ambas formaciones y la mesa y horario de la partida (mesa entre 1 y 1000).');
            }
            $ko = $stage === 'knockout';
            $this->competition->assertTableFree($modality, $matchId, $rubber, $table);
            $target = $rubber === 'relay' ? ($ko ? 200 : 160) : ($ko ? 120 : 100);
            $scores = $match['result']['scores'] ?? [];
            $scores[$rubber] = [$target, 0];
            app(TeamFivePinsRules::class)->result($scores, $ko);
            $positions = ['single_1' => [0], 'single_2' => [1], 'double' => [2, 3], 'relay' => [4, 5, 6, 7]][$rubber];
            $teams = $this->competition->teams($modality);
            $ids = collect($match['lineups'])->flatten()->all();
            $names = Player::whereIn('id', $ids)->get()->keyBy('id');
            $players = [];
            foreach ([0, 1] as $side) {
                $team = $teams->get($match['teams'][$side] ?? null);
                if (! $team) {
                    $this->fail('Ambos equipos deben mantener su inscripción aprobada.');
                }
                $roster = [...$team->participantIds(), ...($team->reserve_player_ids ?? [])];
                $members = [];
                foreach ($positions as $position) {
                    $id = $match['lineups'][$side][$position];
                    if (! in_array($id, $roster) || ! isset($names[$id])) {
                        $this->fail('La formación cambió: revisá los integrantes.');
                    }
                    $members[] = mb_substr($names[$id]->full_name, 0, 160);
                }
                $players[] = ['name' => mb_substr($team->competition_name, 0, 80), 'teamName' => $team->competition_name, 'members' => $members]
                    + ($rubber === 'relay' ? ['relaySegment' => $ko ? 50 : 40] : []);
            }
            $id = (string) Str::uuid();
            $assignment = ['id' => $id, 'link' => $link->external_id, 'status' => 'pending',
                'payload' => ['id' => $id, 'table' => $table, 'players' => $players, 'pointsPerSet' => $target, 'setsToWin' => 1]];
            $match['markers'][$rubber] = $assignment;
        });
        // El identificador ya está guardado antes de salir a la red: un timeout no duplica partidas.
        $this->competition->change($modality, function (&$state) use ($matchId, $rubber, $assignment, $link) {
            [$stage, $index] = $this->locate($state, $matchId);
            if (($state[$stage][$index]['markers'][$rubber]['id'] ?? null) !== $assignment['id']
                || ! in_array($state[$stage][$index]['markers'][$rubber]['status'], ['pending', 'sent'], true)) {
                $this->fail('El envío fue cancelado o ya se importó.');
            }
            $this->api->request('POST', '/matches', $assignment['payload'], $link->token);
            $state[$stage][$index]['markers'][$rubber]['status'] = 'sent';
        });
    }

    public function refresh(TournamentModality $modality): int
    {
        return (int) \Illuminate\Support\Facades\Cache::lock('team-marker-sync:'.$modality->id, 60)->get(fn () => $this->refreshUnlocked($modality));
    }

    private function refreshUnlocked(TournamentModality $modality): int
    {
        $state = TeamCompetition::where('tournament_modality_id', $modality->id)->first()?->state;
        if (! $state) {
            return 0;
        }
        $pending = [];
        foreach ([...$state['matches'], ...$state['knockout']] as $match) {
            foreach ($match['markers'] ?? [] as $key => $assignment) {
                if (in_array($assignment['status'], ['pending', 'sent'], true)) {
                    $pending[$assignment['id']] = [$match['id'], $key, $assignment];
                }
            }
        }
        if (! count($pending)) {
            return 0;
        }
        $link = $this->link($modality);
        $count = 0;
        foreach (array_chunk(array_keys($pending), 30) as $ids) {
            $query = implode('&', array_map(fn ($id) => 'id='.rawurlencode($id), $ids));
            $response = $this->api->request('GET', '/matches?'.$query, token: $link->token);
            if (! is_array($response['matches'] ?? null)) {
                $this->fail('El marcador no devolvió las partidas.');
            }
            foreach ($response['matches'] as $result) {
                [$matchId, $rubber, $assignment] = $pending[$result['id'] ?? ''] ?? [null, null, null];
                if (! $assignment || $assignment['link'] !== $link->external_id || ($result['table'] ?? null) !== $assignment['payload']['table']) {
                    continue;
                }
                if (in_array($result['status'] ?? '', ['ready', 'in_progress'], true) && is_array($result['points'] ?? null)
                    && count($result['points']) === 2 && collect($result['points'])->every(fn ($point) => is_int($point))) {
                    \Illuminate\Support\Facades\Cache::put('team-marker-live:'.$assignment['id'], ['status' => $result['status'], 'points' => $result['points']], 30);
                }
                if (($result['status'] ?? '') !== 'completed') {
                    continue;
                }
                $points = $result['sets'][0] ?? null;
                if (! is_array($points) || count($result['sets']) !== 1) {
                    $this->fail('La partida debe tener un único resultado confirmado.');
                }
                $this->competition->saveResult($modality, $matchId, [], [], ['rubber' => $rubber, 'id' => $assignment['id'], 'points' => $points]);
                $count++;
            }
        }

        return $count;
    }

    public function cancel(TournamentModality $modality, string $matchId, string $rubber): void
    {
        $link = $this->link($modality);
        // Mantenemos el bloqueo hasta confirmar la cancelación; ante un timeout se puede repetir.
        $this->competition->change($modality, function (&$state) use ($matchId, $rubber, $link) {
            [$stage, $index] = $this->locate($state, $matchId);
            $assignment = $state[$stage][$index]['markers'][$rubber] ?? null;
            if (! $assignment || ! in_array($assignment['status'], ['pending', 'sent'], true) || $assignment['link'] !== $link->external_id) {
                $this->fail('No hay un envío pendiente de ese club.');
            }
            $this->api->request('POST', '/cancel', ['id' => $assignment['id']], $link->token);
            $state[$stage][$index]['markers'][$rubber]['status'] = 'cancelled';
        });
    }

    private function locate(array $state, string $id): array
    {
        foreach (['matches', 'knockout'] as $stage) {
            foreach ($state[$stage] as $index => $match) {
                if ($match['id'] === $id) {
                    return [$stage, $index];
                }
            }
        }
        $this->fail('El enfrentamiento ya no existe.');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['marker' => $message]);
    }
}
