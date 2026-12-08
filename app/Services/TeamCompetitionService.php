<?php

namespace App\Services;

use App\Models\TeamCompetition;
use App\Models\Tournament;
use App\Models\TournamentModality;
use App\Models\TournamentSlot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Valida y persiste las reglas y transiciones del formato por equipos dentro de transacciones del torneo. */
class TeamCompetitionService
{
    /**
     * Obtiene la programación vigente de una partida; un llamado cancelado no conserva mesa ni horario visibles.
     */
    public static function rubberSchedule(array $match, string $rubber): ?array
    {
        return ($match['calls'][$rubber]['status'] ?? '') === 'cancelled' ? null : ($match['schedule'][$rubber] ?? null);
    }

    /**
     * Determina el horario del llamado usando la programación o la zona horaria del cliente.
     */
    public static function callStartsAt(array $match, string $rubber): string
    {
        return self::rubberSchedule($match, $rubber)['starts_at'] ?? now()->timezone(config('cliente.zona_horaria', 'America/Argentina/Buenos_Aires'))->startOfMinute()->format('Y-m-d H:i:s');
    }

    /**
     * Obtiene las inscripciones aprobadas y sus integrantes para validar los participantes de competencia.
     */
    public function teams(TournamentModality $modality)
    {
        return $modality->registrations()->where('status', 'aprobado')->with('participants.player')->get()->keyBy('id');
    }

    /** Obtiene los parámetros comunes de una fase, usando las distancias reglamentarias sólo como valores iniciales. */
    public static function phaseConfiguration(array $state, bool $knockout): CompetitionPhaseConfiguration
    {
        $tables = $state['table_count'] ?? collect([...($state['matches'] ?? []), ...($state['knockout'] ?? [])])->flatMap(fn ($match) => collect($match['schedule'] ?? [])->pluck('table'))->max();

        return CompetitionPhaseConfiguration::fromArray($state['phase_settings'][$knockout ? 'knockout' : 'zones'] ?? [], [
            'targets' => TeamFivePinsRules::defaultTargets($knockout), 'tables' => max(1, (int) $tables),
        ]);
    }

