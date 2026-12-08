<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Reglamento UMB de equipos, arts. 3 a 9. Los empates no resueltos nunca se sortean automáticamente. */
class TeamFivePinsRules
{
    public const RUBBERS = ['single_1', 'single_2', 'double', 'relay'];

    /** Entrega las distancias reglamentarias iniciales; pueden reemplazarse por la configuración del organizador. */
    public static function defaultTargets(bool $knockout): array
    {
        return ['single_1' => $knockout ? 120 : 100, 'single_2' => $knockout ? 120 : 100, 'double' => $knockout ? 120 : 100, 'relay' => $knockout ? 200 : 160];
    }

    /** Obtiene una distancia vigente sin repetir valores fijos entre validación, marcador y presentación. */
    public static function target(string $rubber, bool $knockout, array $targets = []): int
    {
        return (int) ($targets[$rubber] ?? self::defaultTargets($knockout)[$rubber]);
    }

    /**
     * Valida los marcadores de las partidas y calcula el resultado deportivo conforme a la fase.
     *
     * @param  array  $scores  Resultados por tipo de partida, expresados como pares de puntos de ambos lados.
     */
    public function result(array $scores, bool $knockout, array $targets = []): array
    {
        $sets = [0, 0];
        $points = [0, 0];
        $completed = [];
        $clean = [];
        foreach (self::RUBBERS as $index => $key) {
            $pair = $scores[$key] ?? [null, null];
            if (count($pair) !== 2) {
                $this->fail('Cada partido necesita los dos puntajes.');
            }
            if ($index === 3 && $knockout && in_array(3, $sets, true)) {
                if (filled($pair[0]) || filled($pair[1])) {
                    $this->fail('El relevo no se disputa si los tres primeros partidos terminaron 3–0.');
                }
                $clean[$key] = [null, null];

                continue;
            }
            if (blank($pair[0]) && blank($pair[1])) {
                $clean[$key] = [null, null];

                continue;
            }
            foreach ($pair as $value) {
                if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 0) {
                    $this->fail('Los puntajes deben ser enteros no negativos.');
                }
            }
            if ($knockout && $index > 0 && count($completed) < $index) {
                $this->fail('En eliminación se juega Individual 1, Individual 2, Dobles y luego Relevo.');
            }
            if (! $knockout && $index === 3 && ! isset($completed['double'])) {
                $this->fail('El relevo se juega después del dobles.');
            }
            $pair = array_map('intval', $pair);
            $target = self::target($key, $knockout, $targets);
            if (($pair[0] >= $target) === ($pair[1] >= $target)) {
                $this->fail("Para cerrar {$key}, sólo un equipo debe alcanzar {$target} puntos.");
            }
            $winner = $pair[0] >= $target ? 0 : 1;
            $sets[$winner] += $index === 3 ? 2 : 1;
            foreach ([0, 1] as $side) {
                $points[$side] += $pair[$side];
            }
            $completed[$key] = true;
            $clean[$key] = $pair;
        }
        $done = count($completed) === 4 || ($knockout && count($completed) === 3 && in_array(3, $sets, true));

