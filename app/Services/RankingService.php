<?php

namespace App\Services;

use App\Models\Category;
use App\Models\GeneralRanking;
use App\Models\Player;
use App\Models\RankingHistory;
use App\Models\RankingSpecialPosition;
use App\Models\Tournament;
use App\Models\TournamentRegistration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Servicio RankingService: concentra las operaciones reutilizables de su responsabilidad de dominio. */
class RankingService
{
    /**
     * Devuelve la colección formateada para el ranking general.
     */
    public static function getGeneralRanking(?string $category = null, ?string $search = null): Collection
    {
        // 1) Últimos 4 torneos que afectan ranking
        /*$torneos = Tournament::query()
            ->whereHas('type', fn ($q) => $q->where('affects_ranking', true))
            ->where('end_date', '<=', now())
            ->orderByDesc('end_date') // ajustá al campo de fecha real
            ->take(4)
            ->pluck('id'); */

        $torneos = collect();

        foreach ([1, 2, 3, 4] as $stage) {
            $torneo = Tournament::query()
                ->whereHas('discipline', fn ($q) => $q->where('code', 'five_quillas'))
                ->whereHas('type', fn ($q) => $q->where('affects_ranking', true))
                ->where('stage_number', $stage)
                ->where('end_date', '<=', now())
                ->orderByDesc('end_date') // toma el más reciente de esa etapa
                ->first();

            if ($torneo) {
                $torneos->push($torneo->id);
            }
        }

        if ($torneos->isEmpty()) {
            return collect();
        }

        // 2) Inscripciones de esos torneos
        $regs = TournamentRegistration::query()
            ->with([
                'player.club.city.state.federation',
                'player.category',
                'participants.player.club.city.state.federation',
                'participants.player.category',
                'tournamentInstance',
            ])
            ->whereIn('tournament_id', $torneos)
            ->get();

        // 3) Jugadores con puntos en alguno de los torneos seleccionados
        $jugadores = Player::query()
            ->whereHas('tournamentRegistrationParticipations.registration', function ($q) use ($torneos) {
                $q->whereIn('tournament_id', $torneos)
                    ->where(fn ($query) => $query->where('points', '>', 0)->orWhere('penalty_points', '>', 0));
            })
            ->with(['club.city.state.federation', 'category'])
            ->get();

        // Ranking anterior:
        // Es la fotografía del ranking final guardada al terminar
        // la Etapa 4 de la temporada anterior.

        $selectedTournaments = Tournament::query()
            ->findMany($torneos);

        $latestTournament = $selectedTournaments
            ->sortByDesc('end_date')
            ->first();

        $currentSeason = $latestTournament->end_date->year;

        $stage4Tournament = $selectedTournaments
            ->firstWhere('stage_number', 4);

        $isSeasonClosed = $stage4Tournament
            && $stage4Tournament->end_date->year === $currentSeason;

        // Límites reglamentarios configurables
        $masterMaxRG = (int) config('ranking.master_max_rg', 16);
        $nationalMinRG = $masterMaxRG + 1;
        $nationalMaxRGNormal = (int) config('ranking.national_max_rg', 48);
        $nationalMaxRGAfterStage4 = (int) config('ranking.national_max_rg_after_stage_4', 46);

        $previousSeason = $currentSeason - 1;

        $rankingAnterior = RankingHistory::where('season', $previousSeason)
            ->pluck('RG', 'player_id');

        // 4) Construir estructura por jugador
        $ranking = $jugadores->map(function ($player) use ($regs, $torneos, $rankingAnterior) {

            // Inscripciones del jugador en los 4 torneos seleccionados
            $items = $regs->filter(fn (TournamentRegistration $registration): bool => in_array(
                (int) $player->id,
                $registration->participantIds(),
                true,
            ));

            // Ordenar por el orden de los torneos seleccionados
            $ordenados = collect($torneos)->map(fn ($tid) => $items->firstWhere('tournament_id', $tid));

            // A. Suma total de puntos obtenidos en las 4 etapas
            $puntos_brutos = $ordenados->sum(fn ($r) => $r?->points ?? 0);

            // B. Suma total de penalizaciones (multas)
            $multas = $ordenados->sum(fn ($r) => $r?->penalty_points ?? 0);

            // C. TOTAL NETO: El primer criterio de ordenación (Puntos - Multas)
            $total_neto = $puntos_brutos - $multas;

            return [
                'player' => $player,
                'total' => $total_neto,
                'total_penalties' => $multas,
                // Guardamos las instancias (valores numéricos de posición)
                'posiciones' => $ordenados->map(fn ($r) => $r?->tournamentInstance?->instance ?? 0),
                'detalle' => $ordenados->map(fn ($r) => [
                    'description' => $r?->tournamentInstance?->description ?? null,
                    'penalty' => $r?->penalty_points ?? null,
                    'ptos' => $r?->points ?? null,
                ]),
                'previous_rank' => $rankingAnterior[$player->id] ?? PHP_INT_MAX,
            ];
        });

        // 5) Ordenar según reglas:
        // 1) mayor total
        // 2) mejor posición (mayor instance)
        // 3) segunda mejor, etc.
        // --- Paso 5: Ordenar el ranking ---
        $rankingOrdenado = $ranking->sort(function ($a, $b) {
            // 1) Primero comparamos el total neto
            if ($a['total'] !== $b['total']) {
                return $b['total'] <=> $a['total'];
            }

            // 2) DESEMPATE: Mejor posición absoluta (Lógica K.ESIMO.MAYOR)
            // Extraemos las posiciones, filtramos nulos y las ORDENAMOS de mejor a peor
            // Nota: Se usa sortDesc() porque en tu lógica una instancia mayor es un mejor puesto.
            $mejoresA = collect($a['posiciones'])->filter()->sortDesc()->values();
            $mejoresB = collect($b['posiciones'])->filter()->sortDesc()->values();

            // Comparamos las mejores posiciones una por una
            for ($i = 0; $i < 4; $i++) {
                $valA = $mejoresA->get($i, 0); // Toma el mejor resultado de A
                $valB = $mejoresB->get($i, 0); // Toma el mejor resultado de B

                if ($valA !== $valB) {
                    return $valB <=> $valA; // El que tenga la mejor posición absoluta queda arriba
                }
            }

            return $a['previous_rank'] <=> $b['previous_rank'];
        })->values();

        /*
        |--------------------------------------------------------------------------
        | Campeonato Argentino de Primera Categoría
        |--------------------------------------------------------------------------
        */

        $specialPosition = null;

        if ($isSeasonClosed) {
            $specialPosition = RankingSpecialPosition::query()
                ->where('season', $currentSeason)
                ->first();
        }

        if ($specialPosition) {

            $championId = (int) $specialPosition->champion_player_id;
            $runnerUpId = (int) $specialPosition->runner_up_player_id;

            $championItem = $rankingOrdenado
                ->first(fn ($item) => (int) $item['player']->id === $championId);

            $runnerUpItem = $rankingOrdenado
                ->first(fn ($item) => (int) $item['player']->id === $runnerUpId);

            if (! $championItem) {
                $player = Player::query()
                    ->with(['club.city.state.federation', 'category'])
                    ->find($championId);

                if ($player) {
                    $championItem = [
                        'player' => $player,
                        'total' => 0,
                        'total_penalties' => 0,
                        'posiciones' => collect([0, 0, 0, 0]),
                        'detalle' => collect([
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                        ]),
                        'previous_rank' => $rankingAnterior[$player->id] ?? PHP_INT_MAX,
                    ];
                }
            }

            if (! $runnerUpItem) {
                $player = Player::query()
                    ->with(['club.city.state.federation', 'category'])
                    ->find($runnerUpId);

                if ($player) {
                    $runnerUpItem = [
                        'player' => $player,
                        'total' => 0,
                        'total_penalties' => 0,
                        'posiciones' => collect([0, 0, 0, 0]),
                        'detalle' => collect([
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                            ['description' => null, 'penalty' => null, 'ptos' => null],
                        ]),
                        'previous_rank' => $rankingAnterior[$player->id] ?? PHP_INT_MAX,
                    ];
                }
            }

            if ($championItem && $runnerUpItem) {

                $restoRanking = $rankingOrdenado
                    ->reject(function ($item) use ($championId, $runnerUpId) {
                        $playerId = (int) $item['player']->id;

                        return $playerId === $championId
                            || $playerId === $runnerUpId;
                    })
                    ->values();

                $primerosNacionalesBase = $restoRanking
                    ->take($nationalMaxRGAfterStage4);

                $desdeSiguiente = $restoRanking
                    ->skip($nationalMaxRGAfterStage4);

                $rankingOrdenado = $primerosNacionalesBase
                    ->concat([
                        $championItem,
                        $runnerUpItem,
                    ])
                    ->concat($desdeSiguiente)
                    ->values();
            }
        }

        $nationalMaxRG = ($isSeasonClosed && ! $specialPosition)
            ? $nationalMaxRGAfterStage4
            : $nationalMaxRGNormal;

        // 6) Agregar RG y RC
        $rankingFinal = $rankingOrdenado->map(function ($item, $index) use (
            $rankingOrdenado,
            $nationalMaxRG,
            $masterMaxRG,
            $nationalMinRG
        ) {
            $player = $item['player'];

            // Ranking general
            $item['RG'] = $index + 1;

            // Calcular categoría según RG
            if ($item['RG'] <= $masterMaxRG) {
                $item['nivel'] = 'M';
            } elseif (
                $item['RG'] >= $nationalMinRG
                && $item['RG'] <= $nationalMaxRG
            ) {
                $item['nivel'] = 'N';
            } else {
                $item['nivel'] = $player->category?->code;
            }

            // Calcular RC dentro de cada categoría
            $item['RC'] = $rankingOrdenado
                ->map(function ($r, $i) use (
                    $nationalMaxRG,
                    $masterMaxRG,
                    $nationalMinRG
                ) {
                    $rg = $i + 1;

                    if ($rg <= $masterMaxRG) {
                        $nivel = 'M';
                    } elseif (
                        $rg >= $nationalMinRG
                        && $rg <= $nationalMaxRG
                    ) {
                        $nivel = 'N';
                    } else {
                        $nivel = $r['player']->category?->code;
                    }

                    return [
                        'nivel' => $nivel,
                        'index' => $i,
                    ];
                })
                ->filter(fn ($r) => $r['nivel'] === $item['nivel'])
                ->pluck('index')
                ->search($index) + 1;

            return $item;
        });

        // 7) Formato final para tabla
        $data = $rankingFinal->map(function ($item) {

            $player = $item['player'];

            $detalle = collect($item['detalle']);

            return [
                // Relacion con Player
                'player_id' => $player->id,

                // Ranking
                'RG' => $item['RG'],
                'RC' => $item['RC'],

                // Datos deportivos
                'category' => $item['nivel'],

                // Datos del jugador
                'last_name' => $player->last_name,
                'first_name' => $player->first_name,
                'club' => $player->club?->name ?? null,
                'fed' => $player->club?->city?->state?->federation?->short_name ?? 'SIN FED',

                // Puntos
                'total_puntos' => $item['total'],
                'total_penalties' => $item['total_penalties'] ?? 0,

                // Detalle de las etapas
                'pos_1' => $detalle->get(0)['description'] ?? null,
                'pen_1' => $detalle->get(0)['penalty'] ?? null,
                'ptos_1' => $detalle->get(0)['ptos'] ?? null,

                'pos_2' => $detalle->get(1)['description'] ?? null,
                'pen_2' => $detalle->get(1)['penalty'] ?? null,
                'ptos_2' => $detalle->get(1)['ptos'] ?? null,

                'pos_3' => $detalle->get(2)['description'] ?? null,
                'pen_3' => $detalle->get(2)['penalty'] ?? null,
                'ptos_3' => $detalle->get(2)['ptos'] ?? null,

                'pos_4' => $detalle->get(3)['description'] ?? null,
                'pen_4' => $detalle->get(3)['penalty'] ?? null,
                'ptos_4' => $detalle->get(3)['ptos'] ?? null,
            ];
        });

        // --- APLICAR FILTROS MANUALMENTE ---

        // Filtrar por Categoría (SelectFilter)
        if ($category) {
            $data = $data->where('category', $category);
        }

        // Filtrar por Búsqueda (Searchable)
        if ($search) {
            $search = strtolower($search);
            $data = $data->filter(function ($item) use ($search) {
                return str_contains(strtolower($item['last_name'] ?? ''), $search) ||
                    str_contains(strtolower($item['club'] ?? ''), $search);
            });
        }

        return $data->values(); // Resetear índices para evitar problemas de renderizado
    }

