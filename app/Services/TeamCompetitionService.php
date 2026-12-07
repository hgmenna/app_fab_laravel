<?php

namespace App\Services;

use App\Models\TeamCompetition;
use App\Models\Tournament;
use App\Models\TournamentModality;
use App\Models\TournamentSlot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamCompetitionService
{
    public static function rubberSchedule(array $match, string $rubber): ?array
    {
        return ($match['calls'][$rubber]['status'] ?? '') === 'cancelled' ? null : ($match['schedule'][$rubber] ?? null);
    }

    public static function callStartsAt(array $match, string $rubber): string
    {
        return self::rubberSchedule($match, $rubber)['starts_at'] ?? now()->timezone(config('cliente.zona_horaria', 'America/Argentina/Buenos_Aires'))->startOfMinute()->format('Y-m-d H:i:s');
    }

    public function teams(TournamentModality $modality)
    {
        return $modality->registrations()->where('status', 'aprobado')->with('participants.player')->get()->keyBy('id');
    }

    public function change(TournamentModality $modality, callable $change): TeamCompetition
    {
        return DB::transaction(function () use ($modality, $change) {
            Tournament::query()->lockForUpdate()->findOrFail($modality->tournament_id);
            if ((int) $modality->modality?->players_per_registration !== 4) {
                $this->fail('Esta competencia requiere una modalidad de cuatro integrantes.');
            }
            $competition = TeamCompetition::firstOrCreate(['tournament_modality_id' => $modality->id],
                ['public_slug' => (string) Str::uuid(), 'state' => ['groups' => [], 'matches' => [], 'knockout' => []]]);
            $competition = TeamCompetition::query()->lockForUpdate()->findOrFail($competition->id);
            $state = $competition->state;
            $change($state, $competition);
            if (! empty($state['knockout']) && ($state['knockout_pairing'] ?? null) !== 'cross_zones_v1' && ! $this->hasPlay($state['knockout'])) {
                $state['knockout_layout'] = $state['knockout'];
                $state['knockout'] = [];
            }
            if (empty($state['knockout']) && empty($state['knockout_layout']) && count($state['groups'])) {
                $state['knockout_layout'] = $this->knockoutDisplay($state);
            }
            if (empty($state['knockout']) && ! ($state['knockout_auto_paused'] ?? false) && $this->knockoutReady($state)) {
                $this->fillKnockout($state);
            }
            $competition->state = $state;
            $competition->save();

            return $competition;
        });
    }

    public function saveGroups(TournamentModality $modality, array $rows): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($modality, $rows) {
            if ($this->hasPlay([...$state['matches'], ...$state['knockout']])) {
                $this->fail('No se pueden reemplazar zonas con resultados cargados.');
            }
            if (! count($rows) || count($rows) > 128) {
                $this->fail('Configurá entre 1 y 128 zonas.');
            }
            $available = $this->teams($modality);
            $used = [];
            $groups = [];
            foreach ($rows as $i => $row) {
                $ids = array_map('intval', $row['teams'] ?? []);
                if (count($ids) > 4 || count(array_unique($ids)) !== count($ids)) {
                    $this->fail('Cada zona admite hasta cuatro equipos distintos.');
                }
                foreach ($ids as $id) {
                    if (! isset($available[$id]) || isset($used[$id])) {
                        $this->fail('Un equipo debe estar aprobado y participar en una sola zona.');
                    }
                    $used[$id] = true;
                }
                $groups[] = ['id' => (string) Str::uuid(), 'name' => trim($row['name'] ?? '') ?: 'Zona '.($i + 1), 'teams' => $ids, 'slot_id' => null, 'confirmed' => false, 'penalties' => []];
            }
            $state = ['groups' => $groups, 'matches' => [], 'knockout' => [], 'seed_order' => [], 'table_count' => $state['table_count'] ?? null, 'publication' => $state['publication'] ?? null];
        });
    }

    public function confirmGroups(TournamentModality $modality, array $groupIds, int $slotId): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($modality, $groupIds, $slotId) {
            $groups = collect($state['groups'])->whereIn('id', array_unique($groupIds));
            $slot = TournamentSlot::query()->where('tournament_modality_id', $modality->id)->where('is_active', true)->lockForUpdate()->find($slotId);
            if (! $groups->count() || $groups->count() !== count(array_unique($groupIds)) || ! $slot?->starts_at) {
                $this->fail('Elegí zonas vigentes y un horario con fecha y hora.');
            }
            $ids = [];
            foreach ($groups as $group) {
                if ($group['confirmed'] || ! in_array(count($group['teams']), [2, 3, 4], true)) {
                    $this->fail('Cada zona preliminar debe tener entre dos y cuatro equipos.');
                }
                $ids = [...$ids, ...$group['teams']];
            }
            $teams = $this->teams($modality)->only($ids);
            if ($teams->count() !== count($ids)) {
                $this->fail('Hay equipos que ya no están aprobados.');
            }
            $occupied = $slot->registrations()->whereNotIn('status', ['denegado', 'rechazado'])->whereNotIn('id', $ids)->count();
            if ($slot->max_players !== null && $occupied + count($ids) > $slot->max_players) {
                $this->fail('El horario no tiene cupo para todas las zonas seleccionadas.');
            }
            foreach ($teams as $team) {
                $team->update(['tournament_slot_id' => $slot->id]);
            }
            foreach ($state['groups'] as &$group) {
                if (! in_array($group['id'], $groupIds, true)) {
                    continue;
                }
                $group['confirmed'] = true;
                $group['slot_id'] = $slotId;
                for ($i = 0; $i < count($group['teams']); $i++) {
                    for ($j = $i + 1; $j < count($group['teams']); $j++) {
                        $state['matches'][] = ['id' => (string) Str::uuid(), 'group_id' => $group['id'], 'teams' => [$group['teams'][$i], $group['teams'][$j]], 'result' => null];
                    }
                }
            }
        });
    }

    public function saveResult(TournamentModality $modality, string $matchId, array $scores, array $lineups, ?array $markerResult = null): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($modality, $matchId, $scores, $lineups, $markerResult) {
            $stage = collect($state['matches'])->contains('id', $matchId) ? 'matches' : 'knockout';
            $index = collect($state[$stage] ?? [])->search(fn ($match) => $match['id'] === $matchId);
            if ($index === false) {
                $this->fail('El enfrentamiento ya no existe.');
            }
            if ($stage === 'matches' && count($state['knockout'])) {
                $this->fail('La eliminación ya fue preparada. Retirala antes de corregir resultados de zonas.');
            }
            $match = $state[$stage][$index];
            if (collect($match['calls'] ?? [])->contains(fn ($call) => ($call['status'] ?? '') === 'called') && $markerResult === null && $lineups != ($match['lineups'] ?? [])) {
                $this->fail('Cancelá los llamados pendientes antes de cambiar la formación.');
            }
            if ($markerResult !== null) {
                $rubber = $markerResult['rubber'];
                $assignment = $match['markers'][$rubber] ?? [];
                if (($assignment['id'] ?? null) !== $markerResult['id'] || ! in_array($assignment['status'] ?? '', ['pending', 'sent'], true)) {
                    $this->fail('El envío al marcador cambió. Actualizá la competencia.');
                }
                $scores = $match['result']['scores'] ?? [];
                $scores[$rubber] = $markerResult['points'];
                $lineups = $match['lineups'];
            }
            foreach ($match['markers'] ?? [] as $rubber => $assignment) {
                if (! in_array($assignment['status'], ['pending', 'sent'], true)) {
                    continue;
                }
                if ($lineups != ($match['lineups'] ?? [])) {
                    $this->fail('Cancelá los envíos al marcador antes de cambiar la formación.');
                }
                if (($markerResult['rubber'] ?? null) !== $rubber && ($scores[$rubber] ?? [null, null]) != ($match['result']['scores'][$rubber] ?? [null, null])) {
                    $this->fail('Importá o cancelá el marcador antes de cargar ese resultado manualmente.');
                }
            }
            if (count(array_filter($match['teams'])) !== 2 || ($match['bye'] ?? false)) {
                $this->fail('El enfrentamiento todavía no tiene dos equipos.');
            }
            $teams = $this->teams($modality);
            foreach ([0, 1] as $side) {
                $team = $teams->get($match['teams'][$side]);
                if (! $team) {
                    $this->fail('El equipo no tiene una inscripción aprobada vigente.');
                }
                $roster = [...$team->participantIds(), ...($team->reserve_player_ids ?? [])];
                $line = array_map('intval', $lineups[$side] ?? []);
                if (count($line) !== 8 || count(array_unique(array_slice($line, 0, 4))) !== 4 || count(array_unique(array_slice($line, 4))) !== 4 || array_diff($line, $roster)) {
                    $this->fail('Indicá cuatro jugadores distintos para individuales/dobles y cuatro para el relevo, todos integrantes o suplentes del equipo.');
                }
                foreach (['single_1' => [0], 'single_2' => [1], 'double' => [2, 3], 'relay' => [4, 5, 6, 7]] as $rubber => $positions) {
                    if (! isset($match['result']['scores'][$rubber][0])) {
                        continue;
                    }
                    foreach ($positions as $position) {
                        if ((int) ($match['lineups'][$side][$position] ?? 0) !== $line[$position]) {
                            $this->fail('No se puede cambiar la formación de un partido ya disputado.');
                        }
                    }
                }
                $lineups[$side] = $line;
            }
            $result = app(TeamFivePinsRules::class)->result($scores, $stage === 'knockout');
            if ($stage === 'knockout' && ($match['result']['complete'] ?? false) && $result['winner'] !== $match['result']['winner']) {
                $next = $state['knockout'][$match['next'] ?? -1] ?? null;
                if ($next && $this->hasPlay([$next])) {
                    $this->fail('No se puede cambiar el ganador porque la ronda siguiente tiene resultados.');
                }
            }
            $state[$stage][$index]['result'] = $result;
            $state[$stage][$index]['lineups'] = $lineups;
            if ($markerResult !== null) {
                $state[$stage][$index]['markers'][$markerResult['rubber']]['status'] = 'imported';
            }
            if ($stage === 'knockout') {
                $this->advance($state['knockout'], $index);
            }
        });
    }

    public function groupStandings(array $state, array $group): array
    {
        return app(TeamFivePinsRules::class)->standings($group['teams'], array_values(array_filter($state['matches'], fn ($match) => $match['group_id'] === $group['id'])), $group['penalties'] ?? []);
    }

    private function qualifiedTeamsByGroup(array $state): array
    {
        $qualified = [];
        foreach ($state['groups'] as $group) {
            $standing = $this->groupStandings($state, $group);
            if ($group['confirmed'] && $standing['resolved']) {
                $qualified[$group['id']] = $standing['rows'];
            }
        }

        return $qualified;
    }

    public function saveSchedule(TournamentModality $modality, string $matchId, array $schedule): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($matchId, $schedule) {
            $stage = collect($state['matches'])->contains('id', $matchId) ? 'matches' : (collect($state['knockout'])->contains('id', $matchId) ? 'knockout' : 'knockout_layout');
            $index = collect($state[$stage] ?? [])->search(fn ($match) => $match['id'] === $matchId);
            if ($index === false || ($state[$stage][$index]['bye'] ?? false)) {
                $this->fail('Seleccioná un enfrentamiento vigente.');
            }
            $clean = [];
            foreach (TeamFivePinsRules::RUBBERS as $key) {
                $item = $schedule[$key] ?? [];
                $table = $item['table'] ?? null;
                $date = $item['starts_at'] ?? null;
                if (blank($table) && blank($date)) {
                    continue;
                }
                if ((! blank($table) && (filter_var($table, FILTER_VALIDATE_INT) === false || (int) $table < 1 || (int) $table > 9999)) || blank($date)) {
                    $this->fail('Indicá fecha y hora válidas para la partida.');
                }
                $originalDate = strlen($date) === 16 ? $date.':00' : $date;
                try {
                    $date = \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i:s', $originalDate);
                } catch (\Throwable) {
                    $this->fail('La fecha y hora de la partida no son válidas.');
                }
                if (! $date || $date->format('Y-m-d H:i:s') !== $originalDate) {
                    $this->fail('La fecha y hora de la partida no son válidas.');
                }
                $clean[$key] = ['table' => blank($table) ? null : (int) $table, 'starts_at' => $date->format('Y-m-d H:i:s')];
            }
            if (isset($clean['double'], $clean['relay'])) {
                if ($clean['relay']['starts_at'] <= $clean['double']['starts_at']) {
                    $this->fail('El relevo debe programarse después del partido de parejas.');
                }
            }
            if ($stage !== 'matches') {
                $previous = null;
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    if (isset($clean[$key])) {
                        if ($previous !== null && $clean[$key]['starts_at'] <= $previous) {
                            $this->fail('En eliminación, programá Individual A, Individual B, Parejas y Relevo en ese orden.');
                        }
                        $previous = $clean[$key]['starts_at'];
                    }
                }
            }
            $used = [];
            foreach ([...$state['matches'], ...$state['knockout'], ...($state['knockout_layout'] ?? [])] as $match) {
                if ($match['id'] === $matchId) {
                    continue;
                }
                if ($stage !== 'matches' && isset($match['round']) && $match['round'] === $state[$stage][$index]['round']
                    && collect($state[$stage])->where('round', $match['round'])->count() <= 4) {
                    foreach ($clean as $rubber => $item) {
                        if (isset($match['schedule'][$rubber]) && $item['starts_at'] !== $match['schedule'][$rubber]['starts_at']) {
                            $this->fail('Desde cuartos de final, cada partida equivalente de la misma ronda debe comenzar al mismo horario en todos los enfrentamientos.');
                        }
                    }
                }
                foreach ($match['schedule'] ?? [] as $item) {
                    if (! isset($item['table'])) {
                        continue;
                    }
                    $used[$item['table'].'|'.$item['starts_at']] = true;
                }
            }
            foreach ($clean as $item) {
                if (! isset($item['table'])) {
                    continue;
                }
                $key = $item['table'].'|'.$item['starts_at'];
                if (isset($used[$key])) {
                    $this->fail('Ya existe otra partida programada en esa mesa a la misma fecha y hora.');
                }
                $used[$key] = true;
            }
            foreach ($state[$stage][$index]['markers'] ?? [] as $rubber => $assignment) {
                if (in_array($assignment['status'], ['pending', 'sent'], true) && ($clean[$rubber] ?? null) != ($state[$stage][$index]['schedule'][$rubber] ?? null)) {
                    $this->fail('Cancelá el envío al marcador antes de cambiar su mesa u horario.');
                }
            }
            foreach ($state[$stage][$index]['calls'] ?? [] as $rubber => $call) {
                if (($call['status'] ?? '') === 'called' && ! isset($state[$stage][$index]['result']['scores'][$rubber][0])
                    && ($clean[$rubber] ?? null) != ($state[$stage][$index]['schedule'][$rubber] ?? null)) {
                    $this->fail('Cancelá el llamado antes de cambiar la mesa u horario de esa partida.');
                }
            }
            $state[$stage][$index]['schedule'] = $clean;
            foreach (array_keys($clean) as $rubber) {
                if (($state[$stage][$index]['calls'][$rubber]['status'] ?? '') === 'cancelled') {
                    unset($state[$stage][$index]['calls'][$rubber]);
                }
            }
        });
    }

    public function rankedTeams(array $state): array
    {
        $rows = [];
        $ready = count($state['groups']) > 0;
        foreach ($state['groups'] as $group) {
            $standings = $this->groupStandings($state, $group);
            $ready = $ready && $group['confirmed'] && $standings['resolved'];
            foreach ($standings['rows'] as $i => $row) {
                $rows[] = $row + ['group_place' => $i + 1];
            }
        }
        $manual = array_flip(array_map('intval', $state['seed_order'] ?? []));
        usort($rows, function ($a, $b) use ($manual, &$ready) {
            foreach (['group_place' => 1, 'won' => -1, 'match_points' => -1, 'average' => -1] as $key => $direction) {
                if ($a[$key] != $b[$key]) {
                    return ($a[$key] <=> $b[$key]) * $direction;
                }
            }
            if (! isset($manual[$a['id']], $manual[$b['id']])) {
                $ready = false;

                return 0;
            }

            return $manual[$a['id']] <=> $manual[$b['id']];
        });

        return ['rows' => $rows, 'ready' => $ready];
    }

    public function createKnockout(TournamentModality $modality): TeamCompetition
    {
        return $this->change($modality, function (&$state) {
            if (count($state['knockout'])) {
                return;
            }
            unset($state['knockout_auto_paused']);
            $this->fillKnockout($state);
        });
    }

    private function fillKnockout(array &$state): void
    {
        if (! $this->knockoutReady($state)) {
            $this->fail('Completá las zonas y sus desempates.');
        }
        $qualified = $this->qualifiedTeamsByGroup($state);
        $crossings = $this->zoneCrossings($state);
        $size = count($crossings) * 2;
        $rounds = [];
        $matches = [];
        for ($round = 0, $width = $size / 2; $width >= 1; $round++, $width /= 2) {
            $rounds[$round] = [];
            for ($i = 0; $i < $width; $i++) {
                $teams = $round === 0 ? array_map(fn ($slot) => $slot ? $qualified[$slot['group']][$slot['place'] - 1]['id'] : null, $crossings[$i]) : [null, null];
                $rounds[$round][] = count($matches);
                $planned = collect($state['knockout_layout'] ?? [])->where('round', $round)->values()->get($i);
                $matches[] = ['id' => $planned['id'] ?? (string) Str::uuid(), 'round' => $round, 'teams' => $teams, 'result' => null, 'bye' => $round === 0 && count(array_filter($teams)) === 1]
                    + (isset($planned['schedule']) ? ['schedule' => $planned['schedule']] : []);
            }
        }
        foreach ($rounds as $round => $indices) {
            foreach ($indices as $i => $index) {
                if (isset($rounds[$round + 1])) {
                    $matches[$index]['next'] = $rounds[$round + 1][intdiv($i, 2)];
                    $matches[$index]['side'] = $i % 2;
                }
                if ($matches[$index]['bye']) {
                    $matches[$index]['result'] = ['complete' => true, 'winner' => $matches[$index]['teams'][0] ? 0 : 1, 'sets' => [0, 0], 'points' => [0, 0], 'scores' => []];
                }
            }
        }
        foreach (array_keys($matches) as $index) {
            $this->advance($matches, $index);
        }
        $state['knockout'] = $matches;
        $state['knockout_pairing'] = 'cross_zones_v1';
        unset($state['knockout_layout']);
    }

    public function knockoutReady(array $state): bool
    {
        return count($state['groups']) > 0 && collect($state['groups'])->every(fn ($group) => $group['confirmed'] && $this->groupStandings($state, $group)['resolved']);
    }

    public function needsKnockoutUpdate(array $state): bool
    {
        return ! empty($state['knockout'])
            ? ($state['knockout_pairing'] ?? null) !== 'cross_zones_v1' && ! $this->hasPlay($state['knockout'])
            : ! ($state['knockout_auto_paused'] ?? false) && $this->knockoutReady($state);
    }

    private function zoneCrossings(array $state): array
    {
        $groups = array_values($state['groups']);
        $count = count($groups);
        if (! $count) {
            return [];
        }
        $order = [...array_filter(range(0, $count - 1), fn ($i) => $i % 2 === 0), ...array_filter(range(0, $count - 1), fn ($i) => $i % 2 === 1)];
        $slot = fn ($i, $place) => ['group' => $groups[$i]['id'], 'place' => $place, 'label' => $place.'.º '.$groups[$i]['name']];
        $crossings = [];
        foreach ($order as $i) {
            $opponent = $count === 1 ? 0 : ($count % 2 === 0 ? ($i ^ 1) : ($i + 1) % $count);
            $crossings[] = [$slot($i, 1), $slot($opponent, 2)];
        }
        $size = 1;
        while ($size < $count) {
            $size *= 2;
        }
        $extra = $size - $count;
        $plan = [];
        foreach ($crossings as $pair) {
            if ($extra > 0) {
                $plan[] = [$pair[0], null];
                $plan[] = [$pair[1], null];
                $extra--;
            } else {
                $plan[] = $pair;
            }
        }

        return $plan;
    }

    /** Llave visible antes de jugar, sin crear partidos que puedan llamarse ni falsos clasificados. */
    public function knockoutDisplay(array $state): array
    {
        if (! empty($state['knockout'])) {
            return $state['knockout'];
        }
        $crossings = $this->zoneCrossings($state);
        if (! count($crossings)) {
            return [];
        }
        $qualified = $this->qualifiedTeamsByGroup($state);
        $size = count($crossings) * 2;
        $matches = [];
        for ($round = 0, $width = $size / 2; $width >= 1; $round++, $width /= 2) {
            for ($i = 0; $i < $width; $i++) {
                $labels = $round === 0 ? array_map(fn ($slot) => $slot['label'] ?? 'LIBRE', $crossings[$i])
                    : ['Ganador del cruce '.($i * 2 + 1).' de la ronda anterior', 'Ganador del cruce '.($i * 2 + 2).' de la ronda anterior'];
                $planned = collect($state['knockout_layout'] ?? [])->where('round', $round)->values()->get($i);
                $teams = $round === 0 ? array_map(fn ($slot) => $slot ? ($qualified[$slot['group']][$slot['place'] - 1]['id'] ?? null) : null, $crossings[$i]) : [null, null];
                $matches[] = ['id' => $planned['id'] ?? (string) Str::uuid(), 'round' => $round, 'teams' => $teams, 'result' => null, 'preview' => true, 'seed_labels' => $labels]
                    + (isset($planned['schedule']) ? ['schedule' => $planned['schedule']] : []);
            }
        }

        return $matches;
    }

    public function finalRanking(array $state): array
    {
        $ranked = $this->rankedTeams($state);
        $ko = $state['knockout'];
        if (! count($ko) || ! (end($ko)['result']['complete'] ?? false)) {
            return [];
        }
        $places = [];
        $size = 2;
        $qualified = count(array_filter($ranked['rows'], fn ($row) => $row['group_place'] <= 2));
        while ($size < $qualified) {
            $size *= 2;
        }
        foreach ($ko as $match) {
            if (($match['bye'] ?? false) || ! ($match['result']['complete'] ?? false)) {
                continue;
            }
            $places[$match['teams'][1 - $match['result']['winner']]] = (int) ($size / (2 ** ($match['round'] + 1))) + 1;
        }
        $last = end($ko);
        $places[$last['teams'][$last['result']['winner']]] = 1;
        $rows = [];
        foreach ($ranked['rows'] as $index => $row) {
            $rows[] = $row + ['final_place' => $places[$row['id']] ?? $index + 1];
        }
        usort($rows, fn ($a, $b) => $a['final_place'] <=> $b['final_place']);

        return $rows;
    }

    public function resetKnockout(TournamentModality $modality): TeamCompetition
    {
        return $this->change($modality, function (&$state) {
            if ($this->hasPlay($state['knockout'])) {
                $this->fail('No se puede retirar la eliminación: hay resultados deportivos.');
            }
            $oldMatches = $state['knockout'];
            $state['knockout'] = [];
            unset($state['knockout_layout']);
            $layout = $this->knockoutDisplay($state);
            foreach ($layout as $i => &$planned) {
                if (isset($oldMatches[$i]['schedule'])) {
                    $planned['schedule'] = $oldMatches[$i]['schedule'];
                }
            }
            $state['knockout_layout'] = $layout;
            $state['knockout_auto_paused'] = true;
        });
    }

    private function advance(array &$matches, int $index): void
    {
        $match = $matches[$index];
        if (! isset($match['next'])) {
            return;
        }
        $winner = ($match['result']['complete'] ?? false) ? $match['teams'][$match['result']['winner']] : null;
        $next = $match['next'];
        $side = $match['side'];
        if (($matches[$next]['teams'][$side] ?? null) !== $winner && $this->hasPlay([$matches[$next]])) {
            $this->fail('La ronda siguiente ya tiene resultados.');
        }
        $matches[$next]['teams'][$side] = $winner;
    }

    public static function revision(array $match): string
    {
        return hash('sha256', json_encode($match, JSON_THROW_ON_ERROR));
    }

    public function assertCanPlay(array $match, string $rubber, bool $knockout): void
    {
        if (! in_array($rubber, TeamFivePinsRules::RUBBERS, true) || ($match['bye'] ?? false) || ($match['preview'] ?? false)
            || count(array_filter($match['teams'])) !== 2 || ! isset($match['lineups'])) {
            $this->fail('Definí los dos equipos y sus formaciones antes de llamar la partida.');
        }
        if (isset($match['result']['scores'][$rubber][0])) {
            $this->fail('La partida ya tiene resultado.');
        }
        $target = $rubber === 'relay' ? ($knockout ? 200 : 160) : ($knockout ? 120 : 100);
        $scores = $match['result']['scores'] ?? [];
        $scores[$rubber] = [$target, 0];
        app(TeamFivePinsRules::class)->result($scores, $knockout);
    }

    public function callRubber(TournamentModality $modality, string $matchId, string $rubber, int $table, string $startsAt, ?string $revision = null, ?array $markerTables = null): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($modality, $matchId, $rubber, $table, $startsAt, $revision, $markerTables) {
            [$stage, $index] = $this->locateMatch($state, $matchId);
            $match = $state[$stage][$index];
            $this->checkRevision($match, $revision);
            $this->assertCanPlay($match, $rubber, $stage === 'knockout');
            if ($table < 1 || $table > 1000) {
                $this->fail('Indicá una mesa entre 1 y 1000.');
            }
            if ($markerTables !== null && ! in_array($table, $markerTables, true)) {
                $this->fail('La mesa ya no está disponible.');
            }
            if ($markerTables === null && isset($state['table_count']) && $table > $state['table_count']) {
                $this->fail('La mesa supera la cantidad configurada para esta competencia.');
            }
            if (in_array($match['markers'][$rubber]['status'] ?? '', ['pending', 'sent'], true)) {
                $this->fail('La partida ya está enviada al marcador.');
            }
            if (($match['calls'][$rubber]['status'] ?? '') === 'called') {
                $this->fail('La partida ya fue llamada. Cancelá el llamado para cambiarla.');
            }
            $this->assertTableFree($modality, $matchId, $rubber, $table);
            $schedule = $match['schedule'] ?? [];
            foreach ($match['calls'] ?? [] as $key => $call) {
                if (($call['status'] ?? '') === 'cancelled') {
                    unset($schedule[$key]);
                }
            }
            $schedule[$rubber] = ['table' => $table, 'starts_at' => $startsAt];
            // El mismo bloqueo del torneo protege la programación y la reserva de mesa.
            $state = $this->saveSchedule($modality, $matchId, $schedule)->state;
            $state[$stage][$index]['calls'][$rubber] = ['status' => 'called', 'table' => $table, 'called_at' => now()->toIso8601String()];
        });
    }

    public function cancelRubberCall(TournamentModality $modality, string $matchId, string $rubber): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($matchId, $rubber) {
            [$stage, $index] = $this->locateMatch($state, $matchId);
            $match = $state[$stage][$index];
            if (! in_array($rubber, TeamFivePinsRules::RUBBERS, true) || isset($match['result']['scores'][$rubber][0])) {
                $this->fail('La partida ya tiene resultado o no es válida.');
            }
            if (in_array($match['markers'][$rubber]['status'] ?? '', ['pending', 'sent'], true)) {
                $this->fail('Cancelá primero el envío al marcador.');
            }
            unset($state[$stage][$index]['schedule'][$rubber]);
            $state[$stage][$index]['calls'][$rubber] = ['status' => 'cancelled'];
        });
    }

    public function recordRubber(TournamentModality $modality, string $matchId, string $rubber, array $points, ?string $revision = null): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($modality, $matchId, $rubber, $points, $revision) {
            [$stage, $index] = $this->locateMatch($state, $matchId);
            $match = $state[$stage][$index];
            $this->checkRevision($match, $revision);
            if (! in_array($rubber, TeamFivePinsRules::RUBBERS, true) || ! isset($match['lineups'])) {
                $this->fail('Guardá primero la formación del enfrentamiento.');
            }
            $scores = $match['result']['scores'] ?? [];
            $scores[$rubber] = $points;
            $state = $this->saveResult($modality, $matchId, $scores, $match['lineups'])->state;
        });
    }

    public function assertTableFree(TournamentModality $modality, string $matchId, string $rubber, int $table): void
    {
        if (in_array($table, $this->occupiedTables($modality, $matchId, $rubber), true)) {
            $this->fail('Esa mesa está ocupada por otra partida del torneo.');
        }
    }

    public function configuredTableCount(TournamentModality $modality): int
    {
        $state = TeamCompetition::where('tournament_modality_id', $modality->id)->first()?->state ?? [];

        return max(1, (int) ($state['table_count'] ?? collect([...($state['matches'] ?? []), ...($state['knockout'] ?? []), ...($state['knockout_layout'] ?? [])])->flatMap(fn ($match) => collect($match['schedule'] ?? [])->pluck('table'))->max()));
    }

    public function availableTableOptions(TournamentModality $modality, string $matchId, string $rubber, ?array $markerTables = null): array
    {
        $occupied = $this->occupiedTables($modality, $matchId, $rubber);

        return collect($markerTables ?? range(1, $this->configuredTableCount($modality)))->reject(fn ($number) => in_array((int) $number, $occupied, true))->mapWithKeys(fn ($number) => [(int) $number => 'Mesa '.$number])->all();
    }

    private function occupiedTables(TournamentModality $modality, string $matchId, string $rubber): array
    {
        $occupied = [];
        $competitions = TeamCompetition::whereHas('tournamentModality', fn ($query) => $query->where('tournament_id', $modality->tournament_id))->get();
        foreach ($competitions as $competition) {
            foreach ([...$competition->state['matches'], ...$competition->state['knockout']] as $match) {
                foreach (TeamFivePinsRules::RUBBERS as $key) {
                    if ($match['id'] === $matchId && $key === $rubber) {
                        continue;
                    }
                    if (isset($match['result']['scores'][$key][0])) {
                        continue;
                    }
                    $called = ($match['calls'][$key]['status'] ?? '') === 'called';
                    $sent = in_array($match['markers'][$key]['status'] ?? '', ['pending', 'sent'], true);
                    if ($called || $sent) {
                        $occupied[] = (int) ($match['schedule'][$key]['table'] ?? 0);
                    }
                }
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('five_quillas_matches')) {
            $occupied = [...$occupied, ...\App\Models\FiveQuillasMatch::whereHas('phase.competition', fn ($query) => $query->where('tournament_id', $modality->tournament_id))
                ->whereIn('status', ['called', 'in_progress'])->pluck('table_number')->map(fn ($number) => (int) $number)->all()];
        }

        return array_values(array_unique($occupied));
    }

    private function locateMatch(array $state, string $matchId): array
    {
        foreach (['matches', 'knockout'] as $stage) {
            foreach ($state[$stage] as $index => $match) {
                if ($match['id'] === $matchId) {
                    return [$stage, $index];
                }
            }
        }
        $this->fail('El enfrentamiento ya no existe.');
    }

    private function checkRevision(array $match, ?string $revision): void
    {
        if ($revision !== null && ! hash_equals(self::revision($match), $revision)) {
            $this->fail('Otro operador modificó el enfrentamiento. Cerrá la ventana y volvé a abrirla.');
        }
    }

    private function hasPlay(array $matches): bool
    {
        return collect($matches)->contains(fn ($match) => count(array_filter($match['result']['scores'] ?? [], fn ($pair) => isset($pair[0]))) > 0
            || collect($match['markers'] ?? [])->contains(fn ($assignment) => in_array($assignment['status'], ['pending', 'sent'], true))
            || collect($match['calls'] ?? [])->contains(fn ($call) => ($call['status'] ?? '') === 'called'));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['teams' => $message]);
    }
}