    /**
     * Guarda distancias y planificación de ambas fases sin reinterpretar partidas que ya comenzaron.
     *
     * @param  array  $settings  Parámetros comunes de zones y knockout: targets, tiempos, capacidad e inicio.
     */
    public function saveConfiguration(TournamentModality $modality, array $settings): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($settings): void {
            foreach (['zones' => 'matches', 'knockout' => 'knockout'] as $phase => $stage) {
                $before = self::phaseConfiguration($state, $phase === 'knockout');
                $config = CompetitionPhaseConfiguration::fromArray($settings[$phase] ?? [], $before->toArray());
                if ($config->targets['relay'] % 4 !== 0) {
                    $this->fail('La distancia del relevo debe ser divisible por cuatro para conservar los cambios de jugador.');
                }
                if ($config->targets !== $before->targets && $this->hasPlay($state[$stage])) {
                    $this->fail('No se puede cambiar la distancia de una fase que tiene partidas llamadas o resultados.');
                }
                $reserved = collect($state[$stage])->flatMap(fn ($match) => collect($match['calls'] ?? [])->where('status', 'called')->pluck('table'))->max();
                if ($reserved && $config->tables < $reserved) {
                    $this->fail('La cantidad de mesas no puede excluir una mesa que ya está reservada.');
                }
                $state['phase_settings'][$phase] = $config->toArray();
                foreach ($state[$stage] as &$match) {
                    $match['targets'] = $config->targets;
                }
                unset($match);
            }
            $state['table_count'] = max($state['phase_settings']['zones']['tables'], $state['phase_settings']['knockout']['tables']);
        });
    }

    /** Sugiere horarios a partir de inicio, duración, descanso y capacidad; el organizador confirma cada programación. */
    public function suggestedSchedule(array $state, array $match): array
    {
        $knockout = isset($match['round']);
        $config = self::phaseConfiguration($state, $knockout);
        if (! $config->startsAt) {
            return [];
        }
        $matches = $knockout ? $this->knockoutDisplay($state) : $state['matches'];
        $index = array_search($match['id'], array_column($matches, 'id'), true);
        $offset = $knockout ? (int) $match['round'] * 4 : (int) $index * ((int) ceil(3 / $config->tables) + 1);
        $schedule = [];
        foreach (TeamFivePinsRules::RUBBERS as $i => $rubber) {
            $wave = $knockout ? $i : ($rubber === 'relay' ? (int) ceil(3 / $config->tables) : intdiv($i, $config->tables));
            $schedule[$rubber] = ['starts_at' => $config->startForWave($offset + $wave)];
        }

        return $schedule;
    }

    /**
     * Aplica una modificación dentro del bloqueo transaccional del torneo y sincroniza su grilla derivada.
     *
     * @param  callable  $change  Operación del consumidor ejecutada bajo las validaciones y el bloqueo del servicio.
     */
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

    /**
     * Valida y guarda las zonas preliminares evitando equipos repetidos y modificaciones después del inicio.
     *
     * @param  array  $rows  Filas normalizadas recibidas del formulario para validar y almacenar.
     */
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
            $state = ['groups' => $groups, 'matches' => [], 'knockout' => [], 'seed_order' => [], 'table_count' => $state['table_count'] ?? null, 'phase_settings' => $state['phase_settings'] ?? [], 'publication' => $state['publication'] ?? null];
        });
    }

    /**
     * Confirma las zonas seleccionadas, asigna su horario y genera sus enfrentamientos deportivos.
     */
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
                        $state['matches'][] = ['id' => (string) Str::uuid(), 'group_id' => $group['id'], 'teams' => [$group['teams'][$i], $group['teams'][$j]], 'targets' => self::phaseConfiguration($state, false)->targets, 'result' => null];
                    }
                }
            }
        });
    }

    /**
     * Valida formaciones y resultados, almacena el enfrentamiento y propaga el ganador cuando corresponde.
     *
     * @param  array  $scores  Resultados por tipo de partida, expresados como pares de puntos de ambos lados.
     * @param  array  $lineups  Formación de cada lado: individuales y parejas en 0..3; orden de relevo en 4..7.
     * @param  ?array  $markerResult  Resultado remoto con identificador de asignación, partida y par de puntos confirmados.
     */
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
            $result = app(TeamFivePinsRules::class)->result($scores, $stage === 'knockout', $match['targets'] ?? []);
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

    /**
     * Calcula la clasificación de una zona mediante las reglas deportivas, incluyendo desempates.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     * @param  array  $group  Configuración de la zona con integrantes, confirmación y desempates.
     */
    public function groupStandings(array $state, array $group): array
    {
        return app(TeamFivePinsRules::class)->standings($group['teams'], array_values(array_filter($state['matches'], fn ($match) => $match['group_id'] === $group['id'])), $group['penalties'] ?? []);
    }

    /**
     * Devuelve únicamente las clasificaciones confirmadas y resueltas para completar los cruces progresivamente.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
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

    /**
     * Actualiza horarios de partidas conservando las reservas válidas y evitando conflictos de mesa.
     *
     * @param  array  $schedule  Programación por partida con fecha, hora y mesa cuando ya está reservada.
     */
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

    /**
     * Ordena los equipos por puesto de zona y criterios deportivos, sin cambiar los cruces entre zonas.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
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

    /**
     * Prepara la eliminación cuando las zonas y sus desempates están completos.
     */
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

    /**
     * Completa la grilla definitiva desde los cruces entre zonas y conserva identificadores y horarios anticipados.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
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
                $matches[] = ['id' => $planned['id'] ?? (string) Str::uuid(), 'round' => $round, 'teams' => $teams, 'targets' => self::phaseConfiguration($state, true)->targets, 'result' => null, 'bye' => $round === 0 && count(array_filter($teams)) === 1]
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

    /**
     * Indica si todas las zonas confirmadas tienen clasificación deportiva resuelta.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
    public function knockoutReady(array $state): bool
    {
        return count($state['groups']) > 0 && collect($state['groups'])->every(fn ($group) => $group['confirmed'] && $this->groupStandings($state, $group)['resolved']);
    }

    /**
     * Detecta una grilla pendiente de completar o migrar sin reconstruir partidos que ya comenzaron.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
    public function needsKnockoutUpdate(array $state): bool
    {
        return ! empty($state['knockout'])
            ? ($state['knockout_pairing'] ?? null) !== 'cross_zones_v1' && ! $this->hasPlay($state['knockout'])
            : ! ($state['knockout_auto_paused'] ?? false) && $this->knockoutReady($state);
    }

    /**
     * Genera los cruces primero contra segundo de otra zona, contemplando cantidades variables y pases libres.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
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
                $matches[] = ['id' => $planned['id'] ?? (string) Str::uuid(), 'round' => $round, 'teams' => $teams, 'targets' => self::phaseConfiguration($state, true)->targets, 'result' => null, 'preview' => true, 'seed_labels' => $labels]
                    + (isset($planned['schedule']) ? ['schedule' => $planned['schedule']] : []);
            }
        }

        return $matches;
    }

    /**
     * Calcula las posiciones finales a partir de la eliminación terminada y la clasificación deportiva de zonas.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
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

    /**
     * Retira una eliminación sin juego y conserva su programación para una posterior preparación.
     */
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

    /**
     * Propaga el ganador de un enfrentamiento terminado al lugar correspondiente de la ronda siguiente.
     *
     * @param  array  $matches  Enfrentamientos de la fase o identificadores de partidas según el adaptador consumidor.
     */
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

    /**
     * Calcula una huella del enfrentamiento para detectar formularios desactualizados antes de modificarlo.
     */
    public static function revision(array $match): string
    {
        return hash('sha256', json_encode($match, JSON_THROW_ON_ERROR));
    }

    /**
     * Comprueba equipos, formación, estado y secuencia deportiva antes de permitir el llamado de una partida.
     */
    public function assertCanPlay(array $match, string $rubber, bool $knockout): void
    {
        if (! in_array($rubber, TeamFivePinsRules::RUBBERS, true) || ($match['bye'] ?? false) || ($match['preview'] ?? false)
            || count(array_filter($match['teams'])) !== 2 || ! isset($match['lineups'])) {
            $this->fail('Definí los dos equipos y sus formaciones antes de llamar la partida.');
        }
        if (isset($match['result']['scores'][$rubber][0])) {
            $this->fail('La partida ya tiene resultado.');
        }
        $target = TeamFivePinsRules::target($rubber, $knockout, $match['targets'] ?? []);
        $scores = $match['result']['scores'] ?? [];
        $scores[$rubber] = [$target, 0];
        app(TeamFivePinsRules::class)->result($scores, $knockout, $match['targets'] ?? []);
    }

    /**
     * Valida revisión y disponibilidad, reserva una mesa e inicia el llamado de una partida dentro del torneo.
     *
     * @param  ?array  $markerTables  Mesas habilitadas por el marcador; null permite trabajar sin vínculo remoto.
     */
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
            if (isset($state['phase_settings']) && $state['phase_settings'] && $table > self::phaseConfiguration($state, $stage === 'knockout')->tables) {
                $this->fail('La mesa supera la cantidad configurada para esta fase.');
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

    /**
     * Cancela el llamado de una partida y retira su mesa y horario conservando los demás partidos.
     */
    public function cancelRubberCall(TournamentModality $modality, string $matchId, string $rubber, ?string $revision = null): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($matchId, $rubber, $revision) {
            [$stage, $index] = $this->locateMatch($state, $matchId);
            $match = $state[$stage][$index];
            $this->checkRevision($match, $revision);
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

    /**
     * Combina el resultado de una partida con los ya guardados y valida la revisión del enfrentamiento.
     */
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

    /**
     * Reinicia una partida guardada aplicando la política común y recalculando sólo sus dependencias deportivas.
     *
     * @param  TournamentModality  $modality  Configuración autorizada que contiene el enfrentamiento.
     * @param  string  $matchId  Identificador persistido del enfrentamiento.
     * @param  string  $rubber  Partida interna: individual, parejas o relevo.
     * @param  ?string  $revision  Huella del formulario; rechaza modificaciones de otro operador.
     */
    public function resetRubberResult(TournamentModality $modality, string $matchId, string $rubber, ?string $revision = null): TeamCompetition
    {
        return $this->change($modality, function (&$state) use ($matchId, $rubber, $revision): void {
            [$stage, $index] = $this->locateMatch($state, $matchId);
            $match = $state[$stage][$index];
            $this->checkRevision($match, $revision);
            $done = in_array($rubber, TeamFivePinsRules::RUBBERS, true) && isset($match['result']['scores'][$rubber][0]);
            CompetitionMatchOperations::assertResettable($done ? 'completed' : 'pending', (bool) ($match['bye'] ?? false), 'teams');

            // La secuencia del reglamento determina qué partidas internas dependen de la que se retira.
            $following = $stage === 'knockout'
                ? array_slice(TeamFivePinsRules::RUBBERS, array_search($rubber, TeamFivePinsRules::RUBBERS, true) + 1)
                : ($rubber === 'double' ? ['relay'] : []);
            foreach ($following as $key) {
                CompetitionMatchOperations::assertDependentsUnplayed(
                    isset($match['result']['scores'][$key][0]) || ($match['calls'][$key]['status'] ?? '') === 'called'
                    || in_array($match['markers'][$key]['status'] ?? '', ['pending', 'sent'], true), 'teams');
            }

            if ($stage === 'matches') {
                CompetitionMatchOperations::assertDependentsUnplayed($this->hasPlay($state['knockout']), 'teams');
                if ($state['knockout']) {
                    // Sólo se conserva la planificación: los clasificados se vuelven a obtener desde las zonas.
                    $state['knockout_layout'] = array_map(fn ($item) => array_intersect_key($item, array_flip(['id', 'round', 'schedule'])), $state['knockout']);
                    $state['knockout'] = [];
                }
            } else {
                // Las rondas posteriores no iniciadas pierden exclusivamente el ingreso derivado del ganador retirado.
                $source = $index;
                $destinations = [];
                while (isset($state['knockout'][$source]['next'])) {
                    $next = $state['knockout'][$source]['next'];
                    CompetitionMatchOperations::assertDependentsUnplayed($this->hasPlay([$state['knockout'][$next]]), 'teams');
                    $destinations[] = [$next, $state['knockout'][$source]['side']];
                    $source = $next;
                }
                foreach ($destinations as [$next, $side]) {
                    $state['knockout'][$next]['teams'][$side] = null;
                    $state['knockout'][$next]['result'] = null;
                    unset($state['knockout'][$next]['lineups'], $state['knockout'][$next]['calls'], $state['knockout'][$next]['markers']);
                }
            }

            $scores = $match['result']['scores'];
            unset($scores[$rubber]);
            $state[$stage][$index]['result'] = app(TeamFivePinsRules::class)->result($scores, $stage === 'knockout', $match['targets'] ?? []);
            unset($state[$stage][$index]['markers'][$rubber], $state[$stage][$index]['calls'][$rubber], $state[$stage][$index]['schedule'][$rubber]['table']);
        });
    }

    /**
     * Impide reservar una mesa ocupada por otra partida vigente del mismo torneo.
     */
    public function assertTableFree(TournamentModality $modality, string $matchId, string $rubber, int $table): void
    {
        if (in_array($table, $this->occupiedTables($modality, $matchId, $rubber), true)) {
            $this->fail('Esa mesa está ocupada por otra partida del torneo.');
        }
    }

    /**
     * Obtiene la cantidad de mesas configurada para la competencia activa.
     */
    public function configuredTableCount(TournamentModality $modality): int
    {
        $state = TeamCompetition::where('tournament_modality_id', $modality->id)->first()?->state ?? [];

        return max(1, (int) ($state['table_count'] ?? collect([...($state['matches'] ?? []), ...($state['knockout'] ?? []), ...($state['knockout_layout'] ?? [])])->flatMap(fn ($match) => collect($match['schedule'] ?? [])->pluck('table'))->max()));
    }

    /**
     * Construye las opciones de mesas filtrando las ocupadas y, si existe vínculo, las disponibles en el marcador.
     *
     * @param  ?array  $markerTables  Mesas habilitadas por el marcador; null permite trabajar sin vínculo remoto.
     */
    public function availableTableOptions(TournamentModality $modality, string $matchId, string $rubber, ?array $markerTables = null): array
    {
        $occupied = $this->occupiedTables($modality, $matchId, $rubber);

        $state = TeamCompetition::where('tournament_modality_id', $modality->id)->first()?->state ?? [];
        if (! empty($state['phase_settings'])) {
            [$stage] = $this->locateMatch($state, $matchId);
            $limit = self::phaseConfiguration($state, $stage === 'knockout')->tables;
            $markerTables = array_values(array_intersect($markerTables ?? range(1, $limit), range(1, $limit)));
        }

        return collect($markerTables ?? range(1, $this->configuredTableCount($modality)))->reject(fn ($number) => in_array((int) $number, $occupied, true))->mapWithKeys(fn ($number) => [(int) $number => 'Mesa '.$number])->all();
    }

    /**
     * Reúne las reservas activas excluyendo la partida que está siendo modificada.
     */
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

    /**
     * Localiza la fase y el índice de un enfrentamiento persistido o rechaza un identificador inválido.
     *
     * @param  array  $state  Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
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

    /**
     * Rechaza una operación si el enfrentamiento cambió desde que se abrió el formulario.
     */
    public function checkRevision(array $match, ?string $revision): void
    {
        if ($revision !== null && ! hash_equals(self::revision($match), $revision)) {
            $this->fail('Otro operador modificó el enfrentamiento. Cerrá la ventana y volvé a abrirla.');
        }
    }

    /**
     * Detecta resultados, llamados o envíos que impiden reconstruir una fase deportiva.
     *
     * @param  array  $matches  Enfrentamientos de la fase o identificadores de partidas según el adaptador consumidor.
     */
    private function hasPlay(array $matches): bool
    {
        return collect($matches)->contains(fn ($match) => count(array_filter($match['result']['scores'] ?? [], fn ($pair) => isset($pair[0]))) > 0
            || collect($match['markers'] ?? [])->contains(fn ($assignment) => in_array($assignment['status'], ['pending', 'sent'], true))
            || collect($match['calls'] ?? [])->contains(fn ($call) => ($call['status'] ?? '') === 'called'));
    }

    /**
     * Interrumpe la operación con un error de validación que puede presentar el formulario consumidor.
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['teams' => $message]);
    }
}