    /**
     * Actualiza el ranking general a partir de los resultados y movimientos deportivos vigentes.
     */
    public static function syncGeneralRanking(): void
    {
        /*
        * Guardamos el Ranking General actualmente publicado antes
        * de calcular y reemplazarlo.
        *
        * Esto nos permite detectar cambios temporales de categoría:
        * S -> N, N -> M, M -> N, N -> S, etc.
        */
        $previousRanking = GeneralRanking::query()
            ->get()
            ->keyBy('player_id');

        /*
        * Calculamos completamente el nuevo ranking.
        * Todavía no modificamos general_rankings.
        */
        $data = self::getGeneralRanking();

        /*
        * Seguridad 1:
        * nunca vaciar el ranking si el cálculo no produjo jugadores.
        */
        if ($data->isEmpty()) {
            throw new \RuntimeException(
                'No se puede sincronizar el Ranking General porque el cálculo devolvió 0 jugadores.'
            );
        }

        /*
        * Seguridad 2:
        * todas las filas deben estar vinculadas a un jugador.
        */
        if ($data->contains(fn ($row) => empty($row['player_id']))) {
            throw new \RuntimeException(
                'No se puede sincronizar el Ranking General porque existen filas sin player_id.'
            );
        }

        /*
        * Determinamos la temporada vigente a partir del torneo de ranking
        * finalizado más reciente.
        */
        $latestRankingTournament = Tournament::query()
            ->whereHas('discipline', fn ($q) => $q->where('code', 'five_quillas'))
            ->whereHas(
                'type',
                fn ($q) => $q->where('affects_ranking', true)
            )
            ->whereIn('stage_number', [1, 2, 3, 4])
            ->where('end_date', '<=', now())
            ->orderByDesc('end_date')
            ->first();

        if (! $latestRankingTournament) {
            throw new \RuntimeException(
                'No se puede determinar la temporada vigente del Ranking General.'
            );
        }

        $season = (int) \Carbon\Carbon::parse(
            $latestRankingTournament->end_date
        )->year;

        /*
        * El Ranking General puede recalcularse mientras se están cargando
        * los resultados de una etapa.
        *
        * Sin embargo, los cambios temporales de categoría (M/N) solamente
        * deben incorporarse al historial cuando TODOS los jugadores con
        * inscripción aprobada tengan asignada una instancia/posición.
        *
        * Los ausentes o jugadores que abandonaron también deben tener una
        * instancia asignada (AUSENTE / ABANDONO, 0 puntos), por lo que un
        * tournament_instance_id NULL significa que ese resultado todavía
        * no fue procesado.
        */
        $hasPendingStageResults = TournamentRegistration::query()
            ->where('tournament_id', $latestRankingTournament->id)
            ->whereIn('status', ['aprobado', 'ausente'])
            ->whereNull('tournament_instance_id')
            ->exists();

        $stageResultsComplete = ! $hasPendingStageResults;

        /*
        * La fecha efectiva de los cambios temporales de categoría
        * producidos por el Ranking General es la fecha de finalización
        * de la etapa que origina la actualización.
        *
        * El historial se registra solamente cuando todos los resultados
        * de la etapa están completos, pero reglamentariamente el cambio
        * tiene vigencia desde end_date del torneo.
        */
        $effectiveDate = \Carbon\Carbon::parse(
            $latestRankingTournament->end_date
        )->toDateString();

        /*
        * Cargamos jugadores y categorías una sola vez para evitar
        * consultas repetitivas dentro de la transacción.
        */

        $historyService = new PlayerCategoryHistoryService;

        $temporaryRankingPlayerIds =
            $historyService->getPlayersWithEffectiveTemporaryRankingCategory();

        $playerIds = collect($data)
            ->pluck('player_id')
            ->merge($previousRanking->keys())
            ->merge($temporaryRankingPlayerIds)
            ->filter()
            ->unique()
            ->values();

        $players = Player::query()
            ->with('category')
            ->where('discipline_id', $latestRankingTournament->discipline_id)
            ->whereIn('id', $playerIds)
            ->get()
            ->keyBy('id');

        $categories = PlayerCategoryDiscipline::categories((int)$latestRankingTournament->discipline_id);

        DB::transaction(function () use (
            $data,
            $players,
            $categories,
            $season,
            $effectiveDate,
            $stageResultsComplete,
            $temporaryRankingPlayerIds
        ) {
            $historyService = new PlayerCategoryHistoryService;

            /*
            * Indexamos el nuevo ranking por jugador para poder detectar
            * también jugadores que estaban antes y ahora ya no aparecen.
            */
            $newRanking = collect($data)->keyBy('player_id');

            /*
            * Los cambios temporales de categoría solamente se registran
            * cuando todos los resultados de la etapa están cargados.
            *
            * Mientras la etapa esté incompleta, GeneralRanking puede seguir
            * actualizándose normalmente, pero el historial no se modifica.
            */
            if ($stageResultsComplete) {

                /*
                * 1) Registrar cambios de categoría de todos los jugadores
                * que aparecen en el nuevo ranking.
                */
                foreach ($newRanking as $playerId => $row) {
                    $player = $players->get($playerId);

                    if (! $player || ! $player->category) {
                        continue;
                    }

                    $newCategoryCode = $row['category'] ?? null;

                    if (! $newCategoryCode) {
                        continue;
                    }

                    $newCategory = $categories->get($newCategoryCode);

                    if (! $newCategory) {
                        throw new \RuntimeException(
                            "No existe la categoría {$newCategoryCode}."
                        );
                    }

                    /*
                    * La categoría anterior no se toma del GeneralRanking porque durante
                    * la carga de una etapa ese ranking puede estar parcialmente actualizado.
                    *
                    * Se toma la última categoría efectiva registrada en el historial.
                    * Si el jugador nunca tuvo un cambio registrado, se utiliza su
                    * categoría permanente de afiliación.
                    */
                    $previousCategory = $historyService->getEffectiveCategory($player);

                    if (! $previousCategory) {
                        throw new \RuntimeException(
                            "No se pudo determinar la categoría efectiva anterior del jugador {$playerId}."
                        );
                    }

                    if ((int) $previousCategory->id === (int) $newCategory->id) {
                        continue;
                    }

                    $historyService->recordTemporaryRankingChange(
                        player: $player,
                        previousCategory: $previousCategory,
                        newCategory: $newCategory,
                        season: $season,
                        effectiveDate: $effectiveDate,
                        reason: 'Cambio temporal por actualización del Ranking General'
                    );
                }

                /*
                * 2) Registrar jugadores que tenían una categoría temporal
                * M/N efectiva y que ya no aparecen en el nuevo ranking.
                *
                * En ese caso dejan de tener una categoría temporal de ranking
                * y regresan a su categoría permanente de afiliación.
                */
                foreach ($temporaryRankingPlayerIds as $playerId) {
                    if ($newRanking->has($playerId)) {
                        continue;
                    }

                    $player = $players->get($playerId);

                    if (! $player || ! $player->category) {
                        continue;
                    }

                    /*
                    * La categoría anterior se obtiene del último estado efectivo
                    * registrado en el historial y no del GeneralRanking parcial.
                    */
                    $previousCategory = $historyService->getEffectiveCategory($player);

                    /*
                    * Al dejar una categoría temporal M/N, el jugador vuelve a su
                    * última categoría permanente vigente.
                    *
                    * Si no existe historial permanente aplicable, el servicio
                    * utiliza la categoría actual de afiliación.
                    */
                    $newCategory = $historyService->getPermanentCategory($player);

                    if (! $previousCategory) {
                        throw new \RuntimeException(
                            "No se pudo determinar la categoría efectiva anterior del jugador {$playerId}."
                        );
                    }

                    if (! $newCategory) {
                        throw new \RuntimeException(
                            "No se pudo determinar la categoría permanente del jugador {$playerId}."
                        );
                    }

                    if ((int) $previousCategory->id === (int) $newCategory->id) {
                        continue;
                    }

                    $historyService->recordTemporaryRankingChange(
                        player: $player,
                        previousCategory: $previousCategory,
                        newCategory: $newCategory,
                        season: $season,
                        effectiveDate: $effectiveDate,
                        reason: 'Salida del Ranking General y retorno a categoría de afiliación'
                    );
                }

            }

            /*
            * Sólo después de validar y registrar los cambios reemplazamos
            * completamente el Ranking General.
            *
            * Si cualquier operación falla, toda la transacción se revierte.
            */
            GeneralRanking::query()->delete();

            foreach ($data as $row) {
                GeneralRanking::create($row);
            }
        });
    }