        return ['scores' => $clean, 'sets' => $sets, 'points' => $points, 'complete' => $done,
            'winner' => $done ? ($sets[0] > $sets[1] ? 0 : 1) : null];
    }

    /**
     * Acumula resultados y resuelve el orden de zona mediante victorias, puntos, promedio y desempates reglamentarios.
     *
     * @param  array  $matches  Enfrentamientos de la fase o identificadores de partidas según el adaptador consumidor.
     * @param  array  $penalties  Tiros de desempate registrados por equipo y secuencia.
     */
    public function standings(array $teamIds, array $matches, array $penalties = []): array
    {
        $rows = [];
        foreach ($teamIds as $id) {
            $rows[$id] = ['id' => (int) $id, 'played' => 0, 'won' => 0, 'match_points' => 0, 'match_points_against' => 0, 'set_points' => 0, 'for' => 0, 'against' => 0];
        }
        $head = [];
        foreach ($matches as $match) {
            if (! ($match['result']['complete'] ?? false)) {
                continue;
            }
            $ids = $match['teams'];
            $result = $match['result'];
            foreach ([0, 1] as $side) {
                if (! isset($rows[$ids[$side]])) {
                    $this->fail('El resultado contiene un equipo ajeno a la zona.');
                }
                $row = &$rows[$ids[$side]];
                $row['played']++;
                $row['won'] += $result['winner'] === $side ? 1 : 0;
                $row['match_points'] += $result['sets'][$side];
                $row['match_points_against'] += $result['sets'][1 - $side];
                $row['set_points'] += $result['sets'][$side];
                $row['for'] += $result['points'][$side];
                $row['against'] += $result['points'][1 - $side];
                unset($row);
            }
            $head[min($ids).':'.max($ids)] = $ids[$result['winner']];
        }
        foreach ($rows as &$row) {
            $row['average'] = $row['against'] ? $row['for'] / $row['against'] : ($row['for'] ? INF : 0.0);
        }
        unset($row);
        $direct = fn ($a, $b): int => isset($head[min($a['id'], $b['id']).':'.max($a['id'], $b['id'])])
            ? ($head[min($a['id'], $b['id']).':'.max($a['id'], $b['id'])] === $a['id'] ? -1 : 1) : 0;
        $resolved = count(array_filter($matches, fn ($match) => $match['result']['complete'] ?? false)) === count($teamIds) * (count($teamIds) - 1) / 2;
        $ordered = [];
        $buckets = collect($rows)->groupBy('won')->sortKeysDesc();
        foreach ($buckets as $bucket) {
            $tied = $bucket->values()->all();
            if (count($tied) === 2) {
                if ($direct($tied[0], $tied[1]) === 0) {
                    $resolved = false;
                }
                usort($tied, $direct);
            } elseif (count($tied) > 2) {
                $setBuckets = collect($tied)->groupBy('set_points')->sortKeysDesc();
                $tied = [];
                foreach ($setBuckets as $setBucket) {
                    $same = $setBucket->values()->all();
                    if (count($same) === 2) {
                        if ($direct($same[0], $same[1]) === 0) {
                            $resolved = false;
                        }
                        usort($same, $direct);
                    } elseif (count($same) > 2) {
                        if (count($same) !== 3) {
                            $resolved = false;
                        } elseif (count(array_unique(array_column($same, 'average'))) === 1) {
                            $vectors = [];
                            foreach ($same as $row) {
                                $shots = $penalties[$row['id']] ?? [];
                                foreach ($shots as $shot) {
                                    if (filter_var($shot, FILTER_VALIDATE_INT) === false || (int) $shot < 0) {
                                        $this->fail('Los tiros de desempate deben ser enteros no negativos.');
                                    }
                                }
                                $shots = array_map('intval', $shots);
                                $vectors[$row['id']] = count($shots) >= 4 ? [array_sum(array_slice($shots, 0, 4)), ...array_slice($shots, 4)] : null;
                            }
                            $compare = function ($a, $b) use ($vectors, &$resolved): int {
                                $one = $vectors[$a['id']];
                                $two = $vectors[$b['id']];
                                if ($one === null || $two === null) {
                                    $resolved = false;

                                    return 0;
                                }
                                for ($i = 0; $i < min(count($one), count($two)); $i++) {
                                    if ($one[$i] !== $two[$i]) {
                                        return $two[$i] <=> $one[$i];
                                    }
                                }
                                $resolved = false;

                                return 0;
                            };
                            usort($same, $compare);
                        } else {
                            // Art. 6 c: el promedio define el tercero; el duelo directo define primero y segundo.
                            $minimum = min(array_column($same, 'average'));
                            $lowest = array_values(array_filter($same, fn ($row) => $row['average'] === $minimum));
                            if (count($lowest) === 2) {
                                usort($lowest, $direct);
                            }
                            $third = end($lowest);
                            $top = array_values(array_filter($same, fn ($row) => $row['id'] !== $third['id']));
                            usort($top, $direct);
                            $same = [...$top, $third];
                        }
                    }
                    $tied = [...$tied, ...$same];
                }
            }
            $ordered = [...$ordered, ...$tied];
        }
        foreach ($ordered as $index => &$row) {
            $row['place'] = $resolved ? $index + 1 : null;
        }

        return ['rows' => $ordered, 'resolved' => $resolved];
    }

    /**
     * Construye el orden de ingreso de posiciones para una llave del tamaño indicado.
     */
    public function seedOrder(int $size): array
    {
        if ($size === 8) {
            return [1, 8, 5, 4, 3, 6, 7, 2];
        }
        $seeds = [1, 2];
        for ($n = 4; $n <= $size; $n *= 2) {
            $next = [];
            foreach ($seeds as $seed) {
                $next[] = $seed;
                $next[] = $n + 1 - $seed;
            } $seeds = $next;
        }

        return $seeds;
    }

    /**
     * Interrumpe la operación con un error de validación que puede presentar el formulario consumidor.
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['teams' => $message]);
    }
}