    /**
     * Guarda una fotografía del Ranking General al cierre de una temporada.
     */
    public static function saveSeasonRanking(int $season): void
    {
        $torneos = collect();

        foreach ([1, 2, 3, 4] as $stage) {
            $torneo = Tournament::query()
                ->whereHas('discipline', fn ($q) => $q->where('code', 'five_quillas'))
                ->whereHas(
                    'type',
                    fn ($q) => $q->where('affects_ranking', true)
                )
                ->where('stage_number', $stage)
                ->whereYear('end_date', $season)
                ->where('end_date', '<=', now())
                ->orderByDesc('end_date')
                ->first();

            if (! $torneo) {
                throw new \RuntimeException(
                    "No se puede cerrar la temporada {$season}: "
                    ."la Etapa {$stage} no existe o todavía no está finalizada."
                );
            }

            $torneos->push($torneo);
        }

        /*
        |--------------------------------------------------------------------------
        | Verificación adicional del cierre
        |--------------------------------------------------------------------------
        |
        | Para guardar RankingHistory deben existir las cuatro etapas de la
        | temporada que se intenta cerrar.
        |
        | Esta validación es distinta del cálculo normal del Ranking General:
        | durante una temporada el ranking puede contener etapas del año anterior,
        | porque cada nueva etapa reemplaza a la misma etapa de la temporada previa.
        |
        */

        if ($torneos->count() !== 4) {
            throw new \RuntimeException(
                "No se puede cerrar la temporada {$season}: "
                .'no existen las 4 etapas finalizadas.'
            );
        }

        $stage4Tournament = $torneos
            ->firstWhere('stage_number', 4);

        if (! $stage4Tournament) {
            throw new \RuntimeException(
                "No se puede cerrar la temporada {$season}: "
                .'la Etapa 4 todavía no está finalizada.'
            );
        }

        $currentSeason = (int) $stage4Tournament->end_date->year;

        if ($currentSeason !== $season) {
            throw new \RuntimeException(
                "La Etapa 4 corresponde a la temporada {$currentSeason}, "
                ."no a {$season}."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Proteger el histórico del Campeonato Argentino
        |--------------------------------------------------------------------------
        |
        | Las posiciones RG47 y RG48 del Campeonato Argentino son transitorias
        | y no deben formar parte del RankingHistory de cierre de temporada.
        |
        | Por lo tanto, si ya fueron asignadas, impedimos regenerar el histórico.
        |
        */

        if (
            RankingSpecialPosition::query()
                ->where('season', $season)
                ->exists()
        ) {
            throw new \RuntimeException(
                "No se puede regenerar el histórico {$season}: ya existen posiciones especiales del Campeonato Argentino."
            );
        }

        $ranking = GeneralRanking::query()
            ->orderBy('RG')
            ->get();

        if ($ranking->isEmpty()) {
            throw new \RuntimeException(
                'No se puede guardar el histórico porque GeneralRanking está vacío.'
            );
        }

        if ($ranking->contains(fn ($row) => empty($row->player_id))) {
            throw new \RuntimeException(
                'No se puede guardar el histórico porque existen filas sin player_id.'
            );
        }

        DB::transaction(function () use ($season, $ranking) {

            RankingHistory::where('season', $season)->delete();

            foreach ($ranking as $row) {
                RankingHistory::create([
                    'season' => $season,
                    'player_id' => $row->player_id,
                    'RG' => $row->RG,
                    'RC' => $row->RC,
                    'category' => $row->category,
                    'last_name' => $row->last_name,
                    'first_name' => $row->first_name,
                    'club' => $row->club,
                    'fed' => $row->fed,
                    'total_puntos' => $row->total_puntos,
                    'total_penalties' => $row->total_penalties,
                    'pos_1' => $row->pos_1,
                    'ptos_1' => $row->ptos_1,
                    'pos_2' => $row->pos_2,
                    'ptos_2' => $row->ptos_2,
                    'pos_3' => $row->pos_3,
                    'ptos_3' => $row->ptos_3,
                    'pos_4' => $row->pos_4,
                    'ptos_4' => $row->ptos_4,
                ]);
            }

            PlayerCategoryPromotionService::determineSeasonPromotions($season);

        });
    }
}
