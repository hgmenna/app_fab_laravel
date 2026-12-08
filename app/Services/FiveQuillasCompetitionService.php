<?php

namespace App\Services;

use App\Models\FiveQuillasCompetition;
use App\Models\FiveQuillasEntry;
use App\Models\FiveQuillasGroup;
use App\Models\FiveQuillasGroupEntry;
use App\Models\FiveQuillasMatch;
use App\Models\FiveQuillasPhase;
use App\Models\Category;
use App\Models\GeneralRanking;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentRegistration;
use App\Services\TournamentScoringService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orquesta la competencia de cinco quillas: participantes, fases, llaves, resultados, clasificación y puntos.
 */
class FiveQuillasCompetitionService
{
    /**
     * Crea o recupera la competencia, inicializa sus fases y sincroniza inscripciones aprobadas.
     */
    public function initialize(Tournament $tournament): FiveQuillasCompetition
    {
        $tournament->loadMissing(['discipline', 'type']);
        if ($tournament->discipline?->code !== 'five_quillas') {
            throw ValidationException::withMessages(['tournament' => 'La organización visual está disponible solamente para torneos de 5 Quillas.']);
        }

        return DB::transaction(function () use ($tournament): FiveQuillasCompetition {
            $competition = FiveQuillasCompetition::query()->firstOrCreate(
                ['tournament_id' => $tournament->id],
                ['public_slug' => $this->uniqueSlug($tournament), 'status' => 'draft', 'is_public' => false],
            );

            if ($competition->phases()->doesntExist()) {
                foreach ($this->phaseTemplate($tournament) as $phase) {
                    $competition->phases()->create($phase);
                }
            }

            $this->syncApprovedEntries($competition);

            return $competition->fresh(['phases', 'entries']);
        });
    }

    /**
     * Sincroniza participantes aprobados y captura horario, fase de ingreso y ranking de la competencia.
     */
    public function syncApprovedEntries(FiveQuillasCompetition $competition): int
    {
        return DB::transaction(function () use ($competition): int {
            $this->lockCompetition($competition->id);

            return $this->syncApprovedEntriesLocked($competition);
        });
    }

    /**
     * Sincroniza entradas aprobadas mientras la competencia está bloqueada para evitar altas concurrentes.
     */
    private function syncApprovedEntriesLocked(FiveQuillasCompetition $competition): int
    {
        $competition->loadMissing('tournament');
        $registrations = $competition->tournament->registrations()
            ->whereIn('status', ['aprobado', 'ausente'])
            ->with(['participants.player.category', 'slot'])
            ->get();
        $phases = $competition->phases()->where('is_enabled', true)->orderBy('sort_order')->get();
        $fallbackPhase = $phases->first();
        $manualMasters = $phases->firstWhere('code', 'master-final');
        $manualMasterIds = collect(data_get($manualMasters?->settings, 'manual_direct_player_ids', []));
        // Esta colección representa la foto actual de inscripciones aprobadas.
        // Al final se usa para retirar entradas que dejaron de estar habilitadas.
        $activePlayerIds = collect();

        foreach ($registrations as $registration) {
            // Los equipos compiten por inscripción en TeamCompetitionService, no como cuatro jugadores separados.
            if (filled($registration->team_name)) continue;
            if ($registration->slot && ! $registration->slot->is_active) {
                continue;
            }
            $participants = $registration->participants;
            if ($participants->isEmpty()) {
                $participants = collect($registration->participantIds())->map(function (int $playerId) {
                    return (object) ['id' => null, 'player_id' => $playerId];
                });
            }
            foreach ($participants as $participant) {
                if (! Player::query()->whereKey($participant->player_id)->exists()) {
                    continue;
                }
                // El ranking se captura al ingresar. No debe variar cuando en el
                // futuro se consulte o reconstruya esta misma competencia.
                $rankingRow = GeneralRanking::query()->where('player_id', $participant->player_id)
                    ->first(['RG', 'category']);
                $ranking = $rankingRow?->RG;
                $player = $participant->player ?? Player::query()->with('category')->find($participant->player_id);
                $entryPhase = $this->entryPhaseForRegistration(
                    $phases,
                    $player,
                    $registration->slot?->name,
                ) ?: $fallbackPhase;
                if ($manualMasterIds->contains((int) $participant->player_id)) {
                    $entryPhase = $manualMasters;
                }
                $entry = $competition->entries()->firstOrNew(
                    ['player_id' => $participant->player_id],
                );
                $entry->fill([
                    'tournament_registration_id' => $registration->id,
                    'registration_participant_id' => $participant->id ?? null,
                    // Las inscripciones históricas pueden conservar un ID de horario eliminado.
                    'source_slot_id' => $registration->slot?->getKey(),
                    'entry_phase_id' => $entryPhase?->id,
                    'national_ranking_snapshot' => $entry->exists ? $entry->national_ranking_snapshot : $ranking,
                ]);
                if (! $entry->exists || $entry->status === 'withdrawn') {
                    $entry->status = 'eligible';
                }
                $entry->save();
                $activePlayerIds->push((int) $participant->player_id);
            }
        }

        $activePlayerIds = $activePlayerIds->merge($manualMasterIds)->unique();
        $competition->entries()->whereNotIn('player_id', $activePlayerIds->all())->update(['status' => 'withdrawn']);

        return $activePlayerIds->unique()->count();
    }

    /**
     * Recalcula la fase de ingreso y elimina overrides de siembra que hayan quedado obsoletos.
     */
    public function refreshEntryPhaseAssignments(FiveQuillasCompetition $competition): void
    {
        if (data_get($competition->settings, 'format') === 'circuit_argentino') {
            $hasActivity = $competition->phases()->whereHas('matches', fn ($query) => $query
                ->whereIn('status', ['called', 'in_progress', 'completed'])->where('is_bye', false))->exists();
            if (! $hasActivity) {
                $templates = collect($this->phaseTemplate($competition->tournament, 'circuit_argentino'))->keyBy('code');
                $competition->phases()->whereIn('code', ['zones', 'national-play-in', 'national', 'master-final'])->get()
                    ->each(function ($phase) use ($templates): void {
                        $settings = $phase->settings ?? [];
                        $templateSettings = data_get($templates->get($phase->code), 'settings', []);
                        if (array_key_exists('entry_category_ids', $templateSettings)) {
                            $settings['entry_category_ids'] = $templateSettings['entry_category_ids'];
                        }
                        if (! array_key_exists('qualifiers', $settings) && isset($templateSettings['qualifiers'])) {
                            $settings['qualifiers'] = $templateSettings['qualifiers'];
                        }
                        if ($settings !== ($phase->settings ?? [])) {
                            $phase->update(['settings' => $settings]);
                        }
                    });
            }
        }
        $phases = $competition->phases()->where('is_enabled', true)->orderBy('sort_order')->get();
        $entries = $competition->entries()->with(['player.category', 'sourceSlot'])->get();
        $changed = false;

        foreach ($entries as $entry) {
            $phase = $phases->first(fn ($phase): bool => collect(data_get($phase->settings, 'manual_direct_player_ids', []))
                ->contains((int) $entry->player_id));
            $phase ??= $this->entryPhaseForRegistration(
                $phases,
                $entry->player,
                $entry->sourceSlot?->name,
            );
            if ($phase && (int) $entry->entry_phase_id !== (int) $phase->id) {
                $entry->update(['entry_phase_id' => $phase->id]);
                $changed = true;
            }
        }

        if ($changed) {
            $phases->where('phase_type', 'bracket')->each(function ($phase): void {
                $settings = $phase->settings ?? [];
                unset($settings['participant_seed_overrides']);
                $phase->update(['settings' => $settings]);
            });
        }
    }

    /**
     * Confirma zonas preliminares y asigna su horario a todas las inscripciones, de forma atómica.
     */
    public function confirmPreliminaryZones(FiveQuillasCompetition $competition, array $groupIds, int $slotId): int
    {
        return DB::transaction(function () use ($competition, $groupIds, $slotId): int {
            $this->lockCompetition($competition->id);
            \App\Models\Tournament::query()->lockForUpdate()->findOrFail($competition->tournament_id);
            $phase = $competition->phases()->where('phase_type', 'zones')->where('is_enabled', true)->firstOrFail();
            $ids = collect($groupIds)->map(fn ($id): int => (int) $id)->unique()->values();
            $groups = $phase->groups()->whereIn('id', $ids)->lockForUpdate()->with('groupEntries.entry')->get();
            $slot = \App\Models\TournamentSlot::query()->where('tournament_id', $competition->tournament_id)
                ->where('is_active', true)->lockForUpdate()->find($slotId);
            if (! $slot || ! $slot->starts_at || $ids->isEmpty() || $groups->count() !== $ids->count()) {
                throw ValidationException::withMessages(['zones' => 'Seleccioná zonas del torneo y un horario activo válido.']);
            }
            foreach ($groups as $group) {
                if ($group->status !== 'draft' || $group->tournament_slot_id !== null || $group->matches()->exists()
                    || ! in_array($group->groupEntries->count(), [3, 4], true)) {
                    throw ValidationException::withMessages(['zones' => 'Cada zona debe ser preliminar, sin partidos y tener 3 o 4 jugadores antes de confirmarla.']);
                }
            }
            $entries = $groups->flatMap->groupEntries->map->entry;
            if ($entries->contains(null) || $entries->pluck('id')->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['zones' => 'Hay jugadores duplicados o inexistentes en las zonas seleccionadas.']);
            }
            $registrations = TournamentRegistration::query()->whereIn('id', $entries->pluck('tournament_registration_id'))
                ->where('tournament_id', $competition->tournament_id)->lockForUpdate()->get();
            foreach ($entries as $entry) {
                $registration = $registrations->firstWhere('id', $entry->tournament_registration_id);
                if (! $registration || ! in_array($registration->status, ['aprobado', 'ausente'], true)
                    || (int) $registration->tournament_modality_id !== (int) $slot->tournament_modality_id) {
                    throw ValidationException::withMessages(['zones' => 'Todos los jugadores deben tener inscripción aprobada de la modalidad del horario seleccionado.']);
                }
            }
            $splitRegistration = $competition->entries()->whereIn('tournament_registration_id', $registrations->pluck('id'))
                ->whereNotIn('id', $entries->pluck('id'))->exists();
            if ($splitRegistration) {
                throw ValidationException::withMessages(['zones' => 'Seleccioná juntas las zonas de todos los integrantes de una inscripción.']);
            }
            $occupied = $slot->registrations()->whereNotIn('status', ['denegado', 'rechazado'])
                ->whereNotIn('id', $registrations->pluck('id'))->count();
            if ($slot->max_players !== null && $occupied + $registrations->count() > $slot->max_players) {
                throw ValidationException::withMessages(['zones' => 'El horario no tiene cupo suficiente para todas las zonas seleccionadas.']);
            }
            foreach ($registrations as $registration) {
                $registration->update(['tournament_slot_id' => $slot->id]);
            }
            foreach ($entries as $entry) {
                $entry->update(['source_slot_id' => $slot->id, 'status' => 'assigned']);
            }
            foreach ($groups as $group) {
                $group->update(['tournament_slot_id' => $slot->id, 'status' => 'confirmed', 'is_public' => (bool) $competition->is_public]);
                $positions = $group->groupEntries->keyBy('position');
                $this->createZoneBracket($phase, $group, collect(range(1, 4))
                    ->mapWithKeys(fn ($position): array => [$position => $positions->get($position)?->entry]));
                $this->recalculateGroupStatistics($group->id);
            }
            $phase->update(['status' => $phase->fresh()->status === 'in_progress' ? 'in_progress' : 'ready']);

            return $groups->count();
        });
    }

    /** Vacía zonas no iniciadas conservando los inscriptos y las demás fases. */
    public function clearUnstartedZones(FiveQuillasCompetition $competition): int
    {
        return DB::transaction(function () use ($competition): int {
            $this->lockCompetition($competition->id);
            $phase = $competition->phases()->where('phase_type', 'zones')->where('is_enabled', true)->firstOrFail();
            $phaseIds = $competition->phases()->pluck('id');
            $matches = FiveQuillasMatch::query()->whereIn('phase_id', $phaseIds)->lockForUpdate()->get();
            foreach ($matches as $match) {
                $hasScores = ! empty($match->set_scores)
                    || $match->player_one_points > 0 || $match->player_two_points > 0
                    || $match->player_one_actual_sets > 0 || $match->player_two_actual_sets > 0;
                if (in_array($match->status, ['called', 'in_progress', 'suspended'], true)
                    || (! $match->is_bye && ($match->status === 'completed' || $match->winner_entry_id !== null || $hasScores))) {
                    throw ValidationException::withMessages(['zones' => 'No se pueden vaciar las zonas: hay partidos llamados, iniciados o con resultados en la competencia.']);
                }
            }
            $groupIds = $phase->groups()->pluck('id');
            $entryIds = FiveQuillasGroupEntry::query()->whereIn('group_id', $groupIds)->pluck('entry_id')->unique();
            $hasDependentPlayers = $matches->where('phase_id', '!=', $phase->id)->contains(
                fn ($match): bool => $entryIds->contains($match->player_one_entry_id)
                    || $entryIds->contains($match->player_two_entry_id),
            );
            $zoneMatchIds = $matches->where('phase_id', $phase->id)->pluck('id');
            $hasDependentLinks = $matches->contains(fn ($match): bool => $match->phase_id === $phase->id
                ? collect([$match->next_match_id, $match->loser_next_match_id])->filter()->diff($zoneMatchIds)->isNotEmpty()
                : $zoneMatchIds->contains($match->next_match_id) || $zoneMatchIds->contains($match->loser_next_match_id));
            if ($hasDependentPlayers || $hasDependentLinks) {
                throw ValidationException::withMessages(['zones' => 'No se pueden vaciar las zonas porque ya tienen cruces vinculados. Primero hay que revisar la fase siguiente.']);
            }
            $phase->matches()->delete();
            FiveQuillasGroupEntry::query()->whereIn('group_id', $groupIds)->delete();
            $count = $phase->groups()->delete();
            $competition->entries()->whereIn('id', $entryIds)->where('status', 'assigned')->update(['status' => 'eligible']);
            $phase->update(['status' => 'pending']);

            return $count;
        });
    }

    /**
     * Guarda las zonas editables de un horario y conserva intactas las que ya tienen actividad deportiva.
     */
    public function createManualZones(FiveQuillasCompetition $competition, int $slotId, array $zoneRows, ?string $expectedRevision = null): int
    {
        return DB::transaction(function () use ($competition, $slotId, $zoneRows, $expectedRevision): int {
            $this->lockCompetition($competition->id);
            if ($slotId < 0 || count($zoneRows) > 128) {
                throw ValidationException::withMessages(['zones' => 'Seleccioná un horario activo del torneo o Preliminares. Se permiten hasta 128 zonas por carga.']);
            }
            $phase = $competition->phases()->where('phase_type', 'zones')->where('is_enabled', true)->firstOrFail();
            if ($expectedRevision !== null && ! hash_equals($this->zoneConfigurationRevision($phase, $slotId), $expectedRevision)) {
                throw ValidationException::withMessages([
                    'zones' => 'Otro operador actualizó las zonas de este horario. Cerrá la ventana y volvé a abrirla.',
                ]);
            }
            $previousPhaseStatus = $phase->status;
            if ($slotId > 0 && ! \App\Models\TournamentSlot::query()->where('tournament_id', $competition->tournament_id)
                ->where('is_active', true)->whereKey($slotId)->exists()) {
                throw ValidationException::withMessages(['zones' => 'Seleccioná un horario activo de este torneo.']);
            }
            $existing = $phase->groups()->where('tournament_slot_id', $slotId ?: null)
                ->with(['matches', 'groupEntries'])->get();
            // Conserva los partidos convocados y los resultados al modificar otras zonas.
            $lockedGroups = $existing->filter(
                fn ($group): bool => $group->matches->contains(function ($match): bool {
                    if ($match->is_bye) {
                        return false;
                    }

                    $scores = is_array($match->set_scores) ? $match->set_scores : [];
                    $sets = $scores['sets'] ?? (array_is_list($scores) ? $scores : []);

                    return in_array($match->status, ['called', 'in_progress', 'suspended'], true)
                        || (bool) ($scores['manual_winner'] ?? false)
                        || collect($sets)->contains(fn ($set): bool => is_array($set));
                })
            );
            $editableGroups = $existing->diff($lockedGroups);
            $lockedEntryIds = $lockedGroups->flatMap->groupEntries->pluck('entry_id')->unique();

            $otherGroupEntryIds = FiveQuillasGroupEntry::query()->whereHas('group', fn ($query) => $query
                ->where('phase_id', $phase->id)->whereNotIn('id', $existing->pluck('id')))->pluck('entry_id');
            $availableEntries = $competition->entries()
                ->where('source_slot_id', $slotId ?: null)
                ->whereIn('status', ['eligible', 'assigned'])
                ->whereNotIn('id', $otherGroupEntryIds)
                ->whereNotIn('id', $lockedEntryIds)
                ->get()->keyBy('id');

            $zones = collect($zoneRows)
                ->reject(fn (array $row): bool => (bool) ($row['locked'] ?? false))
                ->map(function (array $row): array {
                $positions = collect(range(1, 4))->mapWithKeys(fn (int $position): array => [
                    $position => filled($row['player_'.$position] ?? null) ? (int) $row['player_'.$position] : null,
                ]);
                return ['name' => trim((string) ($row['name'] ?? '')), 'positions' => $positions];
            })->values();
            $selected = $zones->flatMap(fn (array $zone) => $zone['positions']->filter()->values());

            if ($zones->isEmpty() && $lockedGroups->isNotEmpty()) {
                return 0;
            }
            if ($zones->isEmpty()) {
                throw ValidationException::withMessages(['zones' => 'Agregá al menos una zona.']);
            }
            foreach ($zones as $index => $zone) {
                if ($slotId > 0 && ! in_array($zone['positions']->filter()->count(), [3, 4], true)) {
                    throw ValidationException::withMessages(['zones' => 'La zona '.($index + 1).' debe tener 3 o 4 jugadores.']);
                }
            }
            if ($selected->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['zones' => 'Un jugador no puede ocupar dos lugares o integrar más de una zona.']);
            }
            if ($selected->diff($availableEntries->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['zones' => 'Todas las personas seleccionadas deben ser inscriptos aprobados del horario elegido.']);
            }

            $editableEntryIds = $editableGroups->flatMap->groupEntries->pluck('entry_id')->unique();
            $competition->entries()->whereIn('id', $editableEntryIds)->update(['status' => 'eligible']);
            $editableGroups->each->delete();
            $firstOrder = (int) $phase->groups()->max('sort_order');

            foreach ($zones as $index => $zone) {
                $group = $phase->groups()->create([
                    'tournament_slot_id' => $slotId ?: null,
                    'name' => $zone['name'] ?: 'Zona '.($firstOrder + $index + 1),
                    'sort_order' => $firstOrder + $index + 1,
                    'status' => $slotId > 0 ? 'confirmed' : 'draft',
                    'is_public' => $slotId > 0 && (bool) $competition->is_public,
                ]);

                foreach ($zone['positions']->filter() as $position => $entryId) {
                    $entry = $availableEntries->get($entryId);
                    $group->groupEntries()->create(['entry_id' => $entry->id, 'position' => $position]);
                    $entry->update([
                        'status' => 'assigned',
                        'entry_phase_id' => $phase->id,
                    ]);
                }
                if ($slotId > 0) {
                    $this->createZoneBracket($phase, $group, $zone['positions']->map(fn ($entryId) => $entryId ? $availableEntries->get($entryId) : null));
                    $this->recalculateGroupStatistics($group->id);
                }
            }

            $phase->update(['status' => $previousPhaseStatus === 'in_progress' ? 'in_progress'
                : ($phase->groups()->where('status', '!=', 'draft')->exists() ? 'ready' : 'pending')]);
            return $zones->count();
        });
    }

    /**
     * Calcula la revisión de configuración de zonas para impedir guardar formularios desactualizados.
     */
    public function zoneConfigurationRevision(FiveQuillasPhase $phase, int $slotId): string
    {
        $groups = $phase->groups()->where('tournament_slot_id', $slotId ?: null)->orderBy('id')
            ->with(['groupEntries' => fn ($query) => $query->orderBy('id'), 'matches' => fn ($query) => $query->orderBy('id')])
            ->get()->map(fn ($group): array => [
                $group->getAttributes(),
                $group->groupEntries->map->getAttributes()->all(),
                $group->matches->map->editRevision()->all(),
            ])->all();

        return hash('sha256', serialize([$phase->id, $slotId, $groups]));
    }

    /**
     * Reemplaza la definición de fases validando dependencias, reglas y orden del formato.
     */
    public function configureFormat(FiveQuillasCompetition $competition, array $phaseRows): int
    {
        return DB::transaction(function () use ($competition, $phaseRows): int {
            $this->lockCompetition($competition->id);
            $rows = collect($phaseRows)->values();
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['phases' => 'El torneo debe tener al menos una fase.']);
            }
            if ($rows->where('phase_type', 'zones')->where('is_enabled', true)->count() > 1) {
                throw ValidationException::withMessages(['phases' => 'Puede existir como máximo una fase de zonas habilitada.']);
            }
            $assignedCategories = $rows->flatMap(fn (array $row): array => $row['entry_category_ids'] ?? [])
                ->filter()->map(fn ($id): int => (int) $id);
            if ($assignedCategories->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'phases' => 'Una categoría de jugadores puede tener una sola fase de ingreso en el torneo.',
                ]);
            }

            $existing = $competition->phases()->withCount(['groups', 'matches'])->get()->keyBy('id');
            $retainedIds = collect();
            $usedCodes = collect();
            $lastEnabledIndex = $rows->search(fn (array $row, int $index): bool =>
                (bool) ($row['is_enabled'] ?? true)
                && $rows->slice($index + 1)->every(fn (array $next): bool => ! (bool) ($next['is_enabled'] ?? true))
            );

            foreach ($rows as $index => $row) {
                $allowedSeeding = match ($row['phase_type']) {
                    'zones' => ['manual', 'national_ranking'],
                    'slot_elimination' => ['manual', 'previous_results', 'automatic_draw'],
                    'play_in' => ['manual', 'national_ranking', 'previous_results'],
                    default => ['manual', 'previous_results', 'national_ranking', 'number_draw'],
                };
                if (! in_array($row['seeding_method'], $allowedSeeding, true)) {
                    throw ValidationException::withMessages([
                        'phases' => 'El método de ubicación elegido no corresponde a la fase '.($index + 1).'.',
                    ]);
                }
                $qualifiers = filled($row['qualifiers'] ?? null) ? (int) $row['qualifiers'] : null;
                $bracketSize = filled($row['bracket_size'] ?? null) ? (int) $row['bracket_size'] : null;
                $directEntrySeeds = filled($row['direct_entry_seed_count'] ?? null)
                    ? (int) $row['direct_entry_seed_count']
                    : 0;
                if (($row['phase_type'] ?? null) === 'bracket'
                    && $bracketSize
                    && $directEntrySeeds > $bracketSize) {
                    throw ValidationException::withMessages([
                        'phases' => 'Las posiciones reservadas para ingreso directo no pueden superar el tamaño del cuadro en la fase '.($index + 1).'.',
                    ]);
                }
                if (($row['phase_type'] ?? null) === 'bracket'
                    && $index !== $lastEnabledIndex
                    && $qualifiers !== null
                    && ($qualifiers < 1 || ($qualifiers & ($qualifiers - 1)) !== 0)) {
                    throw ValidationException::withMessages([
                        'phases' => 'En una fase de eliminación directa, la cantidad de clasificados debe ser 1, 2, 4, 8, 16, 32, 64 o 128 para conservar una grilla eliminatoria válida.',
                    ]);
                }
                if ((bool) ($row['progressive_fill'] ?? false)
                    && ($row['seeding_method'] ?? null) !== 'number_draw') {
                    throw ValidationException::withMessages([
                        'phases' => 'La carga progresiva requiere la ubicación por sorteo presencial para conservar fija la posición de cada jugador.',
                    ]);
                }
                $phase = filled($row['id'] ?? null) ? $existing->get((int) $row['id']) : null;
                if ($phase && ($phase->groups_count > 0 || $phase->matches_count > 0)
                    && $phase->phase_type !== $row['phase_type']) {
                    throw ValidationException::withMessages([
                        'phases' => "No se puede cambiar el formato de {$phase->name} porque ya contiene zonas o partidos.",
                    ]);
                }

                $sets = (int) $row['sets_to_play'];
                $points = (int) $row['points_per_set'];
                if ($phase && ($sets !== (int) $phase->sets_to_play || $points !== (int) $phase->points_per_set)
                    && $phase->matches()->where('is_bye', false)->whereIn('status', ['called', 'in_progress', 'completed'])->exists()) {
                    throw ValidationException::withMessages([
                        'phases' => "Los sets y puntos de {$phase->name} ya se aplicaron a partidos llamados, en juego o finalizados.",
                    ]);
                }

                $code = $phase?->code ?: $this->uniquePhaseCode($competition, (string) $row['name'], $usedCodes);
                $attributes = [
                    'code' => $code,
                    'name' => trim((string) $row['name']),
                    'phase_type' => $row['phase_type'],
                    'sort_order' => $index + 1,
                    'sets_to_play' => $sets,
                    'points_per_set' => $points,
                    'seeding_method' => $row['seeding_method'],
                    'split_by_slot' => (bool) ($row['split_by_slot'] ?? false),
                    'is_enabled' => (bool) ($row['is_enabled'] ?? true),
                    'settings' => [
                        'qualifiers' => $index === $lastEnabledIndex
                            ? null
                            : (filled($row['qualifiers'] ?? null) ? (int) $row['qualifiers'] : null),
                        'previous_phase_id' => filled($row['previous_phase_id'] ?? null)
                            ? (int) $row['previous_phase_id']
                            : null,
                        'next_phase_id' => filled($row['next_phase_id'] ?? null)
                            ? (int) $row['next_phase_id']
                            : null,
                        'progressive_fill' => (bool) ($row['progressive_fill'] ?? false),
                        'entry_category_ids' => collect($row['entry_category_ids'] ?? [])->filter()
                            ->map(fn ($id): int => (int) $id)->unique()->values()->all(),
                        'tables' => filled($row['tables'] ?? null) ? (int) $row['tables'] : null,
                        'estimated_minutes' => filled($row['estimated_minutes'] ?? null) ? (int) $row['estimated_minutes'] : null,
                        'rest_minutes' => filled($row['rest_minutes'] ?? null) ? (int) $row['rest_minutes'] : 0,
                        'bracket_size' => $row['phase_type'] === 'bracket' && filled($row['bracket_size'] ?? null)
                            ? (int) $row['bracket_size']
                            : null,
                        'bracket_pairs' => $row['phase_type'] === 'bracket' && filled($row['bracket_size'] ?? null)
                            ? $this->officialBracketPairs((int) $row['bracket_size'])
                            : [],
                        'stop_after_rounds' => data_get($phase?->settings, 'stop_after_rounds'),
                        'slot_crossings' => data_get($phase?->settings, 'slot_crossings', []),
                        'participant_seed_overrides' => data_get($phase?->settings, 'participant_seed_overrides', []),
                        'direct_entry_seed_count' => ($row['phase_type'] ?? null) === 'bracket'
                            && filled($row['direct_entry_seed_count'] ?? null)
                                ? max(0, (int) $row['direct_entry_seed_count'])
                                : data_get($phase?->settings, 'direct_entry_seed_count'),
                        'schedules' => $row['phase_type'] === 'zones'
                            ? []
                            : collect($row['schedules'] ?? [])->map(fn (array $schedule): array => [
                                'name' => trim((string) ($schedule['name'] ?? '')),
                                'starts_at' => filled($schedule['starts_at'] ?? null) ? $schedule['starts_at'] : null,
                                'round_number' => max(1, (int) ($schedule['round_number'] ?? 1)),
                                'bracket_section' => trim((string) ($schedule['bracket_section'] ?? '')) ?: null,
                                'from_match' => filled($schedule['from_match'] ?? null) ? max(1, (int) $schedule['from_match']) : null,
                                'to_match' => filled($schedule['to_match'] ?? null) ? max(1, (int) $schedule['to_match']) : null,
                                'tables' => filled($schedule['tables'] ?? null) ? (int) $schedule['tables'] : null,
                            ])->filter(fn (array $schedule): bool => $schedule['name'] !== '')->values()->all(),
                    ],
                ];

                if ($phase) {
                    $phase->update($attributes);
                } else {
                    $phase = $competition->phases()->create($attributes + ['status' => 'pending', 'is_public' => false]);
                }
                $retainedIds->push($phase->id);
                $usedCodes->push($code);
            }

            $enabledPhases = $competition->phases()->whereIn('id', $retainedIds)
                ->where('is_enabled', true)->orderBy('sort_order')->get()->values();
            foreach ($enabledPhases as $index => $phase) {
                $settings = $phase->settings ?? [];
                $configuredPrevious = (int) data_get($settings, 'previous_phase_id', 0);
                $configuredNext = (int) data_get($settings, 'next_phase_id', 0);
                $configuredPreviousPhase = $enabledPhases->firstWhere('id', $configuredPrevious);
                $configuredNextPhase = $enabledPhases->firstWhere('id', $configuredNext);
                $settings['previous_phase_id'] = $configuredPreviousPhase
                    && (int) $configuredPreviousPhase->sort_order < (int) $phase->sort_order
                        ? $configuredPrevious
                        : $enabledPhases->get($index - 1)?->id;
                $settings['next_phase_id'] = $configuredNextPhase
                    && (int) $configuredNextPhase->sort_order > (int) $phase->sort_order
                        ? $configuredNext
                        : $enabledPhases->get($index + 1)?->id;
                $phase->update(['settings' => $settings]);
            }

            foreach ($existing->whereNotIn('id', $retainedIds) as $phase) {
                if ($phase->groups_count > 0 || $phase->matches()->where($this->configuredMatchFilter())->exists()) {
                    throw ValidationException::withMessages([
                        'phases' => 'No se puede eliminar la fase «'.$phase->name.'» porque ya tiene zonas o partidos cargados.',
                    ]);
                }
                $phase->delete();
            }

            $this->syncApprovedEntries($competition);

            return $rows->where('is_enabled', true)->count();
        });
    }

    /**
     * Construye el filtro de partidas configuradas que corresponde a la fase solicitada.
     */
    private function configuredMatchFilter(): \Closure
    {
        return function ($query): void {
            // La vista crea cruces vacíos para previsualizar la grilla.
            // Sólo bloqueamos cuando ya hay datos deportivos cargados.
            $query->where(function ($query): void {
                $query->whereNotNull('player_one_entry_id')
                    ->orWhereNotNull('player_two_entry_id')
                    ->orWhereNotNull('winner_entry_id')
                    ->orWhereNotNull('scheduled_at')
                    ->orWhereNotNull('table_number')
                    ->orWhere('status', '!=', 'pending')
                    ->orWhere('is_bye', true)
                    ->orWhereNotNull('set_scores');
            });
        };
    }

    /**
     * Aplica una plantilla inicial de competencia al torneo.
     */
    public function applyCompetitionTemplate(FiveQuillasCompetition $competition, string $format): int
    {
        return DB::transaction(function () use ($competition, $format): int {
            $this->lockCompetition($competition->id);
            if ($competition->phases()->where(fn ($query) => $query->whereHas('groups')
                ->orWhereHas('matches', $this->configuredMatchFilter()))->exists()) {
                throw ValidationException::withMessages([
                    'format' => 'No se puede reemplazar la plantilla porque ya existen zonas o partidos cargados.',
                ]);
            }
            $competition->phases()->delete();
            foreach ($this->phaseTemplate($competition->tournament, $format) as $phase) {
                $competition->phases()->create($phase);
            }
            $competition->update(['settings' => array_merge($competition->settings ?? [], ['format' => $format])]);
            $this->syncApprovedEntries($competition);
            return $competition->phases()->count();
        });
    }

    /**
     * Asigna fecha, hora y mesa a los partidos comprendidos por un bloque de programación.
     */
    public function scheduleConfiguredMatches(FiveQuillasPhase $phase, int $scheduleIndex, array $overrides = [], ?string $expectedScheduleRevision = null): int
    {
        return DB::transaction(function () use ($phase, $scheduleIndex, $overrides, $expectedScheduleRevision): int {
            $this->lockCompetition($phase->competition_id);
            $phase = FiveQuillasPhase::query()->lockForUpdate()->findOrFail($phase->id);
            if ($expectedScheduleRevision !== null && ! hash_equals($phase->scheduleRevision(), $expectedScheduleRevision)) {
                throw ValidationException::withMessages([
                    'schedule' => 'Otro operador cambió la programación de esta fase. Cerrá la ventana y volvé a abrirla.',
                ]);
            }
            if ($phase->phase_type === 'bracket') {
                if ($phase->matches()->exists()) {
                    $this->refreshEmptyZoneBracket($phase);
                } else {
                    $this->ensureBracketSkeleton($phase);
                }
                $phase->refresh();
            }

            $schedule = data_get($phase->settings, "schedules.{$scheduleIndex}");
            if (! is_array($schedule)) {
                throw ValidationException::withMessages(['schedule' => 'El horario seleccionado no existe.']);
            }
            $schedule = array_replace($schedule, array_intersect_key($overrides, array_flip(['starts_at', 'tables', 'estimated_minutes'])));
            if (! filled($schedule['starts_at'] ?? null)) {
                throw ValidationException::withMessages(['schedule' => 'Indicá la fecha y hora de inicio del horario.']);
            }
            $tables = (int) ($schedule['tables'] ?? data_get($phase->settings, 'tables', 0));
            $minutes = (int) ($schedule['estimated_minutes'] ?? data_get($phase->settings, 'estimated_minutes', 0));
            if ($tables < 1 || $minutes < 1) {
                throw ValidationException::withMessages([
                    'schedule' => 'Configurá al menos una mesa y la duración estimada de cada partido.',
                ]);
            }

            $round = $this->usesFinalWithPairings($phase) ? 1 : max(1, (int) ($schedule['round_number'] ?? 1));
            $matches = $phase->matches()->where('round_number', $round)
                ->with(['playerOne', 'playerTwo'])->orderBy('bracket_order')->get();
            // Los rangos Desde/Hasta se definen sobre bracket_order, que es el
            // mismo orden usado para separar las pestañas de cada turno. No se
            // debe volver a ordenar por los jugadores actuales: una corrección
            // de participantes cambiaría el conjunto y mezclaría mañana/tarde.
            $from = filled($schedule['from_match'] ?? null) ? (int) $schedule['from_match'] : 1;
            $to = filled($schedule['to_match'] ?? null) ? (int) $schedule['to_match'] : $matches->count();
            $matches = $matches->slice($from - 1, max(0, $to - $from + 1))->values();
            if ($matches->isEmpty()) {
                throw ValidationException::withMessages(['schedule' => "No hay partidos creados en el rango configurado para la ronda {$round}."]);
            }
            // La programación pertenece a la posición de la grilla y debe poder
            // publicarse aunque uno o ambos rivales todavía estén por definirse.
            // Solamente se excluyen los pases libres ya confirmados.
            $expectedParticipants = (int) data_get($phase->settings, 'expected_participant_count', 0);
            $pairs = collect(data_get($phase->settings, 'bracket_pairs', []))->values();
            $matches = $matches->reject(function ($match) use ($expectedParticipants, $pairs): bool {
                if ($match->is_bye || in_array($match->status, ['called', 'in_progress', 'completed'], true)) {
                    return true;
                }
                if ((int) $match->round_number !== 1 || $expectedParticipants < 1) {
                    return false;
                }
                $pair = $pairs->get(max(0, (int) $match->bracket_order - 1), []);

                // Una plaza futura (A designar) es programable. Una plaza fuera
                // de la cantidad total prevista es un LIBRE real y no consume horario.
                return (int) ($pair[0] ?? PHP_INT_MAX) > $expectedParticipants
                    || (int) ($pair[1] ?? PHP_INT_MAX) > $expectedParticipants;
            })->values();
            if ($matches->isEmpty()) {
                return 0;
            }

            $start = \Illuminate\Support\Carbon::parse($schedule['starts_at']);
            if ($overrides !== []) {
                $settings = $phase->settings ?? [];
                $settings['schedules'][$scheduleIndex] = $schedule;
                $phase->update(['settings' => $settings]);
            }
            // Los emparejamientos (ronda 0) y los partidos ya programados que
            // quedan fuera de este bloque conservan sus horarios y ocupan mesa.
            $reservationPhaseIds = [$phase->id];
            if ($phase->phase_type === 'bracket') {
                $reservationPhaseIds = array_merge($reservationPhaseIds, $phase->competition->phases()
                    ->where('phase_type', 'play_in')
                    ->where('is_enabled', true)
                    ->where('sort_order', '<', $phase->sort_order)
                    ->pluck('id')->all());
            }

            $occupied = FiveQuillasMatch::query()
                ->whereIn('phase_id', $reservationPhaseIds)
                ->whereNotIn('id', $matches->modelKeys())
                ->where('is_bye', false)
                ->whereNotNull('scheduled_at')
                ->get(['scheduled_at', 'estimated_minutes'])
                ->map(fn ($match) => [
                    $match->scheduled_at->timestamp,
                    $match->scheduled_at->copy()->addMinutes($match->estimated_minutes ?: $minutes)->timestamp,
                ]);

            $turn = $start->copy();
            $assignedInTurn = 0;
            $availableInTurn = 0;
            foreach ($matches as $match) {
                while ($assignedInTurn >= $availableInTurn) {
                    $turnEnd = $turn->copy()->addMinutes($minutes)->timestamp;
                    $availableInTurn = $tables - $occupied->filter(
                        fn (array $reservation): bool => $reservation[0] < $turnEnd && $reservation[1] > $turn->timestamp
                    )->count();
                    if ($availableInTurn > 0 && $assignedInTurn === 0) {
                        break;
                    }
                    $turn->addMinutes($minutes);
                    $assignedInTurn = 0;
                    $availableInTurn = 0;
                }
                $assignedInTurn++;
                $match->update([
                    'scheduled_at' => $turn->copy(),
                    'table_number' => null,
                    'estimated_minutes' => $minutes,
                    'status' => $match->status === 'pending' ? 'scheduled' : $match->status,
                ]);
            }

            return $matches->count();
        });
    }

    /**
     * Crea la estructura anticipada de una llave para poder publicarla y
     * programarla antes de conocer todos los clasificados. Los ingresos directos
     * ya conocidos conservan su posición; los rivales faltantes quedan A definir.
     */
    private function usesFinalWithPairings(FiveQuillasPhase $phase): bool
    {
        return $phase->phase_type === 'bracket'
            && (int) data_get($phase->settings, 'qualifiers', 0) === 0
            && $this->previousPhase($phase)?->phase_type === 'zones'
            && $phase->competition->phases()->where('is_enabled', true)->count() === 2;
    }

    /**
     * Asegura la estructura anticipada de la grilla sin asignar clasificados todavía no resueltos.
     */
    public function ensureBracketSkeleton(FiveQuillasPhase $phase): int
    {
        return DB::transaction(function () use ($phase): int {
            $this->lockCompetition($phase->competition_id);
            $phase->refresh()->loadMissing('competition');
            if ($phase->phase_type !== 'bracket') {
                return $phase->matches()->count();
            }
            $previous = $this->previousPhase($phase);
            $direct = $phase->competition->entries()->where('entry_phase_id', $phase->id)
                ->whereIn('status', ['eligible', 'assigned', 'qualified'])->get()
                ->sortBy(fn ($entry): int => $entry->national_ranking_snapshot ?: PHP_INT_MAX)->values();
            $directCapacity = max($direct->count(), (int) data_get($phase->settings, 'direct_entry_seed_count', 0));
            $expectedPrevious = $previous ? (int) data_get($previous->settings, 'qualifiers', 0) : 0;
            // Algunas configuraciones antiguas no guardaron el total global de
            // clasificados en la fase de zonas. En ese caso se obtiene de su
            // estructura: cantidad de zonas por plazas que entrega cada zona.
            if ($previous?->phase_type === 'zones') {
                $expectedPrevious = $this->expectedZoneQualifiers($previous);
            }
            $expectedTotal = $directCapacity + $expectedPrevious;
            $configuredSize = (int) data_get($phase->settings, 'bracket_size', 0);
            // Si todavía no existe ninguna fuente cuantificable se conserva el
            // tamaño configurado; nunca se reduce una llave válida a dos plazas.
            $requiredSize = $this->usesFinalWithPairings($phase) ? 32 : ($expectedTotal > 0
                ? $this->nextPowerOfTwo(max(2, $expectedTotal))
                : ($configuredSize >= 2 ? $configuredSize : 16));
            if ($this->usesFinalWithPairings($phase) && $configuredSize !== 32
                && $phase->matches()->whereIn('status', ['called', 'in_progress', 'completed', 'suspended'])->where('is_bye', false)->exists()) {
                return $phase->matches()->count();
            }
            $settings = array_merge($phase->settings ?? [], [
                'bracket_size' => $requiredSize,
                'bracket_pairs' => $this->officialBracketPairs($requiredSize),
                'expected_participant_count' => min($requiredSize, max(0, $expectedTotal)),
            ]);
            $schedules = collect(data_get($settings, 'schedules', []))
                ->map(fn (array $schedule, int $index): array => ['index' => $index, 'schedule' => $schedule]);
            // Un único horario de una ronda representa la ronda completa. Una
            // configuración antigua creada cuando el cuadro tenía dos plazas no
            // puede limitar luego la vista reconstruida al primer partido.
            $schedules->groupBy(fn (array $row): int => max(1, (int) ($row['schedule']['round_number'] ?? 1)))
                ->each(function ($roundSchedules, int $round) use (&$settings, $requiredSize): void {
                    if ($roundSchedules->count() !== 1) {
                        return;
                    }
                    $index = (int) $roundSchedules->first()['index'];
                    $settings['schedules'][$index]['from_match'] = 1;
                    $settings['schedules'][$index]['to_match'] = max(1, intdiv($requiredSize, 2 ** $round));
                });
            if ($settings !== ($phase->settings ?? [])) {
                $phase->update(['settings' => $settings]);
                $phase->refresh();
            }
            $hasStartedMatches = $phase->matches()->whereIn('status', ['called', 'in_progress', 'completed'])
                ->where('is_bye', false)->exists();
            $projectedPairings = $this->usesFinalWithPairings($phase) && $previous?->status !== 'completed'
                ? max(0, min(64, $expectedTotal) - 32) : 0;
            $savedFirstRound = collect();
            if ($phase->matches()->exists() && ! $hasStartedMatches
                && ($phase->matches()->where('round_number', 1)->count() !== intdiv($requiredSize, 2)
                    || ($previous?->status !== 'completed' && $phase->matches()->where('round_number', 0)->count() !== $projectedPairings))) {
                $savedFirstRound = $phase->matches()->where('round_number', 1)->whereNotNull('scheduled_at')->get()->keyBy('bracket_order');
                $phase->matches()->delete();
            }

            $seeds = [];
            $direct->take($directCapacity)->each(function ($entry, int $index) use (&$seeds): void {
                $seed = $index + 1;
                $entry->update(['seed' => $seed, 'status' => 'assigned']);
                $seeds[$seed] = $entry;
            });

            if ($phase->seeding_method === 'number_draw') {
                // El seed heredado de otra fase no es un número de este sorteo.
                // Sólo se incorporan asignaciones guardadas expresamente aquí.
                $assignments = collect(data_get($phase->settings, 'draw_seed_assignments', []));
                $candidates = $this->drawCandidates($phase)->keyBy('id');
                foreach ($assignments as $entryId => $seed) {
                    $entry = $candidates->get((int) $entryId);
                    $seed = (int) $seed;
                    if ($entry && $seed > 0 && $seed <= ($this->usesFinalWithPairings($phase) ? 64 : $requiredSize)) {
                        $entry->update(['seed' => $seed, 'status' => 'assigned']);
                        $seeds[$seed] = $entry;
                    }
                }
            } elseif ((! $previous || $previous->status === 'completed') && $this->circuitCrossingsAreComplete($phase)) {
                // Por resultado de la fase anterior no se toma ninguna
                // clasificación parcial. Se incorporan todos juntos al finalizar.
                collect($this->bracketParticipantRows($phase))->each(function (array $row) use (&$seeds): void {
                    $entry = FiveQuillasEntry::query()->find((int) ($row['entry_id'] ?? 0));
                    $seed = (int) ($row['seed_position'] ?? 0);
                    if ($entry && $seed > 0) {
                        $entry->update(['seed' => $seed, 'status' => 'assigned']);
                        $seeds[$seed] = $entry;
                    }
                });
            }

            if ($this->usesFinalWithPairings($phase) && $previous?->status === 'completed') {
                if ($phase->matches()->where('round_number', 0)->whereNotNull('player_one_entry_id')->exists()) {
                    return $phase->matches()->count();
                }
                if ($phase->seeding_method === 'number_draw' && ! $hasStartedMatches && count($seeds) > 32
                    && count($seeds) === $this->qualifiedEntriesFromPhase($previous)->count()
                    && array_diff(range(1, count($seeds)), array_keys($seeds)) === []) {
                    return $this->preparePhase($phase);
                }
                if ($phase->seeding_method !== 'number_draw' && ! $hasStartedMatches
                    && (int) data_get($phase->settings, 'bracket_build_version', 0) < 4) {
                    return $this->preparePhase($phase);
                }
            }

            if ($phase->matches()->exists()) {
                if ($hasStartedMatches) {
                    $this->resolveBracketByes($phase);
                    return $phase->matches()->count();
                }
                $pairs = collect(data_get($phase->settings, 'bracket_pairs', []))->values();
                $phase->matches()->where('round_number', '>', 1)->update([
                    'player_one_entry_id' => null, 'player_two_entry_id' => null,
                    'winner_entry_id' => null, 'is_bye' => false, 'status' => 'pending',
                ]);
                $phase->matches()->where('round_number', 1)->orderBy('bracket_order')->get()
                    ->each(function ($match, int $index) use ($pairs, $seeds): void {
                        $pair = $pairs->get($index, []);
                        $match->update([
                            'player_one_entry_id' => ($seeds[(int) ($pair[0] ?? 0)] ?? null)?->id,
                            'player_two_entry_id' => ($seeds[(int) ($pair[1] ?? 0)] ?? null)?->id,
                            'winner_entry_id' => null,
                            'is_bye' => false,
                            'status' => $match->scheduled_at ? 'scheduled' : 'pending',
                        ]);
                    });
                $count = $phase->matches()->count();
            } else {
                $count = $this->createEliminationBracket($phase->fresh(), $seeds, false, $projectedPairings);
                foreach ($phase->matches()->where('round_number', 1)->get() as $match) {
                    if ($saved = $savedFirstRound->get($match->bracket_order)) {
                        $match->update(['scheduled_at' => $saved->scheduled_at, 'estimated_minutes' => $saved->estimated_minutes, 'status' => 'scheduled']);
                    }
                }
            }
            $phase->update(['status' => 'ready']);

            $this->resolveBracketByes($phase);

            return $count;
        });
    }

    /**
     * Determina cuántos clasificados debe aportar cada zona según la configuración de la fase.
     */
    private function expectedZoneQualifiers(FiveQuillasPhase $zones): int
    {
        $configured = (int) data_get($zones->settings, 'qualifiers', 0);
        if ($configured > 4) {
            return $configured;
        }

        $perGroup = data_get($zones->settings, 'qualifiers_per_group');
        $perGroup = filled($perGroup) ? (int) $perGroup : ($configured >= 1 ? $configured : 2);

        return $zones->groups()->count() * max(1, $perGroup);
    }

    /** Actualiza la previsión de una grilla vacía creada antes de cargar las zonas. */
    public function refreshEmptyZoneBracket(FiveQuillasPhase $phase): void
    {
        DB::transaction(function () use ($phase): void {
            $this->lockCompetition($phase->competition_id);
            $phase = FiveQuillasPhase::query()->lockForUpdate()->findOrFail($phase->id);
            if ($phase->phase_type !== 'bracket' || ! $phase->is_enabled) {
                return;
            }

            $previous = $this->previousPhase($phase);
            if ($previous?->phase_type !== 'zones') {
                return;
            }

            $expected = $this->expectedZoneQualifiers($previous);
            if ($this->usesFinalWithPairings($phase) && $previous->status !== 'completed') {
                $size = $phase->matches()->where('round_number', 1)->count() * 2;
                $pairings = $phase->matches()->where('round_number', 0)->count();
                if ($size !== 32 || $pairings !== max(0, min(64, $expected) - 32)
                    || (int) data_get($phase->settings, 'expected_participant_count', 0) !== min(32, $expected)) {
                    $this->ensureBracketSkeleton($phase);
                }

                return;
            }
            if ($previous->status !== 'completed'
                && ($expected < 1 || $expected === (int) data_get($phase->settings, 'expected_participant_count', 0))) {
                return;
            }
            $matches = $phase->matches()->lockForUpdate()->get();
            if ($matches->isEmpty() || $matches->contains(fn ($match): bool =>
                $match->player_one_entry_id || $match->player_two_entry_id
                || ! in_array($match->status, ['pending', 'scheduled'], true))) {
                return;
            }

            if ($previous->status === 'completed') {
                $this->repairPreviousResultsBracket($phase);

                return;
            }

            if ($matches->where('round_number', 1)->count() * 2 < $expected) {
                $this->ensureBracketSkeleton($phase);

                return;
            }

            $phase->update(['settings' => array_merge($phase->settings ?? [], [
                'expected_participant_count' => $expected,
            ])]);
        });
    }

    /** Ajusta una grilla existente al número de clasificados configurado. */
    public function reconcileBracketRounds(FiveQuillasPhase $phase): void
    {
        DB::transaction(function () use ($phase): void {
            $this->lockCompetition($phase->competition_id);
            $phase = FiveQuillasPhase::query()->whereKey($phase->id)->lockForUpdate()->firstOrFail();
            $size = (int) data_get($phase->settings, 'bracket_size', 0);
            $qualifiers = (int) data_get($phase->settings, 'qualifiers', 0);
            if ($phase->phase_type !== 'bracket' || $size < 2 || $qualifiers < 1 || $qualifiers >= $size) {
                return;
            }
            $rounds = (int) ceil(log($size / $qualifiers, 2));
            $extra = $phase->matches()->where('round_number', '>', $rounds)->lockForUpdate()->get();
            if ($extra->isEmpty()) {
                return;
            }
            if ($extra->contains(fn ($match): bool => ! $match->is_bye
                && (in_array($match->status, ['called', 'in_progress', 'completed', 'suspended'], true)
                    || ! empty($match->set_scores)))) {
                throw ValidationException::withMessages(['rounds' => 'La grilla tiene rondas adicionales con actividad deportiva. Revisá sus resultados antes de ajustar la cantidad de clasificados.']);
            }
            $phase->matches()->whereIn('next_match_id', $extra->pluck('id'))
                ->update(['next_match_id' => null, 'next_match_position' => null]);
            $phase->matches()->whereIn('loser_next_match_id', $extra->pluck('id'))
                ->update(['loser_next_match_id' => null, 'loser_next_match_position' => null]);
            $phase->matches()->whereIn('id', $extra->pluck('id'))->delete();
            $phase->update(['settings' => array_merge($phase->settings ?? [], ['stop_after_rounds' => $rounds])]);
            $this->completePhaseWhenReady($phase->id);
        });
    }

    /**
     * Repara una grilla no iniciada ordenada por ranking en lugar de resultados.
     */
    public function repairPreviousResultsBracket(FiveQuillasPhase $phase): void
    {
        DB::transaction(function () use ($phase): void {
            $this->lockCompetition($phase->competition_id);
            $phase = FiveQuillasPhase::query()->lockForUpdate()->findOrFail($phase->id);
            $previous = $this->previousPhase($phase);
            if ($phase->phase_type !== 'bracket'
                || ($phase->seeding_method !== 'previous_results'
                    && ! ($phase->seeding_method === 'manual' && $this->usesFinalWithPairings($phase)))
                || $previous?->status !== 'completed') {
                return;
            }
            $matches = $phase->matches()->lockForUpdate()->get();
            if ($matches->isEmpty() || $matches->contains(fn ($match): bool =>
                in_array($match->status, ['called', 'in_progress', 'suspended'], true)
                || ($match->status === 'completed' && ! $match->is_bye))) {
                return;
            }
            if ($this->usesFinalWithPairings($phase)) {
                if ($matches->where('round_number', 1)->count() !== 16
                    || (int) data_get($phase->settings, 'bracket_build_version', 0) < 4) {
                    $this->preparePhase($phase);
                }
                return;
            }
            $first = $matches->where('round_number', 1)->sortBy('bracket_order')->values();
            $emptyZoneBracket = $previous->phase_type === 'zones' && $first->isNotEmpty()
                && $first->every(fn ($match): bool => ! $match->player_one_entry_id && ! $match->player_two_entry_id);
            if (! $emptyZoneBracket && (int) data_get($phase->settings, 'results_order_version', 0) >= 1) {
                return;
            }
            $rows = collect($this->bracketParticipantRows($phase));
            $phase->refresh();
            $pairs = collect(data_get($phase->settings, 'bracket_pairs', []))->values();
            if ($rows->isEmpty()) {
                return;
            }
            $seeds = $rows->pluck('entry_id', 'seed_position');
            if ($pairs->count() !== $first->count()) {
                if (! $emptyZoneBracket) {
                    return;
                }

                $phase->matches()->delete();
                $this->createEliminationBracket($phase, [], false);
                $first = $phase->matches()->where('round_number', 1)->orderBy('bracket_order')->get();
                $matches = collect();
            }
            foreach ($matches as $match) {
                // Conserva identidad del partido, conexiones, fecha, hora y mesa.
                $match->update([
                    'player_one_entry_id' => null, 'player_two_entry_id' => null,
                    'winner_entry_id' => null, 'is_bye' => false, 'set_scores' => null,
                    'player_one_actual_sets' => 0, 'player_two_actual_sets' => 0,
                    'player_one_computed_sets' => 0, 'player_two_computed_sets' => 0,
                    'player_one_points' => 0, 'player_two_points' => 0,
                    'status' => $match->scheduled_at ? 'scheduled' : 'pending',
                ]);
            }
            foreach ($first as $index => $match) {
                $pair = $pairs->get($index);
                $match->update([
                    'player_one_entry_id' => $seeds->get((int) $pair[0]),
                    'player_two_entry_id' => $seeds->get((int) $pair[1]),
                ]);
            }
            foreach ($rows as $row) {
                FiveQuillasEntry::query()->whereKey($row['entry_id'])->update(['seed' => $row['seed_position']]);
            }
            $phase->update(['settings' => array_merge($phase->settings ?? [], [
                'expected_participant_count' => $rows->count(),
                'results_order_version' => 1,
            ])]);
            $this->resolveBracketByes($phase);
        });
    }

    /**
     * Resuelve LIBRES reales sólo cuando ya están ubicados todos los participantes.
     */
    public function resolveBracketByes(FiveQuillasPhase $phase): void
    {
        DB::transaction(function () use ($phase): void {
            $this->lockCompetition($phase->competition_id);
            $phase = FiveQuillasPhase::query()->lockForUpdate()->findOrFail($phase->id);
            if ($phase->phase_type !== 'bracket') {
                return;
            }
            $previous = $this->previousPhase($phase);
            if ($previous && $previous->status !== 'completed') {
                return;
            }
            $firstRound = $phase->matches()->where('round_number', 1)->lockForUpdate()->get();
            $placed = $firstRound->flatMap(fn ($match): array => [
                $match->player_one_entry_id, $match->player_two_entry_id,
            ])->filter()->unique();
            $expected = $this->drawCandidates($phase)->pluck('id');
            if ($placed->isEmpty() || $expected->diff($placed)->isNotEmpty()) {
                return;
            }
            foreach ($firstRound as $match) {
                if (in_array($match->status, ['pending', 'scheduled'], true)) {
                    if ($this->resolveAbsentMatch($match)) {
                        continue;
                    }
                    $this->resolveBye($match);
                }
            }
            $this->resolveReadyByes($phase->matches()->pluck('id'));
        });
    }

    /**
     * Devuelve la cantidad de mesas configurada para el bloque al que pertenece el partido.
     */
    public function configuredTableCountForMatch(FiveQuillasMatch $match): int
    {
        $match->loadMissing('phase');
        $settings = $match->phase?->settings ?? [];

        foreach ((array) data_get($settings, 'schedules', []) as $schedule) {
            if (! is_array($schedule)) {
                continue;
            }

            $round = max(1, (int) ($schedule['round_number'] ?? 1));
            $from = filled($schedule['from_match'] ?? null) ? (int) $schedule['from_match'] : 1;
            $to = filled($schedule['to_match'] ?? null) ? (int) $schedule['to_match'] : PHP_INT_MAX;

            if ($round === (int) $match->round_number
                && (int) $match->bracket_order >= $from
                && (int) $match->bracket_order <= $to) {
                $tables = (int) ($schedule['tables'] ?? data_get($settings, 'tables', 0));
                if ($tables > 0) {
                    return $tables;
                }
            }
        }

        return max(0, (int) data_get($settings, 'tables', 0));
    }

    /**
     * Lista las mesas que no están ocupadas por otro partido llamado o en juego.
     * El partido actual se excluye para permitir conservar o cambiar su mesa.
     * Las partidas terminadas mantienen la mesa como dato histórico, pero ya no la ocupan.
     *
     * @return array<int, string>
     */
    public function availableTableOptions(FiveQuillasMatch $match, ?array $markerTables = null): array
    {
        $match->loadMissing('phase');
        if (! $match->phase) {
            return [];
        }

        if ($markerTables === null) {
            $tableCount = $this->configuredTableCountForMatch($match);
            $markerTables = $tableCount > 0 ? range(1, $tableCount) : [];
        }
        if ($markerTables === []) {
            return [];
        }

        $occupied = FiveQuillasMatch::query()
            ->whereHas('phase', fn ($query) => $query->where('competition_id', $match->phase->competition_id))
            ->whereKeyNot($match->getKey())
            ->whereIn('status', ['called', 'in_progress'])
            ->whereNotNull('table_number')
            ->pluck('table_number')
            ->map(fn ($number): int => (int) $number)
            ->all();

        return collect($markerTables)
            ->reject(fn (int $number): bool => in_array($number, $occupied, true))
            ->mapWithKeys(fn (int $number): array => [$number => "Mesa {$number}"])
            ->all();
    }

    /**
     * Bloquea la competencia dentro de la transacción que modifica su estado deportivo.
     */
    private function lockCompetition(int $competitionId): void
    {
        FiveQuillasCompetition::query()->lockForUpdate()->findOrFail($competitionId);
    }

    /** Serializa las escrituras que pueden compartir una mesa, zona o cruce posterior. */
    private function lockMatchForEdit(FiveQuillasMatch $match, ?string $expectedRevision): FiveQuillasMatch
    {
        FiveQuillasCompetition::query()->whereIn('id', FiveQuillasPhase::query()
            ->whereKey($match->phase_id)->select('competition_id'))->lockForUpdate()->firstOrFail();
        $current = FiveQuillasMatch::query()->lockForUpdate()->findOrFail($match->id);
        if ($expectedRevision !== null && ! hash_equals($current->editRevision(), $expectedRevision)) {
            throw ValidationException::withMessages([
                'match_revision' => 'Otro operador modificó el partido. Cerrá esta ventana y volvé a abrirla para revisar los datos actuales.',
            ]);
        }

        return $current;
    }

    /**
     * Guarda el horario de una partida pendiente conservando el control de revisión y sus participantes futuros.
     */
    public function scheduleWaitingMatch(FiveQuillasMatch $match, string $startsAt, string $expectedRevision): void
    {
        DB::transaction(function () use ($match, $startsAt, $expectedRevision): void {
            $match = $this->lockMatchForEdit($match, $expectedRevision);
            if ((int) $match->round_number === 1 || $match->is_bye
                || ! in_array($match->status, ['pending', 'scheduled'], true)) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'Esta programación individual corresponde únicamente a emparejamientos o partidas de rondas posteriores que todavía no comenzaron.',
                ]);
            }

            $match->update(['scheduled_at' => $startsAt, 'status' => 'scheduled']);
        });
    }

    /**
     * Llama un partido y reserva de forma exclusiva una mesa disponible.
     */
    public function callMatch(FiveQuillasMatch $match, int $tableNumber, ?string $expectedRevision = null, ?array $markerTables = null): FiveQuillasMatch
    {
        return DB::transaction(function () use ($match, $tableNumber, $expectedRevision, $markerTables): FiveQuillasMatch {
            $lockedMatch = $this->lockMatchForEdit($match, $expectedRevision);

            if (! $lockedMatch->player_one_entry_id || ! $lockedMatch->player_two_entry_id
                || $lockedMatch->is_bye || $lockedMatch->status === 'completed') {
                throw ValidationException::withMessages([
                    'table_number' => 'Este partido no puede ser llamado.',
                ]);
            }

            $allowed = $markerTables === null
                ? $tableNumber >= 1 && $tableNumber <= $this->configuredTableCountForMatch($lockedMatch)
                : in_array($tableNumber, $markerTables, true);
            if (! $allowed) {
                throw ValidationException::withMessages([
                    'table_number' => $markerTables === null
                        ? 'Seleccioná una mesa configurada para este horario.'
                        : 'La mesa ya no está disponible en el marcador del club.',
                ]);
            }

            $occupied = FiveQuillasMatch::query()
                ->whereHas('phase', fn ($query) => $query->where('competition_id', $lockedMatch->phase->competition_id))
                ->whereKeyNot($lockedMatch->getKey())
                ->whereIn('status', ['called', 'in_progress'])
                ->where('table_number', $tableNumber)
                ->lockForUpdate()
                ->exists();

            if ($occupied) {
                throw ValidationException::withMessages([
                    'table_number' => "Mesa {$tableNumber} ya está ocupada por otro partido.",
                ]);
            }

            $lockedMatch->update([
                'table_number' => $tableNumber,
                'status' => $lockedMatch->status === 'in_progress' ? 'in_progress' : 'called',
            ]);

            $lockedMatch->phase()->whereIn('status', ['ready', 'pending', 'draft'])
                ->update(['status' => 'in_progress']);
            $lockedMatch->phase->competition()->whereIn('status', ['ready', 'pending', 'draft', 'published'])
                ->update(['status' => 'in_progress']);

            return $lockedMatch->fresh();
        });
    }

    /**
     * Cancela un llamado que todavía no comenzó y vuelve a liberar la mesa.
     */
    public function cancelMatchCall(FiveQuillasMatch $match, ?string $expectedRevision = null): FiveQuillasMatch
    {
        return DB::transaction(function () use ($match, $expectedRevision): FiveQuillasMatch {
            $lockedMatch = $this->lockMatchForEdit($match, $expectedRevision);

            if ($lockedMatch->status !== 'called') {
                throw ValidationException::withMessages([
                    'match' => 'Solo se puede cancelar un partido que está llamado y todavía no comenzó.',
                ]);
            }

            $lockedMatch->update([
                'table_number' => null,
                'status' => $lockedMatch->scheduled_at ? 'scheduled' : 'pending',
            ]);

            return $lockedMatch->fresh();
        });
    }

    /**
     * Construye los grupos o la llave de una fase usando su método de ingreso configurado.
     */
    public function preparePhase(FiveQuillasPhase $phase): int
    {
        return DB::transaction(function () use ($phase): int {
            $this->lockCompetition($phase->competition_id);
            if (FiveQuillasGroup::query()->whereHas('phase', fn ($query) => $query->where('competition_id', $phase->competition_id))
                ->where('status', 'draft')->whereNull('tournament_slot_id')->exists()) {
                throw ValidationException::withMessages(['phase' => 'Confirmá y asigná horario a todas las zonas preliminares antes de preparar la fase siguiente.']);
            }
            $phase->loadMissing('competition.tournament.type');
            // Repara también competencias ya iniciadas con el criterio anterior,
            // que no reconocía las categorías temporales N y M del Ranking General.
            $this->refreshEntryPhaseAssignments($phase->competition);
            $phase->refresh()->loadMissing('competition.tournament.type');
            if ($phase->phase_type === 'zones') {
                throw ValidationException::withMessages(['phase' => 'Las zonas se confeccionan con la acción Cargar zonas.']);
            }
            $savedSchedules = $phase->matches()->whereNotNull('scheduled_at')->get()
                ->keyBy(fn ($match): string => $match->round_number.':'.$match->bracket_order);
            $progressiveFill = (bool) data_get($phase->settings, 'progressive_fill', false);
            $preserveStartedMatches = $phase->matches()->where(function ($query): void {
                $query->whereIn('status', ['called', 'in_progress'])
                    ->orWhere(function ($completed): void {
                        $completed->where('status', 'completed')->where('is_bye', false);
                    });
            })->exists();
            if ($phase->matches()->exists()
                && $phase->phase_type !== 'slot_elimination'
                && ! $progressiveFill
                && ! $preserveStartedMatches) {
                // Esta acción se usa también después de corregir resultados de zonas.
                // La confirmación implica reconstruir la fase completa, incluidos los
                // resultados que pudiera contener la grilla anterior.
                $phaseEntryIds = $phase->matches()->get()
                    ->flatMap(fn ($match): array => [
                        $match->player_one_entry_id, $match->player_two_entry_id, $match->winner_entry_id,
                    ])->filter()->unique();
                $phase->competition->entries()->whereIn('id', $phaseEntryIds)->update([
                    'final_position' => null,
                    'status' => 'qualified',
                ]);
                $phase->matches()->delete();
            }

            $previous = $this->previousPhase($phase);

            if (! $this->circuitCrossingsAreComplete($phase)) {
                throw ValidationException::withMessages([
                    'phase' => 'Todos los Cruces de zonas deben finalizar antes de preparar esta fase.',
                ]);
            }

            if ($previous && $phase->phase_type !== 'slot_elimination'
                && (! $progressiveFill || data_get($phase->competition->settings, 'format') === 'circuit_argentino')
                && ($previous->status !== 'completed'
                    || (data_get($phase->competition->settings, 'format') === 'circuit_argentino'
                        && $previous->matches()->where('status', '!=', 'completed')->exists()))) {
                throw ValidationException::withMessages([
                    'phase' => "La fase {$previous->name} debe finalizar completamente antes de reunir sus clasificados en {$phase->name}.",
                ]);
            }

            $source = $previous
                ? $this->qualifiedEntriesFromPhase($previous)
                : $phase->competition->entries()->whereIn('status', ['eligible', 'assigned', 'qualified'])->get();
            $directEntries = $phase->competition->entries()->where('entry_phase_id', $phase->id)
                ->whereIn('status', ['eligible', 'assigned', 'qualified'])->get();
            $source = collect($source)->merge($directEntries)->unique('id')->values();

            if ($source->isEmpty() && ! ($progressiveFill && $phase->phase_type === 'bracket')) {
                throw ValidationException::withMessages(['phase' => 'La fase anterior todavía no tiene clasificados disponibles.']);
            }

            if ($phase->phase_type === 'slot_elimination') {
                return $this->createSlotElimination($phase, $previous);
            }

            if ($phase->phase_type === 'play_in') {
                return $this->createPlayIn($phase, $source);
            }

            if ($phase->phase_type === 'bracket') {
                $qualifiers = (int) data_get($phase->settings, 'qualifiers', 0);
                if ($qualifiers > 0
                    && $source->count() <= $qualifiers
                    && (! $progressiveFill || $previous?->status === 'completed')) {
                    $phase->update([
                        'status' => 'completed',
                        'settings' => array_merge($phase->settings ?? [], [
                            'qualified_entry_ids' => $source->pluck('id')->values()->all(),
                        ]),
                    ]);
                    $source->each(fn ($entry) => $entry->update(['status' => 'qualified']));

                    return 0;
                }
                $previousEntries = collect($source)
                    ->reject(fn ($entry): bool => (int) $entry->entry_phase_id === (int) $phase->id)
                    ->unique('id')->values();
                $directEntries = $directEntries->unique('id')->values();
                $configuredDirectCapacity = (int) data_get($phase->settings, 'direct_entry_seed_count', 0);
                $directCapacity = $directEntries->isNotEmpty()
                    ? ($configuredDirectCapacity > 0 ? $configuredDirectCapacity : $directEntries->count())
                    : 0;
                if ($directCapacity > 0 && $directEntries->count() > $directCapacity) {
                    throw ValidationException::withMessages([
                        'phase' => "Hay {$directEntries->count()} ingresos directos y solamente {$directCapacity} posiciones reservadas.",
                    ]);
                }
                // La configuración deportiva determina el cuadro, no la cantidad
                // encontrada durante una carga parcial. En el Circuito Argentino,
                // 32 ingresos directos y los 32 clasificados configurados forman
                // siempre un cuadro de 64, aunque todavía falte recuperar alguno.
                $expectedPrevious = $previous
                    ? (int) data_get($previous->settings, 'qualifiers', 0)
                    : 0;
                $lastRequiredSeed = $directCapacity > 0
                    ? $directCapacity + max($previousEntries->count(), $expectedPrevious)
                    : max($source->count(), $expectedPrevious);
                $fixedFinal = $this->usesFinalWithPairings($phase);
                $requiredSize = $fixedFinal ? 32 : $this->nextPowerOfTwo(max(2, $lastRequiredSeed));
                if ($fixedFinal && $preserveStartedMatches && (int) data_get($phase->settings, 'bracket_size') !== 32) {
                    throw ValidationException::withMessages(['phase' => 'La grilla anterior tiene partidos iniciados. Se debe conservar su estructura.']);
                }
                if ($fixedFinal && $source->count() > 64) {
                    throw ValidationException::withMessages(['phase' => 'Un solo emparejamiento por posición admite hasta 64 clasificados.']);
                }
                if ((int) data_get($phase->settings, 'bracket_size', 0) !== $requiredSize) {
                    $phase->update(['settings' => array_merge($phase->settings ?? [], [
                        'bracket_size' => $requiredSize,
                        'bracket_pairs' => $this->officialBracketPairs($requiredSize),
                    ])]);
                    $phase->refresh();
                }
            }

            if ($previous?->phase_type === 'zones'
                && in_array($phase->seeding_method, ['previous_results', 'manual'], true)) {
                $size = (int) data_get($phase->settings, 'bracket_size', 16);
                $seeded = [];
                $this->orderByPreviousPhaseResult($phase, $source)->take(($fixedFinal ?? false) ? 64 : $size)
                    ->each(function ($entry, int $index) use (&$seeded): void {
                        $seed = $index + 1;
                        $entry->update(['seed' => $seed, 'status' => 'assigned']);
                        $seeded[$seed] = $entry;
                    });
            } else {
                $seeded = $this->seedBracketEntries($phase, $source);
            }
            if ($seeded === [] && $source->isNotEmpty()) {
                $size = (int) data_get($phase->settings, 'bracket_size', 16);
                $ordered = $previous?->phase_type === 'zones'
                    ? $this->orderByPreviousPhaseResult($phase, $source)
                    : collect($source)->values();
                $ordered->take($size)->each(function ($entry, int $index) use (&$seeded): void {
                    $seed = $index + 1;
                    $entry->update(['seed' => $seed, 'status' => 'assigned']);
                    $seeded[$seed] = $entry;
                });
            }
            if ($seeded === [] && ! $progressiveFill) {
                throw ValidationException::withMessages([
                    'phase' => 'No se encontraron jugadores clasificados para completar la grilla final.',
                ]);
            }
            if (($fixedFinal ?? false) && ! $preserveStartedMatches) {
                $phase->update(['settings' => array_merge($phase->settings ?? [], [
                    'expected_participant_count' => min(32, count($seeded)),
                ])]);
            }
            if (($fixedFinal ?? false) && ! $preserveStartedMatches && $phase->matches()->exists()
                && ($phase->matches()->where('round_number', 1)->count() !== 16 || count($seeded) > 32)) {
                $phase->matches()->delete();
            }
            if ($preserveStartedMatches) {
                // Los pases LIBRES automáticos no son resultados deportivos y se
                // pueden recalcular. Los partidos realmente iniciados permanecen
                // intactos; solamente se actualizan los cruces todavía pendientes.
                $phase->matches()->where('is_bye', true)->update([
                    'set_scores' => null,
                    'player_one_actual_sets' => 0,
                    'player_two_actual_sets' => 0,
                    'player_one_computed_sets' => 0,
                    'player_two_computed_sets' => 0,
                    'player_one_points' => 0,
                    'player_two_points' => 0,
                    'winner_entry_id' => null,
                    'is_bye' => false,
                    'status' => 'pending',
                ]);
                $count = $this->syncProgressiveBracket($phase, $seeded, true);
            } elseif ($progressiveFill && $phase->matches()->exists()) {
                $count = $this->syncProgressiveBracket($phase, $seeded, $previous?->status === 'completed');
            } else {
                $count = $this->createEliminationBracket(
                    $phase,
                    $seeded,
                    ! $progressiveFill || $previous?->status === 'completed',
                );
            }
            if (($fixedFinal ?? false) && ! $preserveStartedMatches) {
                foreach ($phase->matches()->where('status', 'pending')->get() as $match) {
                    $saved = $savedSchedules->get($match->round_number.':'.$match->bracket_order);
                    if ($saved && ($match->round_number !== 0 || ! $saved->player_one_entry_id || ($saved->player_one_entry_id === $match->player_one_entry_id
                        && $saved->player_two_entry_id === $match->player_two_entry_id))) {
                        $match->update(['scheduled_at' => $saved->scheduled_at, 'table_number' => $saved->table_number, 'status' => 'scheduled']);
                    }
                }
            }
            $phase->update([
                'status' => $preserveStartedMatches && $phase->displayStatus() === 'in_progress' ? 'in_progress' : 'ready',
                'settings' => array_merge($phase->settings ?? [], ['bracket_build_version' => ($fixedFinal ?? false) ? 4 : 3]),
            ]);

            return $count;
        });
    }

    /**
     * Devuelve candidatos habilitados para el sorteo o armado manual de la fase.
     */
    public function drawCandidates(FiveQuillasPhase $phase)
    {
        $previous = $this->previousPhase($phase);
        if ($phase->seeding_method === 'number_draw' && $previous?->phase_type === 'zones') {
            // Para sortear durante las zonas sólo sirven puestos ya proclamados;
            // las estadísticas parciales no determinan todavía un clasificado.
            $winnerIds = $previous->matches()->where('status', 'completed')
                ->whereIn('label', ['Definición del primer puesto', 'Definición del segundo puesto'])
                ->pluck('winner_entry_id')->filter()->unique();
            $source = $phase->competition->entries()->whereIn('id', $winnerIds)
                ->where('status', '!=', 'withdrawn')->get();
        } else {
            $source = $previous
                ? $this->qualifiedEntriesFromPhase($previous)
                : $phase->competition->entries()->whereIn('status', ['eligible', 'assigned', 'qualified'])->get();
        }
        $direct = $phase->competition->entries()->where('entry_phase_id', $phase->id)
            ->whereIn('status', ['eligible', 'assigned', 'qualified'])->get();

        $candidates = collect($source)->merge($direct)->unique('id');
        // Cuando existe un bloque reservado de preclasificados, esos jugadores
        // ya tienen posición fija y no participan del sorteo de las plazas que
        // llegan desde la fase anterior.
        if ($phase->seeding_method === 'number_draw'
            && (int) data_get($phase->settings, 'direct_entry_seed_count', 0) > 0) {
            $candidates = $candidates->reject(
                fn ($entry): bool => (int) $entry->entry_phase_id === (int) $phase->id
            );
        }

        return $candidates->each->loadMissing('player')->values();
    }

    /**
     * Obtiene el orden editable de participantes que alimentará la primera ronda.
     */
    public function bracketParticipantRows(FiveQuillasPhase $phase): array
    {
        $phase->loadMissing('competition');
        $this->refreshEntryPhaseAssignments($phase->competition);
        $phase->refresh()->loadMissing('competition');
        $previous = $this->previousPhase($phase);
        $qualified = $previous
            ? $this->qualifiedEntriesFromPhase($previous)
            : $phase->competition->entries()->whereIn('status', ['eligible', 'assigned', 'qualified'])
                ->with('player')->get();
        $direct = $phase->competition->entries()->where('entry_phase_id', $phase->id)
            ->whereIn('status', ['eligible', 'assigned', 'qualified'])
            ->with('player')->get()->unique('id')->values();
        $qualified = collect($qualified)->reject(fn ($entry): bool => $direct->contains('id', $entry->id))
            ->each->loadMissing('player')->unique('id')->values();
        $configuredDirectCapacity = (int) data_get($phase->settings, 'direct_entry_seed_count', 0);
        $directCapacity = $direct->isNotEmpty()
            ? ($configuredDirectCapacity > 0 ? $configuredDirectCapacity : $direct->count())
            : 0;
        $overrides = collect($phase->seeding_method === 'previous_results'
            ? [] : data_get($phase->settings, 'participant_seed_overrides', []))
            ->mapWithKeys(fn ($seed, $entryId): array => [(int) $entryId => (int) $seed]);
        $rank = fn ($entry): int => $entry->national_ranking_snapshot ?: PHP_INT_MAX;
        $direct = $direct->sortBy($rank)->values();
        // El bloque reservado es estricto. Si el horario NACIONALES o MASTER
        // contiene más inscriptos que lugares directos, los de peor ranking pasan
        // al bloque de emparejamiento/reclasificación. Nunca pueden invadir la
        // primera posición reservada para los clasificados, que antes provocaba
        // que 61 registros terminaran mostrando solamente 60 jugadores.
        $directOverflow = $directCapacity > 0 ? $direct->slice($directCapacity) : collect();
        $direct = $directCapacity > 0 ? $direct->take($directCapacity)->values() : $direct;
        $qualified = $qualified->concat($directOverflow)->unique('id');
        $qualified = $phase->seeding_method === 'previous_results'
            ? $this->orderByPreviousPhaseResult($phase, $qualified)
            : $qualified->sortBy($rank)->values();

        // Descarta posiciones heredadas de cuadros anteriores (por ejemplo 128)
        // y cualquier duplicado. Así todos los jugadores aparecen una sola vez en
        // la grilla vigente y el formulario puede guardarse sin falsas diferencias.
        $usedSeeds = collect();
        $assignSeeds = function ($entries, int $start, int $end) use ($overrides, $usedSeeds): array {
            $next = $start;
            return $entries->mapWithKeys(function ($entry) use ($overrides, $usedSeeds, &$next, $start, $end): array {
                $requested = (int) $overrides->get((int) $entry->id, 0);
                $seed = $requested >= $start && $requested <= $end && ! $usedSeeds->contains($requested)
                    ? $requested
                    : 0;
                while ($seed === 0 && $next <= $end) {
                    if (! $usedSeeds->contains($next)) { $seed = $next; }
                    $next++;
                }
                $usedSeeds->push($seed);
                return [(int) $entry->id => $seed];
            })->all();
        };
        $directSeeds = $assignSeeds($direct, 1, max(1, $directCapacity));
        $qualifiedStart = $directCapacity + 1;
        $qualifiedSeeds = $assignSeeds($qualified, $qualifiedStart, $directCapacity + $qualified->count());
        $expectedQualified = $previous
            ? (int) data_get($previous->settings, 'qualifiers', 0)
            : 0;
        $requiredSize = $this->usesFinalWithPairings($phase) ? 32 : $this->nextPowerOfTwo(max(
            2,
            $directCapacity + max($qualified->count(), $expectedQualified),
        ));
        if ((int) data_get($phase->settings, 'bracket_size', 0) !== $requiredSize
            && (! $this->usesFinalWithPairings($phase) || ! $phase->matches()->whereIn('status', ['called', 'in_progress', 'completed', 'suspended'])->where('is_bye', false)->exists())) {
            $phase->update(['settings' => array_merge($phase->settings ?? [], [
                'bracket_size' => $requiredSize,
                'bracket_pairs' => $this->officialBracketPairs($requiredSize),
                'participant_seed_overrides' => [],
            ])]);
        }

        return $direct->map(fn ($entry, int $index): array => [
            'entry_id' => (int) $entry->id,
            'player_name' => (string) ($entry->player?->full_name ?? 'Jugador sin nombre'),
            'origin' => 'Ingreso directo en '.$phase->name,
            'ranking' => $entry->national_ranking_snapshot,
            'seed_position' => $directSeeds[(int) $entry->id],
            'origin_type' => 'direct',
        ])->concat($qualified->map(fn ($entry, int $index): array => [
            'entry_id' => (int) $entry->id,
            'player_name' => (string) ($entry->player?->full_name ?? 'Jugador sin nombre'),
            'origin' => $directOverflow->contains('id', $entry->id)
                ? 'Emparejamiento / reclasificación por ranking'
                : 'Clasificado de '.($previous?->name ?? 'la fase anterior'),
            'ranking' => $entry->national_ranking_snapshot,
            'seed_position' => $qualifiedSeeds[(int) $entry->id],
            'origin_type' => 'qualified',
        ]))->sortBy('seed_position')->values()->all();
    }

    /**
     * Construye las filas de presentación con posición, origen y criterio histórico.
     */
    public function bracketParticipantDisplayRows(FiveQuillasPhase $phase): array
    {
        if ($phase->matches()->exists()) {
            $entryIds = $phase->matches()->where('round_number', 1)->get()
                ->flatMap(fn ($match): array => [
                    $match->player_one_entry_id,
                    $match->player_two_entry_id,
                ])->filter()->map(fn ($id): int => (int) $id)->unique();
            $previous = $this->previousPhase($phase);

            return $phase->competition->entries()->with('player')->whereIn('id', $entryIds)->get()
                ->sortBy(fn ($entry): array => [
                    $entry->seed ?: PHP_INT_MAX,
                    $entry->national_ranking_snapshot ?: PHP_INT_MAX,
                ])->values()->map(fn ($entry): array => [
                    'entry_id' => (int) $entry->id,
                    'player_name' => (string) ($entry->player?->full_name ?? 'Jugador sin nombre'),
                    'origin' => (int) $entry->entry_phase_id === (int) $phase->id
                        ? 'Ingreso directo en '.$phase->name
                        : 'Clasificado de '.($previous?->name ?? 'la fase anterior'),
                    'ranking' => $entry->national_ranking_snapshot,
                    'seed_position' => $entry->seed,
                ])->all();
        }

        return $this->bracketParticipantRows($phase);
    }

    /**
     * Devuelve los clasificados ordenados según el método de ingreso de la fase siguiente.
     */
    public function qualifiedParticipantRows(FiveQuillasPhase $phase): array
    {
        $nextPhaseId = (int) data_get($phase->settings, 'next_phase_id', 0);
        $nextPhase = $nextPhaseId > 0
            ? $phase->competition->phases()->where('is_enabled', true)->find($nextPhaseId)
            : $phase->competition->phases()->where('is_enabled', true)
                ->where('sort_order', '>', $phase->sort_order)->orderBy('sort_order')->first();
        if (! $nextPhase) {
            return [];
        }

        $classificationMethod = (string) $nextPhase->seeding_method;
        $zoneRows = collect();
        $phaseMatches = collect();

        if ($phase->phase_type === 'zones') {
            // La vista histórica usa exclusivamente las posiciones y estadísticas
            // persistidas al disputar la competencia. Consultarla no recalcula ni
            // modifica la clasificación con datos actuales.
            $zoneRows = $phase->groups()->with('groupEntries.entry.player')->orderBy('id')->get()
                ->flatMap->groupEntries->whereIn('final_place', [1, 2])
                ->sort(function ($left, $right) use ($classificationMethod): int {
                    if ($classificationMethod === 'national_ranking') {
                        return [
                            $left->entry?->national_ranking_snapshot ?: PHP_INT_MAX,
                            (int) $left->entry_id,
                        ] <=> [
                            $right->entry?->national_ranking_snapshot ?: PHP_INT_MAX,
                            (int) $right->entry_id,
                        ];
                    }
                    if (in_array($classificationMethod, ['number_draw', 'automatic_draw'], true)) {
                        return [
                            $left->entry?->seed ?: PHP_INT_MAX,
                            (int) $left->entry_id,
                        ] <=> [
                            $right->entry?->seed ?: PHP_INT_MAX,
                            (int) $right->entry_id,
                        ];
                    }
                    foreach ([
                        [(int) $left->final_place, (int) $right->final_place, 'asc'],
                        [(int) $left->sets_difference, (int) $right->sets_difference, 'desc'],
                        [(float) $left->points_average, (float) $right->points_average, 'desc'],
                        [(int) $left->points_for, (int) $right->points_for, 'desc'],
                    ] as [$a, $b, $direction]) {
                        if ($a !== $b) { return $direction === 'asc' ? $a <=> $b : $b <=> $a; }
                    }

                    return (int) $left->entry_id <=> (int) $right->entry_id;
                })->values();
            $entries = $zoneRows->pluck('entry')->filter()->unique('id')->values();
            $zoneRows = $zoneRows->keyBy('entry_id');
        } else {
            $entries = collect($this->qualifiedEntriesFromPhase($phase))->unique('id');
            $winnerMatches = $phase->matches()->where('status', 'completed')->whereNotNull('winner_entry_id');
            if ($phase->phase_type !== 'slot_elimination') {
                $winnerMatches->where('round_number', (int) $phase->matches()->max('round_number'));
            }
            $historicalOrder = $winnerMatches->orderBy('round_number')->orderBy('bracket_order')
                ->pluck('winner_entry_id')->map(fn ($id): int => (int) $id)->unique()->values();
            $phaseMatches = $phase->matches()->where('status', 'completed')->get();
            $entries = $entries->sort(function ($left, $right) use ($classificationMethod, $historicalOrder, $phaseMatches): int {
                $leftHistorical = $historicalOrder->search((int) $left->id);
                $rightHistorical = $historicalOrder->search((int) $right->id);
                $leftHistorical = $leftHistorical === false ? PHP_INT_MAX : (int) $leftHistorical;
                $rightHistorical = $rightHistorical === false ? PHP_INT_MAX : (int) $rightHistorical;

                // El orden corresponde al método configurado en la fase siguiente.
                // Ranking y sorteo son valores históricos persistidos; consultar
                // la lista nunca los recalcula con datos actuales.
                $comparison = match ($classificationMethod) {
                    'national_ranking' => ($left->national_ranking_snapshot ?: PHP_INT_MAX)
                        <=> ($right->national_ranking_snapshot ?: PHP_INT_MAX),
                    'number_draw', 'automatic_draw' => ($left->seed ?: PHP_INT_MAX)
                        <=> ($right->seed ?: PHP_INT_MAX),
                    'previous_results' => $this->compareQualifiedPhasePerformance(
                        $phaseMatches,
                        (int) $left->id,
                        (int) $right->id,
                        $leftHistorical,
                        $rightHistorical,
                    ),
                    default => $leftHistorical <=> $rightHistorical,
                };

                if ($comparison !== 0) {
                    return $comparison;
                }

                return [
                    $left->national_ranking_snapshot ?: PHP_INT_MAX,
                    $left->player?->last_name ?? '',
                    (int) $left->id,
                ] <=> [
                    $right->national_ranking_snapshot ?: PHP_INT_MAX,
                    $right->player?->last_name ?? '',
                    (int) $right->id,
                ];
            })->values();
        }

        return $entries->values()->map(function ($entry, int $index) use (
            $phase,
            $nextPhase,
            $classificationMethod,
            $zoneRows,
            $phaseMatches,
        ): array {
            $entry->loadMissing('player.club');
            $zoneRow = $zoneRows->get((int) $entry->id);
            $performance = $zoneRow
                ? [
                    'sets_difference' => (int) $zoneRow->sets_difference,
                    'average' => (float) $zoneRow->points_average,
                ]
                : ($classificationMethod === 'previous_results'
                    ? $this->entryPerformance($phaseMatches, (int) $entry->id)
                    : ['sets_difference' => null, 'average' => null]);

            return [
                'position' => $index + 1,
                'player' => (string) ($entry->player?->full_name ?? 'Jugador sin nombre'),
                'club' => (string) $entry->player?->club?->name,
                'ranking' => $entry->national_ranking_snapshot,
                'draw_number' => $entry->seed,
                'zone_position' => $zoneRow?->final_place,
                'sets_difference' => $performance['sets_difference'],
                'average' => $performance['average'],
                'classification_method' => $classificationMethod,
                'origin' => 'Clasificado de '.$phase->name,
                'next_phase' => $nextPhase->name,
            ];
        })->all();
    }

    /**
     * Compara dos clasificados por posición, diferencia de sets y promedio de la fase anterior.
     */
    private function compareQualifiedPhasePerformance(
        $matches,
        int $leftEntryId,
        int $rightEntryId,
        int $leftHistorical,
        int $rightHistorical,
    ): int {
        $leftStats = $this->entryPerformance($matches, $leftEntryId);
        $rightStats = $this->entryPerformance($matches, $rightEntryId);
        foreach (['sets_difference', 'average'] as $field) {
            if ($leftStats[$field] !== $rightStats[$field]) {
                return $rightStats[$field] <=> $leftStats[$field];
            }
        }

        if ($leftHistorical !== $rightHistorical) {
            return $leftHistorical <=> $rightHistorical;
        }

        return $leftEntryId <=> $rightEntryId;
    }

    /**
     * Proyecta los enfrentamientos de primera ronda a partir de las posiciones de la llave.
     */
    public function bracketMatchupRows(FiveQuillasPhase $phase): array
    {
        $participants = collect($this->bracketParticipantRows($phase));
        $bySeed = $participants->keyBy('seed_position');
        $configuredCapacity = (int) data_get($phase->settings, 'direct_entry_seed_count', 0);
        $directCapacity = $participants->where('origin_type', 'direct')->isNotEmpty()
            ? max($configuredCapacity, $participants->where('origin_type', 'direct')->count())
            : 0;
        $previous = $this->previousPhase($phase);
        $expectedQualified = $previous
            ? (int) data_get($previous->settings, 'qualifiers', 0)
            : 0;
        $size = $this->usesFinalWithPairings($phase) ? 32 : $this->nextPowerOfTwo(max(
            2,
            $directCapacity + max($participants->where('origin_type', 'qualified')->count(), $expectedQualified),
        ));

        return collect($this->officialBracketPairs($size))->map(function (array $pair, int $index) use ($bySeed): array {
            $one = $bySeed->get($pair[0]);
            $two = $bySeed->get($pair[1]);

            return [
                'player_one_seed' => $pair[0],
                'player_one_entry_id' => $one['entry_id'] ?? null,
                'player_two_seed' => $pair[1],
                'player_two_entry_id' => $two['entry_id'] ?? null,
            ];
        })->all();
    }

    /**
     * Valida y persiste correcciones de participantes sin alterar los números de posición.
     */
    public function saveBracketParticipantOrder(FiveQuillasPhase $phase, array $rows): void
    {
        $expected = collect($this->bracketParticipantRows($phase))->keyBy('entry_id');
        $submitted = collect($rows)->keyBy(fn (array $row): int => (int) ($row['entry_id'] ?? 0));
        if ($submitted->keys()->sort()->values()->all() !== $expected->keys()->sort()->values()->all()) {
            throw ValidationException::withMessages([
                'participants' => 'La lista cambió mientras estaba abierta. Volvé a abrirla para revisar todos los participantes.',
            ]);
        }
        $directCount = $expected->where('origin_type', 'direct')->count();
        $configuredDirectCapacity = (int) data_get($phase->settings, 'direct_entry_seed_count', 0);
        $directCapacity = $directCount > 0
            ? ($configuredDirectCapacity > 0 ? $configuredDirectCapacity : $directCount)
            : 0;
        if ($directCount > $directCapacity) {
            throw ValidationException::withMessages([
                'participants' => "Hay {$directCount} ingresos directos y solamente {$directCapacity} posiciones reservadas.",
            ]);
        }
        $seeds = $submitted->map(fn (array $row): int => (int) ($row['seed_position'] ?? 0));
        if ($seeds->contains(fn (int $seed): bool => $seed < 1) || $seeds->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['participants' => 'Cada participante debe tener una posición diferente y mayor que cero.']);
        }
        $qualifiedCount = $expected->where('origin_type', 'qualified')->count();
        $maximumSeed = $this->nextPowerOfTwo(max(2, $directCapacity + $qualifiedCount));
        if ($seeds->contains(fn (int $seed): bool => $seed > $maximumSeed)) {
            throw ValidationException::withMessages([
                'participants' => "Las posiciones de esta fase deben estar comprendidas entre 1 y {$maximumSeed}.",
            ]);
        }
        foreach ($submitted as $entryId => $row) {
            $expectedRow = $expected->get((int) $entryId);
            $seed = (int) $row['seed_position'];
            if ($expectedRow['origin_type'] === 'direct' && $seed > $directCapacity) {
                throw ValidationException::withMessages(['participants' => "Los ingresos directos deben permanecer entre las posiciones 1 y {$directCapacity}."]);
            }
            if ($expectedRow['origin_type'] === 'qualified' && $seed <= $directCapacity) {
                throw ValidationException::withMessages(['participants' => 'Los clasificados de la fase anterior deben ubicarse después de las posiciones reservadas para ingreso directo.']);
            }
        }
        $phase->update(['settings' => array_merge($phase->settings ?? [], [
            'participant_seed_overrides' => $submitted->mapWithKeys(
                fn (array $row, $entryId): array => [(int) $entryId => (int) $row['seed_position']]
            )->all(),
        ])]);
    }

    /**
     * Persiste los números de sorteo y evita duplicados dentro de la fase.
     */
    public function saveDrawNumbers(FiveQuillasPhase $phase, array $rows): void
    {
        $candidates = $this->drawCandidates($phase)->keyBy('id');
        $size = $this->usesFinalWithPairings($phase)
            ? min(64, max(32, $candidates->count(), $this->expectedZoneQualifiers($this->previousPhase($phase))))
            : (int) data_get($phase->settings, 'bracket_size', 16);
        $directCapacity = (int) data_get($phase->settings, 'direct_entry_seed_count', 0);
        $numbers = collect($rows)->pluck('draw_number')->filter()->map(fn ($number): int => (int) $number);
        if ($numbers->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['draws' => 'Los números de sorteo no pueden repetirse.']);
        }
        if ($numbers->contains(fn (int $number): bool => $number < 1 || $number > $size)) {
            throw ValidationException::withMessages(['draws' => "Los números deben estar comprendidos entre 1 y {$size}."]);
        }
        if ($directCapacity > 0 && $numbers->contains(fn (int $number): bool => $number <= $directCapacity)) {
            throw ValidationException::withMessages([
                'draws' => 'Las posiciones 1 a '.$directCapacity.' están reservadas para los preclasificados.',
            ]);
        }
        foreach ($rows as $row) {
            $entry = $candidates->get((int) ($row['entry_id'] ?? 0));
            if ($entry && filled($row['draw_number'] ?? null)) {
                $entry->update(['seed' => (int) $row['draw_number']]);
            }
        }
        $phase->update(['settings' => array_merge($phase->settings ?? [], [
            'draw_seed_assignments' => collect($rows)
                ->filter(fn (array $row): bool => filled($row['draw_number'] ?? null))
                ->mapWithKeys(fn (array $row): array => [(int) $row['entry_id'] => (int) $row['draw_number']])
                ->all(),
        ])]);
        $this->ensureBracketSkeleton($phase->fresh());
    }

    /** Guarda un sorteo individual sin reemplazar los números de otros clasificados. */
    public function saveQualifiedDrawNumber(FiveQuillasPhase $phase, int $entryId, int $number): void
    {
        DB::transaction(function () use ($phase, $entryId, $number): void {
            FiveQuillasCompetition::query()->whereKey($phase->competition_id)->lockForUpdate()->firstOrFail();
            $phase = FiveQuillasPhase::query()->whereKey($phase->id)->lockForUpdate()->firstOrFail();
            if (! $phase->is_enabled || $phase->phase_type !== 'bracket' || $phase->seeding_method !== 'number_draw'
                || ! $this->drawCandidates($phase)->contains('id', $entryId)) {
                throw ValidationException::withMessages(['draw_number' => 'El jugador debe tener su clasificación confirmada para participar de este sorteo.']);
            }
            if ($phase->matches()->whereIn('status', ['called', 'in_progress', 'completed'])->where('is_bye', false)->exists()) {
                throw ValidationException::withMessages(['draw_number' => 'No se puede modificar el sorteo después de convocar o iniciar partidos de la grilla.']);
            }
            $this->ensureBracketSkeleton($phase);
            $phase->refresh();
            $assignments = collect(data_get($phase->settings, 'draw_seed_assignments', []));
            $assignments->put($entryId, $number);
            $this->saveDrawNumbers($phase, $assignments->map(fn ($seed, $id): array => [
                'entry_id' => (int) $id, 'draw_number' => (int) $seed,
            ])->values()->all());
        });
    }

    /**
     * Asocia a una entrada la regla de puntuación elegida por la organización.
     */
    public function assignSelectedScoringRule(FiveQuillasEntry $entry, string $ruleKey): void
    {
        $entry->loadMissing(['competition.tournament.type', 'registration']);
        if (! $entry->registration) {
            throw ValidationException::withMessages(['scoring_rule' => 'El jugador no tiene una inscripción vinculada.']);
        }
        $scoring = app(TournamentScoringService::class);
        if (str_starts_with($ruleKey, 'instance:')) {
            $scoring->assignByTournamentInstance($entry->registration, (int) Str::after($ruleKey, 'instance:'));
            return;
        }
        if (str_starts_with($ruleKey, 'code:')) {
            $scoring->assignByCode($entry->registration, Str::after($ruleKey, 'code:'));
            return;
        }
        throw ValidationException::withMessages(['scoring_rule' => 'Seleccioná una puntuación válida.']);
    }

    /**
     * Calcula los puntos propuestos para una posición final sin escribir datos.
     */
    public function proposedPointsForPlacement(Tournament $tournament, int $place): ?float
    {
        $rule = $this->ruleForPlacement(
            app(TournamentScoringService::class)->getRules($tournament),
            $place,
        );

        return $rule && array_key_exists('points', $rule) ? (float) $rule['points'] : null;
    }

    /**
     * Calcula los puntos propuestos para una entrada considerando instancia y regla asignada.
     */
    public function proposedPointsForEntry(Tournament $tournament, FiveQuillasCompetition $competition, FiveQuillasEntry $entry): ?float
    {
        $rule = $this->ruleForEntryPlacement(
            app(TournamentScoringService::class)->getRules($tournament),
            $competition,
            $entry,
        );

        return $rule && array_key_exists('points', $rule) ? (float) $rule['points'] : null;
    }

    /** Resuelve las reglas vigentes a partir de los puestos deportivos ya guardados. */
    public function finalScoringRulesByRegistration(FiveQuillasCompetition $competition, array $rules): array
    {
        $competition->loadMissing(['phases.matches', 'phases.groups.groupEntries', 'entries']);

        return $competition->entries->whereNotNull('final_position')->whereNotNull('tournament_registration_id')
            ->sortBy('final_position')->unique('tournament_registration_id')
            ->mapWithKeys(fn (FiveQuillasEntry $entry): array => [
                (int) $entry->tournament_registration_id => $this->ruleForEntryPlacement($rules, $competition, $entry),
            ])->all();
    }

    /**
     * Confirma las puntuaciones finales de forma idempotente y devuelve un resumen de la operación.
     */
    public function commitFinalScoring(FiveQuillasCompetition $competition): array
    {
        $competition->loadMissing('tournament.type');
        $tournament = $competition->tournament;
        $scoring = app(TournamentScoringService::class);
        $rules = $scoring->getRules($tournament);

        if ($competition->status !== 'completed'
            || $competition->phases()->where('is_enabled', true)->where('status', '!=', 'completed')->exists()) {
            throw ValidationException::withMessages([
                'scoring' => 'Finalizá todas las fases antes de guardar la puntuación definitiva.',
            ]);
        }

        if (! $tournament->type?->assigns_points || $tournament->type?->scoring_method !== 'position') {
            throw ValidationException::withMessages([
                'scoring' => 'El tipo de torneo no está configurado para asignar puntuación por posición.',
            ]);
        }
        if ($rules === []) {
            throw ValidationException::withMessages([
                'scoring' => 'El tipo de torneo no tiene una tabla de puntuación configurada.',
            ]);
        }

        $summary = DB::transaction(function () use ($competition, $tournament, $scoring, $rules): array {
            $entries = $competition->entries()->whereNotNull('final_position')
                ->orderBy('final_position')->get()
                ->unique('tournament_registration_id')->values();
            $registrationIds = $entries->pluck('tournament_registration_id')->filter()->values();
            $registrations = TournamentRegistration::query()->where('tournament_id', $tournament->id)
                ->whereKey($registrationIds)->lockForUpdate()->get()->keyBy('id');
            $result = ['assigned' => 0, 'existing' => 0, 'without_rule' => 0, 'without_registration' => 0];

            foreach ($entries as $entry) {
                $registration = $registrations->get((int) $entry->tournament_registration_id);
                if (! $registration) {
                    $result['without_registration']++;
                    continue;
                }
                $rule = $this->ruleForEntryPlacement($rules, $competition, $entry);
                if (! $rule) {
                    $result['without_rule']++;
                    continue;
                }
                $expectedPoints = $registration->status === 'ausente' ? 0.0 : (float) $rule['points'];
                $expectedDescription = ($registration->status === 'ausente' ? 'Ausente · ' : '').(string) $rule['description'];
                if ($registration->points !== null && (float) $registration->points === $expectedPoints
                    && (string) $registration->result_code === (string) ($rule['code'] ?? '')
                    && (string) $registration->result_description === $expectedDescription
                    && ($registration->status !== 'ausente'
                        || (float) $registration->penalty_points === $scoring->absencePenaltyForRule($registration, $rule))) {
                    $result['existing']++;
                    continue;
                }

                if ($scoring->usesOfficialInstances($tournament) && ! empty($rule['tournament_instance_id'])) {
                    $scoring->assignByTournamentInstance($registration, (int) $rule['tournament_instance_id']);
                } elseif (! empty($rule['code'])) {
                    $scoring->assignByCode($registration, (string) $rule['code']);
                } else {
                    $result['without_rule']++;
                    continue;
                }
                $result['assigned']++;
            }

            $competition->update(['settings' => array_merge($competition->settings ?? [], [
                'scoring_confirmed_at' => now()->toIso8601String(),
                'scoring_confirmed_by' => auth()->id(),
            ])]);

            return $result;
        });

        if ($summary['assigned'] > 0 && $tournament->type?->affects_ranking) {
            RankingService::syncGeneralRanking();
        }

        return $summary;
    }

    /**
     * Construye automáticamente los cruces por horario desde los clasificados disponibles.
     */
    private function createSlotElimination(FiveQuillasPhase $phase, ?FiveQuillasPhase $previous): int
    {
        if (! $previous || $previous->phase_type !== 'zones') {
            throw ValidationException::withMessages(['phase' => 'La eliminación por horario requiere una fase de zonas anterior.']);
        }

        $configuredCrossings = data_get($phase->settings, 'slot_crossings', []);
        if (is_array($configuredCrossings) && $configuredCrossings !== []) {
            return $this->createManualSlotElimination($phase, $configuredCrossings);
        }

        $groups = $previous->groups()->with(['groupEntries.entry'])->orderBy('tournament_slot_id')->orderBy('sort_order')->get()
            ->groupBy('tournament_slot_id');
        $order = 0;
        $availableMatches = 0;
        foreach ($groups as $slotGroups) {
            $slotGroups = $slotGroups->values();
            for ($index = 0; $index < $slotGroups->count(); $index += 2) {
                $left = $slotGroups->get($index);
                $right = $slotGroups->get($index + 1);
                if (! $right) { continue; }
                $leftRows = $left->groupEntries->keyBy('final_place');
                $rightRows = $right->groupEntries->keyBy('final_place');
                foreach ([[$leftRows->get(1), $rightRows->get(2)], [$rightRows->get(1), $leftRows->get(2)]] as $pair) {
                    $order++;
                    if (! $pair[0] || ! $pair[1]) { continue; }
                    $availableMatches++;
                    $match = $phase->matches()->where('round_number', 1)
                        ->where('bracket_order', $order)->first();
                    $attributes = [
                        'round_number' => 1, 'bracket_order' => $order,
                        'label' => 'Cruce por horario '.$order,
                        'player_one_entry_id' => $pair[0]->entry_id,
                        'player_two_entry_id' => $pair[1]->entry_id,
                        'is_public' => (bool) $phase->is_public,
                    ];
                    if (! $match) {
                        $phase->matches()->create($attributes);
                    } elseif ($match->status !== 'completed') {
                        $match->update($attributes);
                    }
                }
            }
        }
        if ($availableMatches === 0) {
            throw ValidationException::withMessages(['phase' => 'Finalizá y clasificá las zonas antes de crear los cruces.']);
        }
        $phase->update([
            'status' => $phase->matches()->whereIn('status', ['in_progress', 'completed'])->exists()
                ? 'in_progress'
                : 'ready',
        ]);
        return $availableMatches;
    }

    /**
     * Devuelve primeros y segundos clasificados disponibles para cruces del mismo horario.
     */
    public function slotEliminationCandidates(FiveQuillasPhase $phase)
    {
        $previous = $this->previousPhase($phase);
        if (! $previous || $previous->phase_type !== 'zones') {
            return collect();
        }

        return $this->qualifiedZoneRows($previous)
            ->each->loadMissing(['entry.player.club', 'group.slot'])
            ->filter(fn ($row): bool => (bool) $row->entry && (bool) $row->group?->tournament_slot_id)
            ->values();
    }

    /**
     * Resuelve la fase anterior explícita o, como respaldo, la fase habilitada precedente.
     */
    public function previousPhaseFor(FiveQuillasPhase $phase): ?FiveQuillasPhase
    {
        return $this->previousPhase($phase);
    }

    /**
     * Agrega o actualiza cruces manuales sin borrar partidos ya iniciados o finalizados.
     */
    public function createManualSlotElimination(FiveQuillasPhase $phase, array $crossings): int
    {
        return DB::transaction(function () use ($phase, $crossings): int {
            $this->lockCompetition($phase->competition_id);
            if ($phase->phase_type !== 'slot_elimination') {
                throw ValidationException::withMessages(['crossings' => 'La fase seleccionada no corresponde a cruces por horario.']);
            }
            $previous = $this->previousPhase($phase);
            if (! $previous || $previous->phase_type !== 'zones') {
                throw ValidationException::withMessages(['crossings' => 'La fase anterior debe ser una fase de zonas.']);
            }
            $groups = $previous->groups()->with('groupEntries')->get()->keyBy('id');
            $rows = collect($crossings)->map(fn (array $row): array => [
                'match_id' => (int) ($row['match_id'] ?? 0),
                'slot_id' => (int) ($row['slot_id'] ?? 0),
                'first_group_id' => (int) ($row['first_group_id'] ?? 0),
                'second_group_id' => (int) ($row['second_group_id'] ?? 0),
            ])->filter(fn (array $row): bool => $row['first_group_id'] > 0 || $row['second_group_id'] > 0)->values();

            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['crossings' => 'Agregá al menos un enfrentamiento.']);
            }
            $usedFirstGroups = collect();
            $usedSecondGroups = collect();
            foreach ($rows as $index => $row) {
                $firstGroup = $groups->get($row['first_group_id']);
                $secondGroup = $groups->get($row['second_group_id']);
                if (! $firstGroup || ! $secondGroup) {
                    throw ValidationException::withMessages(['crossings' => 'El cruce '.($index + 1).' debe indicar dos zonas válidas.']);
                }
                if ((int) $firstGroup->tournament_slot_id !== $row['slot_id']
                    || (int) $secondGroup->tournament_slot_id !== $row['slot_id']) {
                    throw ValidationException::withMessages(['crossings' => 'Las dos zonas del cruce '.($index + 1).' deben pertenecer al mismo horario.']);
                }
                if ((int) $firstGroup->id === (int) $secondGroup->id) {
                    throw ValidationException::withMessages(['crossings' => 'El 1.º y el 2.º del cruce '.($index + 1).' deben provenir de zonas distintas.']);
                }
                $usedFirstGroups->push((int) $firstGroup->id);
                $usedSecondGroups->push((int) $secondGroup->id);
            }
            if ($usedFirstGroups->duplicates()->isNotEmpty() || $usedSecondGroups->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['crossings' => 'Cada puesto clasificado de una zona puede utilizarse una sola vez.']);
            }

            $existingMatches = $phase->matches()->get()->keyBy('id');
            $matchesByOrder = $existingMatches->keyBy(fn ($match): int => (int) $match->bracket_order);
            $rows = $rows->map(function (array $row, int $index) use ($matchesByOrder): array {
                if ($row['match_id'] < 1 && $matchesByOrder->has($index + 1)) {
                    $row['match_id'] = (int) $matchesByOrder->get($index + 1)->id;
                }

                return $row;
            });
            $submittedMatchIds = $rows->pluck('match_id')->filter()->unique();
            $removedLockedMatch = $existingMatches->first(fn ($match): bool =>
                in_array($match->status, ['in_progress', 'completed'], true)
                && ! $submittedMatchIds->contains((int) $match->id)
            );
            if ($removedLockedMatch) {
                throw ValidationException::withMessages(['crossings' => 'No se puede eliminar un cruce que ya tiene el partido iniciado o finalizado.']);
            }

            $keptMatchIds = collect();
            $settingsRows = collect();
            foreach ($rows as $index => $row) {
                $firstGroup = $groups->get($row['first_group_id']);
                $secondGroup = $groups->get($row['second_group_id']);
                $crossing = [
                    'slot_id' => $row['slot_id'],
                    'first_group_id' => $row['first_group_id'],
                    'second_group_id' => $row['second_group_id'],
                ];
                $attributes = [
                    'round_number' => 1,
                    'bracket_order' => $index + 1,
                    'label' => 'Cruce por horario '.($index + 1),
                    'player_one_entry_id' => $firstGroup->groupEntries->firstWhere('final_place', 1)?->entry_id,
                    'player_two_entry_id' => $secondGroup->groupEntries->firstWhere('final_place', 2)?->entry_id,
                    'set_scores' => ['slot_crossing' => $crossing],
                    'is_public' => (bool) $phase->is_public,
                ];
                $match = $row['match_id'] > 0 ? $existingMatches->get($row['match_id']) : null;
                if ($row['match_id'] > 0 && ! $match) {
                    throw ValidationException::withMessages(['crossings' => 'Uno de los cruces indicados ya no pertenece a esta fase.']);
                }
                if ($match && in_array($match->status, ['in_progress', 'completed'], true)) {
                    $stored = data_get($match->set_scores, 'slot_crossing');
                    if (is_array($stored) && (
                        (int) ($stored['slot_id'] ?? 0) !== $crossing['slot_id']
                        || (int) ($stored['first_group_id'] ?? 0) !== $crossing['first_group_id']
                        || (int) ($stored['second_group_id'] ?? 0) !== $crossing['second_group_id']
                    )) {
                        throw ValidationException::withMessages(['crossings' => 'No se puede cambiar un cruce cuyo partido ya comenzó.']);
                    }
                } elseif ($match) {
                    $match->update($attributes);
                } else {
                    $match = $phase->matches()->create($attributes);
                }
                $keptMatchIds->push((int) $match->id);
                $settingsRows->push($crossing);
            }

            $phase->matches()->whereNotIn('id', $keptMatchIds->all())
                ->where('status', 'pending')->delete();
            $phase->update([
                'status' => $phase->matches()->whereIn('status', ['in_progress', 'completed'])->exists()
                    ? 'in_progress'
                    : 'ready',
                'settings' => array_merge($phase->settings ?? [], ['slot_crossings' => $settingsRows->all()]),
            ]);

            return $rows->count();
        });
    }

    /**
     * Conserva en el resultado los metadatos que identifican el cruce configurado.
     */
    private function scoresWithCrossingMetadata(FiveQuillasMatch $match, array $scores): array
    {
        $crossing = data_get($match->set_scores, 'slot_crossing');

        return is_array($crossing)
            ? ['slot_crossing' => $crossing, ...$scores]
            : $scores;
    }

    /**
     * Obtiene la menor potencia de dos capaz de contener la cantidad indicada.
     */
    private function nextPowerOfTwo(int $value): int
    {
        $size = 2;
        while ($size < $value) {
            $size *= 2;
        }

        return $size;
    }

    /** Prepara sólo los emparejamientos necesarios una vez confirmados los clasificados. */
    public function skipUnnecessaryCircuitPlayIn(FiveQuillasCompetition $competition): void
    {
        DB::transaction(function () use ($competition): void {
            FiveQuillasCompetition::query()->whereKey($competition->id)->lockForUpdate()->firstOrFail();
            $this->reconcileCircuitPlayIn($competition);
        });
    }

    /**
     * Sincroniza los cruces de ingreso del circuito con sus clasificados y resultados vigentes.
     */
    private function reconcileCircuitPlayIn(FiveQuillasCompetition $competition): void
    {
        if (data_get($competition->settings, 'format') !== 'circuit_argentino') {
            return;
        }
        $phase = $competition->phases()->where('code', 'national-play-in')->where('is_enabled', true)->first();
        if (! $phase || $phase->matches()->exists()) {
            return;
        }
        $previous = $this->previousPhase($phase);
        if (! $previous || $previous->status !== 'completed' || ! $this->circuitCrossingsAreComplete($phase)) {
            return;
        }
        $qualified = $this->qualifiedEntriesFromPhase($previous);
        if ($qualified->count() > 32 && $qualified->count() <= 64) {
            $this->createPlayIn($phase, $qualified);

            return;
        }
        if ($qualified->count() !== 32) {
            return;
        }
        $phase->update(['is_enabled' => false, 'status' => 'completed', 'settings' => array_merge($phase->settings ?? [], [
            'qualifiers' => 32,
            'qualified_entry_ids' => $qualified->pluck('id')->all(),
            'automatically_skipped' => true,
        ])]);
    }

    /** Impide usar clasificaciones parciales de cualquiera de los horarios del circuito. */
    private function circuitCrossingsAreComplete(FiveQuillasPhase $phase): bool
    {
        if (data_get($phase->competition->settings, 'format') !== 'circuit_argentino') {
            return true;
        }

        return $phase->competition->phases()->where('is_enabled', true)
            ->where('phase_type', 'slot_elimination')->where('sort_order', '<', $phase->sort_order)
            ->get()->every(fn ($crossings): bool => $crossings->status === 'completed'
                && $this->slotEliminationHasEveryCrossing($crossings));
    }

    /** Recupera los ingresos históricos del horario Masters sin consultar el ranking actual. */
    public function loadRegisteredMasters(FiveQuillasPhase $phase): int
    {
        return DB::transaction(function () use ($phase): int {
            FiveQuillasCompetition::query()->whereKey($phase->competition_id)->lockForUpdate()->firstOrFail();
            $phase = FiveQuillasPhase::query()->whereKey($phase->id)->lockForUpdate()->firstOrFail();
            if ($phase->code !== 'master-final' || ! $phase->is_enabled
                || data_get($phase->competition->settings, 'format') !== 'circuit_argentino') {
                throw ValidationException::withMessages(['masters' => 'La carga corresponde a la fase Masters del Circuito Argentino.']);
            }
            if ($phase->seeding_method !== 'national_ranking') {
                throw ValidationException::withMessages(['masters' => 'Esta carga por ranking requiere que la fase tenga configurado Ranking nacional. Usá la preparación correspondiente al método elegido para esta fase.']);
            }
            if ($phase->matches()->whereIn('status', ['called', 'in_progress', 'completed'])->where('is_bye', false)->exists()) {
                throw ValidationException::withMessages(['masters' => 'No se pueden cargar ingresos después de comenzar Masters.']);
            }
            $slotIds = $phase->competition->tournament->slots
                ->filter(fn ($slot): bool => Str::contains(Str::lower(Str::ascii($slot->name)), 'master'))->pluck('id');
            $registrations = $phase->competition->tournament->registrations()->whereIn('status', ['aprobado', 'ausente'])
                ->whereIn('tournament_slot_id', $slotIds)->with('participants')->orderBy('id')->get();
            $masters = $registrations->flatMap(function ($registration) {
                return collect($registration->participantIds())->map(fn ($playerId) => (object) [
                    'player_id' => (int) $playerId,
                    'registration' => $registration,
                    'participant_id' => $registration->participants->firstWhere('player_id', $playerId)?->id,
                ]);
            })->unique('player_id')->values();
            if ($masters->count() !== 16) {
                throw ValidationException::withMessages(['masters' => 'El horario Masters de este torneo debe tener 16 jugadores con inscripción aprobada. No se utilizará el ranking actual para completar los faltantes.']);
            }
            if ($phase->competition->entries()->where('entry_phase_id', $phase->id)->where('status', '!=', 'withdrawn')
                ->whereNotIn('player_id', $masters->pluck('player_id'))->exists()) {
                throw ValidationException::withMessages(['masters' => 'La fase ya tiene ingresos directos distintos de los inscriptos en el horario Masters. Revisá la lista antes de reemplazarla.']);
            }
            $existing = $phase->competition->entries()->whereIn('player_id', $masters->pluck('player_id'))->get();
            $existingByPlayer = $existing->keyBy('player_id');
            $ranking = GeneralRanking::query()->whereIn('player_id', $masters->pluck('player_id'))->pluck('RG', 'player_id');
            $masters->each(function ($master) use ($existingByPlayer, $ranking): void {
                $master->ranking = $existingByPlayer->get($master->player_id)?->national_ranking_snapshot
                    ?: $ranking->get($master->player_id);
            });
            if ($masters->contains(fn ($master): bool => (int) $master->ranking < 1)) {
                throw ValidationException::withMessages(['masters' => 'Falta el ranking de uno o más inscriptos Masters. Completá su ranking antes de ubicarlos en la grilla.']);
            }
            $masters = $masters->sortBy(fn ($master): array => [
                (int) $master->ranking, $master->player_id,
            ])->values();
            $ids = $existing->pluck('id');
            $groupIds = FiveQuillasGroupEntry::query()->whereIn('entry_id', $ids)->pluck('group_id');
            $affectedMatches = FiveQuillasMatch::query()->where('phase_id', '!=', $phase->id)
                ->where(fn ($query) => $query->whereIn('player_one_entry_id', $ids)
                    ->orWhereIn('player_two_entry_id', $ids)->orWhereIn('winner_entry_id', $ids)
                    ->orWhereIn('group_id', $groupIds))->get();
            if ($affectedMatches->contains(fn ($match): bool => ! $match->is_bye
                && (in_array($match->status, ['called', 'in_progress', 'completed', 'suspended'], true)
                    || ! empty($match->set_scores)
                    || $match->player_one_actual_sets > 0 || $match->player_two_actual_sets > 0
                    || $match->player_one_points > 0 || $match->player_two_points > 0))) {
                throw ValidationException::withMessages(['masters' => 'No se pueden trasladar Masters: su zona o partido ya fue llamado o tiene resultados cargados.']);
            }
            // Las asignaciones preparatorias se pueden corregir; los resultados
            // disputados se protegen arriba y toda la operación es atómica.
            foreach ($affectedMatches as $match) {
                $updates = [];
                foreach (['player_one_entry_id', 'player_two_entry_id', 'winner_entry_id'] as $field) {
                    if ($ids->contains($match->$field)) {
                        $updates[$field] = null;
                    }
                }
                if ($updates !== []) {
                    $match->update(array_merge($updates, [
                        'winner_entry_id' => null, 'is_bye' => false, 'set_scores' => null,
                        'player_one_actual_sets' => 0, 'player_two_actual_sets' => 0,
                        'player_one_computed_sets' => 0, 'player_two_computed_sets' => 0,
                        'player_one_points' => 0, 'player_two_points' => 0,
                        'status' => $match->scheduled_at ? 'scheduled' : 'pending',
                    ]));
                }
            }
            FiveQuillasGroupEntry::query()->whereIn('entry_id', $ids)->delete();
            foreach ($masters as $index => $master) {
                $phase->competition->entries()->updateOrCreate(['player_id' => $master->player_id], [
                    'entry_phase_id' => $phase->id,
                    'national_ranking_snapshot' => (int) $master->ranking,
                    'tournament_registration_id' => $master->registration->id,
                    'registration_participant_id' => $master->participant_id,
                    'source_slot_id' => $master->registration->slot?->getKey(),
                    'seed' => $index + 1, 'status' => 'eligible',
                ]);
            }
            $phase->update(['settings' => array_merge($phase->settings ?? [], [
                'manual_direct_player_ids' => $masters->pluck('player_id')->values()->all(),
                'direct_entry_seed_count' => 16,
            ])]);
            $this->ensureBracketSkeleton($phase);

            return 16;
        });
    }

    /**
     * Determina la fase de ingreso por categoría y horario guardados en la inscripción.
     */
    private function entryPhaseForRegistration($phases, ?Player $player, ?string $slotName): ?FiveQuillasPhase
    {
        $categoryIds = $phases->flatMap(fn ($phase) => data_get($phase->settings, 'entry_category_ids', []))
            ->filter()->map(fn ($id): int => (int) $id)->unique();
        $categoryCodes = Category::query()->whereIn('id', $categoryIds)
            ->pluck('code', 'id')->map(fn ($code): string => Str::upper(trim((string) $code)));
        $phaseCodes = $phases->mapWithKeys(function ($phase) use ($categoryCodes): array {
            $codes = collect(data_get($phase->settings, 'entry_category_ids', []))
                ->map(fn ($id): ?string => $categoryCodes->get((int) $id))->filter()->unique()->values();

            return [(int) $phase->id => $codes];
        });

        $normalizedSlot = Str::lower(Str::ascii((string) $slotName));
        $specialCode = Str::contains($normalizedSlot, ['master'])
            ? 'M'
            : (Str::contains($normalizedSlot, 'nacional') ? 'N' : null);
        // En torneos históricos la categoría del Ranking General actual puede ser
        // distinta de la que tenía el jugador al inscribirse. El horario NACIONALES
        // o MASTER es la fuente persistente que define el ingreso directo; el ranking
        // se utiliza después únicamente para ordenar ese bloque.
        if ($specialCode) {
            $slotPhase = $phases->first(function ($phase) use ($phaseCodes, $specialCode): bool {
                if ($phase->phase_type !== 'bracket') {
                    return false;
                }
                if ($phaseCodes->get((int) $phase->id, collect())->contains($specialCode)) {
                    return true;
                }
                $label = Str::lower(Str::ascii($phase->code.' '.$phase->name));

                return $specialCode === 'M'
                    ? Str::contains($label, 'master')
                    : Str::contains($label, 'nacional');
            });
            if ($slotPhase) {
                return $slotPhase;
            }
        }

        return $phases->first(fn ($phase): bool => collect(data_get($phase->settings, 'entry_category_ids', []))
            ->map(fn ($id): int => (int) $id)->contains((int) $player?->category_id));
    }

    /**
     * Construye una fase de reclasificación previa a la llave principal.
     */
    private function createPlayIn(FiveQuillasPhase $phase, $source): int
    {
        $ordered = collect($source)->unique('id')->sortBy(fn ($entry): array => [
            $entry->national_ranking_snapshot ?: PHP_INT_MAX, (int) $entry->id,
        ])->values();
        $target = max(1, (int) data_get($phase->settings, 'qualifiers', 32));
        if ($ordered->count() > $target * 2) {
            throw ValidationException::withMessages(['phase' => 'La cantidad de clasificados requiere más de una ronda de emparejamientos.']);
        }
        $excess = max(0, $ordered->count() - $target);
        if ($excess === 0) {
            $phase->update(['status' => 'completed', 'settings' => array_merge($phase->settings ?? [], [
                'qualified_entry_ids' => $ordered->pluck('id')->all(),
            ])]);
            return 0;
        }
        $playInPlayers = $ordered->slice($ordered->count() - ($excess * 2))->values();
        for ($index = 0; $index < $excess; $index++) {
            $phase->matches()->create([
                'round_number' => 1, 'bracket_order' => $index + 1,
                'label' => 'Emparejamiento '.($index + 1),
                'player_one_entry_id' => $playInPlayers->get($index)?->id,
                'player_two_entry_id' => $playInPlayers->get($playInPlayers->count() - 1 - $index)?->id,
                'is_public' => (bool) $phase->is_public,
            ]);
        }
        $phase->update(['status' => 'ready', 'settings' => array_merge($phase->settings ?? [], [
            'qualified_entry_ids' => [],
            'play_in_bye_entry_ids' => $ordered->take($target - $excess)->pluck('id')->all(),
        ])]);
        return $excess;
    }

    /**
     * Ordena las entradas por el método configurado y aplica overrides persistidos.
     */
    private function seedBracketEntries(FiveQuillasPhase $phase, $source): array
    {
        $size = (int) data_get($phase->settings, 'bracket_size', 16);
        $source = collect($source)->unique('id')->values();
        $seeds = [];

        $configuredDirectCount = (int) data_get($phase->settings, 'direct_entry_seed_count', 0);
        $direct = $configuredDirectCount > 0
            ? $source->where('entry_phase_id', $phase->id)
                ->sortBy(fn ($entry): int => $entry->national_ranking_snapshot ?: PHP_INT_MAX)
                ->values()
            : collect();

        if ($direct->isNotEmpty()) {
            // Usa el mismo plan que se presenta en el modal. De este modo el
            // contador, las posiciones editadas y los partidos de la grilla nunca
            // vuelven a calcular grupos distintos.
            $sourceById = $source->keyBy('id');
            collect($this->bracketParticipantRows($phase))->each(function (array $row) use (&$seeds, $sourceById, $size): void {
                $seed = (int) $row['seed_position'];
                $entry = $sourceById->get((int) $row['entry_id']);
                if ($entry && $seed >= 1 && $seed <= $size) {
                    $seeds[$seed] = $entry;
                }
            });
        } else {
            if ($phase->seeding_method === 'number_draw') {
                if ($this->usesFinalWithPairings($phase)) {
                    $size = max($size, $source->count());
                }
                $missing = $source->filter(fn ($entry): bool => ! $entry->seed || $entry->seed > $size);
                if ($missing->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'draw_numbers' => 'Asigná un número de sorteo válido a cada clasificado antes de preparar la grilla.',
                    ]);
                }
                if ($source->pluck('seed')->duplicates()->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'draw_numbers' => 'Los números de sorteo no pueden repetirse.',
                    ]);
                }
                $source->each(fn ($entry) => $seeds[(int) $entry->seed] = $entry);
            } else {
                $ordered = match ($phase->seeding_method) {
                    'national_ranking' => $source->sortBy(fn ($entry): int => $entry->national_ranking_snapshot ?: PHP_INT_MAX)->values(),
                    'previous_results' => $this->orderByPreviousPhaseResult($phase, $source),
                    default => $source->values(),
                };
                $ordered->take($this->usesFinalWithPairings($phase) ? 64 : $size)->each(fn ($entry, $index) => $seeds[$index + 1] = $entry);
            }
        }

        foreach ($seeds as $seed => $entry) {
            $entry->update(['seed' => $seed, 'status' => 'assigned']);
        }
        return $seeds;
    }

    /**
     * Crea todas las rondas y conexiones de una llave de eliminación directa.
     */
    private function createEliminationBracket(FiveQuillasPhase $phase, array $seeds, bool $finalizeByes = true, int $projectedPairings = 0): int
    {
        $size = (int) data_get($phase->settings, 'bracket_size', 16);
        $rounds = (int) log($size, 2);
        // La cantidad configurada de clasificados determina exactamente cuántas
        // rondas se crean. Un cuadro de 64 que entrega 16 jugadores contiene dos
        // rondas: 32 partidos y luego 16 partidos.
        $qualifiers = (int) data_get($phase->settings, 'qualifiers', 0);
        $roundsForQualifiers = $qualifiers > 0 && $qualifiers < $size
            ? max(1, (int) ceil(log($size / $qualifiers, 2)))
            : $rounds;
        $roundsToCreate = $roundsForQualifiers;
        $created = [];
        for ($round = $roundsToCreate; $round >= 1; $round--) {
            $count = intdiv($size, 2 ** $round);
            for ($order = 1; $order <= $count; $order++) {
                $next = $created[$round + 1][(int) ceil($order / 2)] ?? null;
                $created[$round][$order] = $phase->matches()->create([
                    'round_number' => $round,
                    'bracket_order' => $order,
                    'label' => $this->eliminationRoundLabel($size, $round).' '.$order,
                    'next_match_id' => $next?->id,
                    'next_match_position' => $next ? ($order % 2 === 1 ? 1 : 2) : null,
                    'is_public' => (bool) $phase->is_public,
                ]);
            }
        }
        $pairs = collect(data_get($phase->settings, 'bracket_pairs', []))->values()->all();
        if (count($pairs) !== intdiv($size, 2)) {
            $pairs = $this->officialBracketPairs($size);
            $phase->update(['settings' => array_merge($phase->settings ?? [], ['bracket_pairs' => $pairs])]);
        }
        $pairingCount = max($projectedPairings, $this->usesFinalWithPairings($phase) && isset($seeds[33]) ? max(0, count($seeds) - $size) : 0);
        foreach ($pairs as $index => $pair) {
            $match = $created[1][$index + 1];
            $players = [];
            foreach ($pair as $side => $seed) {
                $entry = $seeds[$seed] ?? null;
                if ($pairingCount > 0 && $seed > $size - $pairingCount) {
                    $opponent = $seeds[2 * $size + 1 - $seed] ?? null;
                    $phase->matches()->create([
                        'round_number' => 0, 'bracket_order' => $seed,
                        'label' => 'Posición '.$seed,
                        'player_one_entry_id' => $entry?->id, 'player_two_entry_id' => $opponent?->id,
                        'next_match_id' => $match->id, 'next_match_position' => $side + 1,
                        'is_public' => (bool) $phase->is_public,
                    ]);
                    $entry = null;
                }
                $players[$side === 0 ? 'player_one_entry_id' : 'player_two_entry_id'] = $entry?->id;
            }
            $match->update($players);
            if ($finalizeByes && ($pairingCount === 0 || max($pair) <= $size - $pairingCount)) {
                $this->resolveBye($match->fresh());
            }
        }
        $assignedSlots = $phase->matches()->where('round_number', 1)
            ->get(['player_one_entry_id', 'player_two_entry_id'])
            ->flatMap(fn ($match): array => [$match->player_one_entry_id, $match->player_two_entry_id])
            ->filter()->unique()->count();
        $expectedAssignments = count(array_filter(array_keys($seeds), fn ($seed): bool => $seed >= 1 && $seed <= $size - $pairingCount));
        if ($assignedSlots !== $expectedAssignments) {
            throw ValidationException::withMessages([
                'phase' => "La grilla esperaba {$expectedAssignments} clasificados y pudo ubicar {$assignedSlots}. Revisá la configuración del cuadro.",
            ]);
        }
        if ($finalizeByes) {
            $this->resolveReadyByes($phase->matches()->pluck('id'));
        }
        return $phase->matches()->count();
    }

    /**
     * Completa una llave ya creada a medida que llegan clasificados de fases simultáneas.
     */
    private function syncProgressiveBracket(FiveQuillasPhase $phase, array $seeds, bool $finalizeByes): int
    {
        $pairs = collect(data_get($phase->settings, 'bracket_pairs', []))->values();
        $firstRound = $phase->matches()->where('round_number', 1)->orderBy('bracket_order')->get()->values();
        foreach ($pairs as $index => $pair) {
            $match = $firstRound->get($index);
            if (! $match || in_array($match->status, ['called', 'in_progress', 'completed'], true)) {
                continue;
            }
            if ($phase->matches()->where('round_number', 0)->where('next_match_id', $match->id)->exists()) {
                continue;
            }
            $match->update([
                'player_one_entry_id' => ($seeds[$pair[0]] ?? null)?->id,
                'player_two_entry_id' => ($seeds[$pair[1]] ?? null)?->id,
                'is_bye' => false,
                'status' => $match->status,
            ]);
        }
        if ($finalizeByes) {
            $waiting = $phase->matches()->where('round_number', 0)->pluck('next_match_id');
            $firstRound->whereNotIn('id', $waiting)->each(fn ($match) => $this->resolveBye($match->fresh()));
            $this->resolveReadyByes($phase->matches()->pluck('id'));
        }

        return $phase->matches()->count();
    }

    /**
     * Obtiene las entradas clasificadas de una fase de eliminación.
     */
    private function qualifiedEntriesFromPhase(FiveQuillasPhase $phase)
    {
        if (data_get($phase->competition->settings, 'format') === 'circuit_argentino'
            && $phase->phase_type !== 'zones'
            && ($phase->status !== 'completed' || $phase->matches()->where('status', '!=', 'completed')->exists()
                || ! $this->circuitCrossingsAreComplete($phase)
                || ($phase->phase_type === 'slot_elimination' && ! $this->slotEliminationHasEveryCrossing($phase)))) {
            return collect();
        }
        if ($phase->phase_type === 'zones') {
            return $this->qualifiedZoneRows($phase)
                ->sort(function ($left, $right): int {
                    foreach ([
                        [(int) $left->final_place, (int) $right->final_place, 'asc'],
                        [(int) $left->sets_difference, (int) $right->sets_difference, 'desc'],
                        [(float) $left->points_average, (float) $right->points_average, 'desc'],
                        [(int) $left->points_for, (int) $right->points_for, 'desc'],
                    ] as [$a, $b, $direction]) {
                        if ($a !== $b) { return $direction === 'asc' ? $a <=> $b : $b <=> $a; }
                    }
                    return (int) $left->entry_id <=> (int) $right->entry_id;
                })->pluck('entry')->unique('id')->values();
        }
        $stored = collect(data_get($phase->settings, 'qualified_entry_ids', []));
        $byes = collect(data_get($phase->settings, 'play_in_bye_entry_ids', []));
        // Los cruces por horario son independientes y todos sus ganadores pasan a
        // la fase siguiente. No se puede tomar solamente la ronda numéricamente
        // mayor, porque los cruces pueden cargarse y finalizarse por tandas.
        $winnerQuery = $phase->matches()->where('status', 'completed')->whereNotNull('winner_entry_id');
        if ($phase->phase_type !== 'slot_elimination') {
            $lastRound = (int) $phase->matches()->max('round_number');
            $winnerQuery->where('round_number', $lastRound);
        }
        $winners = $winnerQuery->pluck('winner_entry_id')->filter();
        return $phase->competition->entries()->whereIn('id', $stored->merge($byes)->merge($winners)->unique())->get();
    }

    /**
     * Calcula clasificados de zonas con sus métricas y desempates.
     */
    private function qualifiedZoneRows(FiveQuillasPhase $phase)
    {
        return $phase->groups()->with('groupEntries.entry')->get()->flatMap(function ($group) {
            $rows = $group->groupEntries->filter(fn ($row): bool => (bool) $row->entry);
            $qualified = $rows->whereIn('final_place', [1, 2]);
            if ($qualified->count() === 2) {
                return $qualified;
            }

            // Recuperación para zonas antiguas que quedaron marcadas como finalizadas
            // sin haber persistido final_place. Se reconstruye la clasificación con
            // los mismos criterios deportivos mostrados en la tabla de la zona.
            $ordered = $rows->sort(function ($left, $right): int {
                foreach ([
                    [(int) $left->match_wins, (int) $right->match_wins],
                    [(int) $left->sets_difference, (int) $right->sets_difference],
                    [(float) $left->points_average, (float) $right->points_average],
                    [(int) $left->points_for, (int) $right->points_for],
                ] as [$a, $b]) {
                    if ($a !== $b) { return $b <=> $a; }
                }
                return (int) $left->position <=> (int) $right->position;
            })->values();
            $ordered->each(function ($row, int $index): void {
                if (! $row->final_place) { $row->update(['final_place' => $index + 1]); }
            });

            return $ordered->take(2);
        })->filter(fn ($row): bool => (bool) $row->entry)->values();
    }

    /**
     * Valida los sets, calcula ganador y estadísticas, y propaga el resultado.
     */
    public function recordMatchResult(FiveQuillasMatch $match, array $scores, ?string $expectedRevision = null): FiveQuillasMatch
    {
        return DB::transaction(function () use ($match, $scores, $expectedRevision): FiveQuillasMatch {
            $match = $this->lockMatchForEdit($match, $expectedRevision);
            $match->loadMissing(['phase', 'group']);
            if (! $match->player_one_entry_id || ! $match->player_two_entry_id) {
                throw ValidationException::withMessages(['scores' => 'El partido todavía no tiene los dos jugadores definidos.']);
            }
            if ($match->is_bye) {
                throw ValidationException::withMessages(['scores' => 'Un pase libre no requiere carga de resultado.']);
            }

            $bestOf = (int) $match->phase->sets_to_play;
            $winsNeeded = intdiv($bestOf, 2) + 1;
            $pointsPerSet = (int) $match->phase->points_per_set;
            if ($scores === [] || count($scores) > $bestOf) {
                throw ValidationException::withMessages([
                    'scores' => "Cargá entre 1 y {$bestOf} sets disputados.",
                ]);
            }
            $normalizedScores = collect($scores)->map(function (array $set, int $index) use ($pointsPerSet): array {
                $one = (int) ($set['player_one_points'] ?? 0);
                $two = (int) ($set['player_two_points'] ?? 0);
                if ($one < 0 || $two < 0 || max($one, $two) !== $pointsPerSet) {
                    throw ValidationException::withMessages([
                        'scores' => 'El ganador del set '.($index + 1)." debe alcanzar exactamente {$pointsPerSet} puntos.",
                    ]);
                }
                if ($one === $two) {
                    throw ValidationException::withMessages(['scores' => 'El set '.($index + 1).' no puede terminar empatado.']);
                }
                return ['player_one_points' => $one, 'player_two_points' => $two];
            })->values();

            $oneWins = $normalizedScores->filter(fn (array $set): bool => $set['player_one_points'] > $set['player_two_points'])->count();
            $twoWins = $normalizedScores->count() - $oneWins;
            $runningOneWins = 0;
            $runningTwoWins = 0;
            foreach ($normalizedScores as $index => $set) {
                if ($runningOneWins >= $winsNeeded || $runningTwoWins >= $winsNeeded) {
                    throw ValidationException::withMessages([
                        'scores' => 'El set '.($index + 1).' no corresponde porque el partido ya tenía un ganador.',
                    ]);
                }
                $set['player_one_points'] > $set['player_two_points'] ? $runningOneWins++ : $runningTwoWins++;
            }

            $isCompleted = max($oneWins, $twoWins) >= $winsNeeded;
            $winnerIsOne = $isCompleted && $oneWins > $twoWins;
            $loserActualSets = min($oneWins, $twoWins);
            $winnerComputedSets = $isCompleted ? $bestOf - $loserActualSets : 0;
            $oneComputed = $isCompleted ? ($winnerIsOne ? $winnerComputedSets : $loserActualSets) : $oneWins;
            $twoComputed = $isCompleted ? ($winnerIsOne ? $loserActualSets : $winnerComputedSets) : $twoWins;
            $onePoints = $normalizedScores->sum('player_one_points');
            $twoPoints = $normalizedScores->sum('player_two_points');
            $winnerId = $isCompleted
                ? ($winnerIsOne ? $match->player_one_entry_id : $match->player_two_entry_id)
                : null;
            $loserId = $isCompleted
                ? ($winnerIsOne ? $match->player_two_entry_id : $match->player_one_entry_id)
                : null;

            $wasCompleted = $match->status === 'completed';
            $previousWinnerId = $match->winner_entry_id;
            if ($match->status === 'completed' && $previousWinnerId && (int) $previousWinnerId !== (int) $winnerId) {
                $dependentMatchIds = collect([$match->next_match_id, $match->loser_next_match_id])->filter()->unique();
                $hasCompletedDependentMatch = FiveQuillasMatch::query()
                    ->whereIn('id', $dependentMatchIds)
                    ->whereIn('status', ['called', 'in_progress', 'completed', 'suspended'])
                    ->where('is_bye', false)
                    ->exists();

                if ($hasCompletedDependentMatch) {
                    throw ValidationException::withMessages([
                        'scores' => 'No se puede cambiar el ganador porque un partido posterior ya fue llamado o iniciado. Revisá primero ese partido.',
                    ]);
                }

                foreach ($dependentMatchIds as $dependentId) {
                    $this->resetAutomaticByeChain((int) $dependentId);
                }
                $previousLoserId = $this->loserEntryId($match);
                $this->removeAdvancedEntry($match->next_match_id, $match->next_match_position, (int) $previousWinnerId);
                $this->removeAdvancedEntry($match->loser_next_match_id, $match->loser_next_match_position, $previousLoserId);
            }

            $match->update([
                'set_scores' => $this->scoresWithCrossingMetadata($match, [
                    'bye' => false,
                    'sets' => $normalizedScores->all(),
                ]),
                'player_one_actual_sets' => $oneWins,
                'player_two_actual_sets' => $twoWins,
                'player_one_computed_sets' => $oneComputed,
                'player_two_computed_sets' => $twoComputed,
                'player_one_points' => $onePoints,
                'player_two_points' => $twoPoints,
                'winner_entry_id' => $winnerId,
                'status' => $isCompleted ? 'completed' : 'in_progress',
            ]);

            if ($isCompleted) {
                $this->advanceEntry($match->next_match_id, $match->next_match_position, $winnerId);
                $this->advanceEntry($match->loser_next_match_id, $match->loser_next_match_position, $loserId);
                $this->resolveReadyByes(collect([$match->next_match_id, $match->loser_next_match_id])->filter()->unique());
            }
            if ($match->group_id) {
                $match->group()->update(['status' => 'in_progress']);
                if ($wasCompleted && ! $isCompleted) {
                    $match->group->groupEntries()->update(['final_place' => null]);
                    $match->group->groupEntries()->with('entry')->get()
                        ->each(fn ($row) => $row->entry?->update(['status' => 'assigned']));
                }
                $this->recalculateGroupStatistics($match->group_id);
            }
            if (! $isCompleted || $match->phase->status !== 'completed') {
                $match->phase()->update(['status' => 'in_progress']);
                $match->phase->competition()->update(['status' => 'in_progress']);
            }
            if ($isCompleted) {
                $this->completePhaseWhenReady($match->phase_id);
            }

            return $match->fresh();
        });
    }

    /** Resuelve una incomparecencia manteniendo al ausente como participante real. */
    public function resolveAbsentMatch(FiveQuillasMatch $match): bool
    {
        return DB::transaction(function () use ($match): bool {
            $match = FiveQuillasMatch::query()->whereKey($match->id)->lockForUpdate()->firstOrFail();
            if (! in_array($match->status, ['pending', 'scheduled'], true)
                || ! $match->player_one_entry_id || ! $match->player_two_entry_id) {
                return false;
            }
            $match->load(['playerOne.registration', 'playerTwo.registration', 'phase.competition']);
            $previous = $this->previousPhase($match->phase);
            if (($previous && $previous->status !== 'completed') || ! $this->circuitCrossingsAreComplete($match->phase)) {
                return false;
            }
            $oneAbsent = $match->playerOne->registration?->status === 'ausente';
            $twoAbsent = $match->playerTwo->registration?->status === 'ausente';
            if ($oneAbsent === $twoAbsent) {
                return false;
            }
            $absent = $oneAbsent ? $match->playerOne : $match->playerTwo;
            $winner = $oneAbsent ? $match->playerTwo : $match->playerOne;
            $updated = $this->declareMatchWinner($match, (int) $winner->id);
            $updated->update(['set_scores' => array_merge($updated->set_scores ?? [], ['absence_entry_id' => $absent->id])]);
            $competition = $match->phase->competition->fresh(['tournament.type', 'phases.matches', 'phases.groups.groupEntries', 'entries']);
            $scoring = app(TournamentScoringService::class);
            $rule = $this->ruleForEntryPlacement($scoring->getRules($competition->tournament), $competition, $absent);
            if (! $rule) {
                throw ValidationException::withMessages(['absence' => 'Falta la regla de puntuación de la instancia para calcular la penalización por ausencia.']);
            }
            if (! empty($rule['tournament_instance_id'])) {
                $scoring->assignByTournamentInstance($absent->registration, (int) $rule['tournament_instance_id']);
            } else {
                $scoring->assignByCode($absent->registration, (string) $rule['code']);
            }

            return true;
        });
    }

    /**
     * Proclama un ganador y genera los sets computados completos definidos para la fase.
     */
    public function declareMatchWinner(FiveQuillasMatch $match, int $winnerEntryId, ?string $expectedRevision = null): FiveQuillasMatch
    {
        return DB::transaction(function () use ($match, $winnerEntryId, $expectedRevision): FiveQuillasMatch {
            $match = $this->lockMatchForEdit($match, $expectedRevision);
            $match->loadMissing(['phase.competition', 'group']);
            $players = collect([$match->player_one_entry_id, $match->player_two_entry_id])->filter()->map(fn ($id): int => (int) $id);
            if ($match->is_bye || $players->count() !== 2 || ! $players->contains($winnerEntryId)) {
                throw ValidationException::withMessages(['winner' => 'Seleccioná uno de los dos jugadores de la partida.']);
            }
            $previousWinnerId = (int) ($match->winner_entry_id ?? 0);
            if ($previousWinnerId && $previousWinnerId !== $winnerEntryId) {
                $dependentIds = collect([$match->next_match_id, $match->loser_next_match_id])->filter()->unique();
                if (FiveQuillasMatch::query()->whereIn('id', $dependentIds)->whereIn('status', ['called', 'in_progress', 'completed', 'suspended'])->where('is_bye', false)->exists()) {
                    throw ValidationException::withMessages(['winner' => 'Revisá primero el partido posterior que ya fue llamado o iniciado.']);
                }
                foreach ($dependentIds as $dependentId) { $this->resetAutomaticByeChain((int) $dependentId); }
                $this->removeAdvancedEntry($match->next_match_id, $match->next_match_position, $previousWinnerId);
                $this->removeAdvancedEntry($match->loser_next_match_id, $match->loser_next_match_position, $this->loserEntryId($match));
            }
            $loserId = $players->first(fn (int $id): bool => $id !== $winnerEntryId);
            $bestOf = max(1, (int) $match->phase->sets_to_play);
            $winnerIsOne = (int) $match->player_one_entry_id === $winnerEntryId;
            $match->update([
                'set_scores' => $this->scoresWithCrossingMetadata($match, [
                    'manual_winner' => true,
                    'sets' => [],
                    'computed_sets' => $bestOf,
                ]),
                'player_one_actual_sets' => $winnerIsOne ? $bestOf : 0,
                'player_two_actual_sets' => $winnerIsOne ? 0 : $bestOf,
                'player_one_computed_sets' => $winnerIsOne ? $bestOf : 0,
                'player_two_computed_sets' => $winnerIsOne ? 0 : $bestOf,
                'player_one_points' => 0, 'player_two_points' => 0,
                'winner_entry_id' => $winnerEntryId, 'status' => 'completed',
            ]);
            $this->advanceEntry($match->next_match_id, $match->next_match_position, $winnerEntryId);
            $this->advanceEntry($match->loser_next_match_id, $match->loser_next_match_position, $loserId);
            $this->resolveReadyByes(collect([$match->next_match_id, $match->loser_next_match_id])->filter()->unique());
            if ($match->group_id) {
                $match->group()->update(['status' => 'in_progress']);
                $this->recalculateGroupStatistics($match->group_id);
            }
            $match->phase()->update(['status' => 'in_progress']);
            $match->phase->competition()->update(['status' => 'in_progress']);
            $this->completePhaseWhenReady($match->phase_id);
            return $match->fresh();
        });
    }

    /**
     * Corrige participantes de un partido no iniciado y revierte propagaciones dependientes.
     */
    public function correctMatchParticipants(FiveQuillasMatch $match, ?int $playerOneId, ?int $playerTwoId, ?string $expectedRevision = null): FiveQuillasMatch
    {
        return DB::transaction(function () use ($match, $playerOneId, $playerTwoId, $expectedRevision): FiveQuillasMatch {
            $match = $this->lockMatchForEdit($match, $expectedRevision);
            $match->loadMissing('phase.competition');
            if ((int) $match->round_number !== 1) {
                throw ValidationException::withMessages([
                    'match' => 'Las rondas posteriores se completan exclusivamente con los ganadores de la ronda anterior.',
                ]);
            }
            if (! in_array($match->status, ['pending', 'scheduled'], true)
                && ! ($match->status === 'completed' && $match->is_bye)) {
                throw ValidationException::withMessages(['match' => 'Solo se pueden corregir partidos que todavía no comenzaron.']);
            }
            if ($playerOneId && $playerTwoId && $playerOneId === $playerTwoId) {
                throw ValidationException::withMessages(['match' => 'Un jugador no puede ocupar las dos posiciones del partido.']);
            }
            $allowed = collect($this->bracketParticipantRows($match->phase))->pluck('entry_id')->map(fn ($id): int => (int) $id);
            foreach (collect([$playerOneId, $playerTwoId])->filter() as $entryId) {
                if (! $allowed->contains((int) $entryId)) {
                    throw ValidationException::withMessages(['match' => 'El jugador seleccionado no pertenece a esta fase.']);
                }
            }

            // Una corrección de la primera ronda invalida cualquier pase automático
            // que haya producido. Primero se desarma esa cadena y después se cambia
            // el cruce, para que el jugador anterior desaparezca de la ronda 2.
            $dependentIds = collect([$match->next_match_id, $match->loser_next_match_id])->filter()->unique();
            $playedDependent = FiveQuillasMatch::query()->whereIn('id', $dependentIds)
                ->where('status', 'completed')->where('is_bye', false)->exists();
            if ($playedDependent) {
                throw ValidationException::withMessages([
                    'match' => 'Primero reiniciá el partido posterior que ya fue disputado.',
                ]);
            }
            foreach ($dependentIds as $dependentId) {
                $this->resetAutomaticByeChain((int) $dependentId);
            }
            $previousWinnerId = (int) ($match->winner_entry_id ?? 0);
            $previousLoserId = $this->loserEntryId($match);
            $this->removeAdvancedEntry($match->next_match_id, $match->next_match_position, $previousWinnerId);
            $this->removeAdvancedEntry($match->loser_next_match_id, $match->loser_next_match_position, $previousLoserId);

            // Si el jugador estaba en otro cruce editable de la misma ronda, se lo
            // retira allí para que nunca aparezca duplicado en la grilla.
            foreach (collect([$playerOneId, $playerTwoId])->filter()->unique() as $entryId) {
                $match->phase->matches()->where('round_number', $match->round_number)
                    ->where('id', '!=', $match->id)
                    ->where(function ($query): void {
                        $query->whereIn('status', ['pending', 'scheduled'])
                            ->orWhere(function ($bye): void {
                                $bye->where('status', 'completed')->where('is_bye', true);
                            });
                    })
                    ->where(function ($query) use ($entryId): void {
                        $query->where('player_one_entry_id', $entryId)->orWhere('player_two_entry_id', $entryId);
                    })->get()->each(function ($other) use ($entryId): void {
                        if ($other->status === 'completed' && $other->is_bye) {
                            collect([$other->next_match_id, $other->loser_next_match_id])->filter()->unique()
                                ->each(fn ($dependentId) => $this->resetAutomaticByeChain((int) $dependentId));
                            $this->removeAdvancedEntry($other->next_match_id, $other->next_match_position, (int) $other->winner_entry_id);
                        }
                        $attributes = [];
                        if ((int) $other->player_one_entry_id === (int) $entryId) { $attributes['player_one_entry_id'] = null; }
                        if ((int) $other->player_two_entry_id === (int) $entryId) { $attributes['player_two_entry_id'] = null; }
                        $other->update($attributes + ['is_bye' => false, 'winner_entry_id' => null, 'status' => 'pending']);
                    });
            }

            $match->update([
                'player_one_entry_id' => $playerOneId,
                'player_two_entry_id' => $playerTwoId,
                'winner_entry_id' => null,
                'set_scores' => null,
                'player_one_actual_sets' => 0,
                'player_two_actual_sets' => 0,
                'player_one_computed_sets' => 0,
                'player_two_computed_sets' => 0,
                'player_one_points' => 0,
                'player_two_points' => 0,
                'is_bye' => false,
                'status' => 'pending',
            ]);

            // La corrección puede dejar un único jugador en este cruce o en
            // otro de la primera ronda. Esos pases deben resolverse de nuevo
            // y propagarse por todas las rondas posteriores de la fase.
            $match->phase->matches()->where('round_number', 1)->get()
                ->each(fn ($firstRoundMatch) => $this->resolveBye($firstRoundMatch->fresh()));
            $this->resolveReadyByes($match->phase->matches()->pluck('id'));
            $this->completePhaseWhenReady($match->phase_id);

            return $match->fresh();
        });
    }

    /**
     * Devuelve la etiqueta de la última instancia alcanzada por una entrada.
     */
    public function finalInstanceForEntry(FiveQuillasCompetition $competition, FiveQuillasEntry $entry): string
    {
        $tournament = $competition->tournament;
        if ($tournament) {
            $rule = $this->ruleForEntryPlacement(app(TournamentScoringService::class)->getRules($tournament), $competition, $entry);
            if (filled($rule['description'] ?? null)) {
                return (string) $rule['description'];
            }
        }

        return $this->competitionStageForEntry($competition, $entry);
    }

    /**
     * Resuelve la etapa deportiva que corresponde a una entrada de competencia.
     */
    private function competitionStageForEntry(FiveQuillasCompetition $competition, FiveQuillasEntry $entry): string
    {
        if ($competition->status === 'completed' && in_array((int) $entry->final_position, [1, 2], true)) {
            return (int) $entry->final_position === 1 ? 'Campeón' : 'Subcampeón';
        }

        $lastMatch = $competition->phases->where('phase_type', '!=', 'zones')->flatMap->matches
            ->filter(fn ($match): bool => in_array((int) $entry->id, [
                (int) $match->player_one_entry_id, (int) $match->player_two_entry_id,
            ], true))
            ->sortByDesc(fn ($match): string => sprintf('%05d-%05d', $match->phase?->sort_order ?? 0, $match->round_number))
            ->first();

        if ($lastMatch) {
            if ($lastMatch->phase?->phase_type === 'slot_elimination') {
                $zoneRow = $competition->phases->where('phase_type', 'zones')->flatMap->groups->flatMap->groupEntries
                    ->firstWhere('entry_id', $entry->id);
                if ($zoneRow) {
                    return 'Zonas · '.$zoneRow->final_place.'.º puesto';
                }
            }
            $phaseName = Str::lower(($lastMatch->phase?->code ?? '').' '.($lastMatch->phase?->name ?? ''));
            if (Str::contains($phaseName, ['nacional', 'national'])) {
                return 'F'.(int) $lastMatch->round_number.' NAC';
            }

            return preg_replace('/\s+\d+$/', '', (string) $lastMatch->label)
                ?: ($lastMatch->phase?->name ?? 'Eliminación');
        }

        $zoneRow = $competition->phases->where('phase_type', 'zones')->flatMap->groups->flatMap->groupEntries
            ->firstWhere('entry_id', $entry->id);

        return $zoneRow ? 'Zonas · '.$zoneRow->final_place.'.º puesto' : 'Sin instancia';
    }

    /**
     * Retira clasificados de estructuras posteriores que todavía no tienen actividad.
     */
    private function invalidateFollowingUnplayedPhases(FiveQuillasPhase $phase): void
    {
        $following = $phase->competition->phases()->where('sort_order', '>', $phase->sort_order)->with('matches')->get();
        if ($following->flatMap->matches->contains(fn ($match): bool => ! $match->is_bye
            && (in_array($match->status, ['called', 'in_progress', 'completed', 'suspended'], true) || ! empty($match->set_scores)))) {
            throw ValidationException::withMessages(['match' => 'Primero tenés que reiniciar los partidos de la fase siguiente que ya fueron llamados o disputados.']);
        }
        foreach ($following as $next) {
            $directIds = $next->competition->entries()->where('entry_phase_id', $next->id)->pluck('id');
            foreach ($next->matches as $match) {
                $match->update([
                    'player_one_entry_id' => (int) $match->round_number === 1 && $directIds->contains($match->player_one_entry_id) ? $match->player_one_entry_id : null,
                    'player_two_entry_id' => (int) $match->round_number === 1 && $directIds->contains($match->player_two_entry_id) ? $match->player_two_entry_id : null,
                    'winner_entry_id' => null, 'is_bye' => false, 'set_scores' => null,
                    'player_one_actual_sets' => 0, 'player_two_actual_sets' => 0,
                    'player_one_computed_sets' => 0, 'player_two_computed_sets' => 0,
                    'player_one_points' => 0, 'player_two_points' => 0, 'table_number' => null,
                    'status' => $match->scheduled_at ? 'scheduled' : 'pending',
                ]);
            }
            $settings = $next->settings ?? [];
            unset($settings['qualified_entry_ids'], $settings['play_in_bye_entry_ids']);
            $next->update(['status' => $next->matches->isEmpty() ? 'pending' : 'ready', 'settings' => $settings]);
        }
    }

    /** Elimina el resultado y reabre la fase sin afectar partidas posteriores disputadas. */
    public function resetMatchResult(FiveQuillasMatch $match, ?string $expectedRevision = null): FiveQuillasMatch
    {
        return DB::transaction(function () use ($match, $expectedRevision): FiveQuillasMatch {
            $match = $this->lockMatchForEdit($match, $expectedRevision);
            $match->loadMissing(['phase.competition', 'group.groupEntries.entry']);
            CompetitionMatchOperations::assertResettable($match->status, (bool) $match->is_bye);

            $dependentIds = collect([$match->next_match_id, $match->loser_next_match_id])->filter()->unique();
            $completedDependent = FiveQuillasMatch::query()
                ->whereIn('id', $dependentIds)
                ->whereIn('status', ['called', 'in_progress', 'completed', 'suspended'])
                ->where('is_bye', false)
                ->exists();
            CompetitionMatchOperations::assertDependentsUnplayed($completedDependent);

            foreach ($dependentIds as $dependentId) {
                $this->resetAutomaticByeChain((int) $dependentId);
            }

            if ($match->phase->status === 'completed') {
                $this->invalidateFollowingUnplayedPhases($match->phase);
            }

            $winnerId = (int) $match->winner_entry_id;
            $loserId = $this->loserEntryId($match);
            $this->removeAdvancedEntry($match->next_match_id, $match->next_match_position, $winnerId);
            $this->removeAdvancedEntry($match->loser_next_match_id, $match->loser_next_match_position, $loserId);

            $match->update([
                'set_scores' => $this->scoresWithCrossingMetadata($match, []),
                'player_one_actual_sets' => 0,
                'player_two_actual_sets' => 0,
                'player_one_computed_sets' => 0,
                'player_two_computed_sets' => 0,
                'player_one_points' => 0,
                'player_two_points' => 0,
                'winner_entry_id' => null,
                'table_number' => null,
                'is_bye' => false,
                'status' => 'pending',
            ]);

            $match->phase()->update(['status' => 'in_progress']);
            $match->phase->competition()->update(['status' => 'in_progress']);
            $match->phase->competition->entries()->update(['final_position' => null]);
            if ($match->group_id) {
                $match->group()->update(['status' => 'confirmed']);
                $match->group->groupEntries()->update(['final_place' => null]);
                $match->group->groupEntries->each(fn ($row) => $row->entry?->update(['status' => 'assigned']));
                $this->recalculateGroupStatistics($match->group_id);
            }

            return $match->fresh();
        });
    }

    /**
     * Completa una fase sólo cuando todos sus horarios y partidos requeridos están resueltos.
     */
    private function completePhaseWhenReady(int $phaseId): void
    {
        $phase = FiveQuillasPhase::query()->with('competition.tournament.type')->findOrFail($phaseId);
        if ($phase->phase_type === 'zones' && ! $this->zonesHaveEveryScheduledPlayer($phase)) {
            $phase->update(['status' => 'in_progress']);
            $phase->competition()->update(['status' => 'in_progress']);
            return;
        }
        if ($phase->phase_type === 'slot_elimination') {
            if (! $this->slotEliminationHasEveryCrossing($phase)) {
                $phase->update(['status' => 'in_progress']);
                $phase->competition()->update(['status' => 'in_progress']);
                return;
            }
        }
        if ($phase->phase_type === 'zones'
            || ($phase->matches()->exists() && $phase->matches()->where('status', '!=', 'completed')->doesntExist())) {
            $updates = ['status' => 'completed'];
            if ($phase->phase_type === 'slot_elimination') {
                $winnerIds = $phase->matches()->whereNotNull('winner_entry_id')
                    ->pluck('winner_entry_id')->map(fn ($id): int => (int) $id)->unique()->values();
                $limit = (int) data_get($phase->settings, 'qualifiers', 0);
                if ($limit > 0) {
                    $winnerIds = $winnerIds->take($limit);
                }
                $updates['settings'] = array_merge($phase->settings ?? [], [
                    'qualified_entry_ids' => $winnerIds->all(),
                ]);
            }
            $phase->update($updates);
            $nextId = (int) data_get($phase->settings, 'next_phase_id', 0);
            $next = $nextId > 0
                ? $phase->competition->phases()->where('is_enabled', true)->find($nextId)
                : null;
            $next ??= $phase->competition->phases()->where('is_enabled', true)
                ->where('sort_order', '>', $phase->sort_order)->orderBy('sort_order')->first();
            if (! $next) {
                $phase->competition->update(['status' => 'completed']);
                // Incluye también eliminados de fases anteriores si sus puestos
                // se borraron al corregir resultados o reconstruir la grilla.
                $this->recalculateFinalStandings($phase->competition->fresh());
            } else {
                $this->assignPhaseEliminationPoints($phase);
            }
        } elseif ($phase->matches()->where('status', 'completed')->exists()) {
            $phase->update(['status' => 'in_progress']);
            $phase->competition()->update(['status' => 'in_progress']);
            if ($this->usesFinalWithPairings($phase)) {
                $this->assignFinalPoints($phase);
            }
        }
    }

    /**
     * Reabre fases marcadas completas si aún faltan horarios o cruces simultáneos.
     */
    public function reopenIncompleteConcurrentPhases(FiveQuillasCompetition $competition): void
    {
        $competition->phases()->where('phase_type', 'zones')
            ->where('is_enabled', true)->get()
            ->each(function (FiveQuillasPhase $phase) use ($competition): void {
                $phase->groups()->where('status', '!=', 'completed')->whereHas('matches')
                    ->whereDoesntHave('matches', fn ($query) => $query->where('status', '!=', 'completed'))
                    ->pluck('id')->each(fn ($id) => $this->recalculateGroupStatistics((int) $id));
                if ($this->zonesHaveEveryScheduledPlayer($phase)) {
                    if ($phase->status !== 'completed') {
                        $this->completePhaseWhenReady($phase->id);
                    }
                    return;
                }

                if ($phase->status !== 'completed') {
                    return;
                }
                $phase->update(['status' => 'in_progress']);
                if ($competition->status === 'completed') {
                    $competition->update(['status' => 'in_progress']);
                }
            });

        $competition->phases()->where('phase_type', 'slot_elimination')
            ->where('is_enabled', true)->get()
            ->each(function (FiveQuillasPhase $phase) use ($competition): void {
                if ($this->slotEliminationHasEveryCrossing($phase)) {
                    if ($phase->status !== 'completed') {
                        $this->completePhaseWhenReady($phase->id);
                    }

                    return;
                }

                if ($phase->status === 'completed') {
                    $phase->update(['status' => 'in_progress']);
                    if ($competition->status === 'completed') {
                        $competition->update(['status' => 'in_progress']);
                    }
                }
            });
    }

    /**
     * Obtiene las entradas aprobadas que todavía no tienen asignación en la competencia.
     */
    public function unassignedCompetitionEntries(FiveQuillasCompetition $competition)
    {
        $competition->loadMissing(['entries.registration', 'phases.groups.groupEntries', 'phases.matches']);
        $zonePhases = $competition->phases->where('phase_type', 'zones');
        $zoneIds = $zonePhases->pluck('id');
        $zoneEntries = $zonePhases->flatMap->groups->flatMap->groupEntries->pluck('entry_id');
        $matchEntries = $competition->phases->flatMap->matches->flatMap(fn ($match): array => [
            $match->player_one_entry_id, $match->player_two_entry_id,
        ])->filter();

        return $competition->entries->where('status', '!=', 'withdrawn')->reject(function ($entry) use ($zoneIds, $zoneEntries, $matchEntries): bool {
            if ($zoneIds->contains($entry->entry_phase_id)) {
                return $entry->registration?->status === 'ausente' || $zoneEntries->contains($entry->id);
            }

            return $matchEntries->contains($entry->id);
        });
    }

    /**
     * Comprueba que todos los participantes esperados estén asignados a zonas.
     */
    private function zonesHaveEveryScheduledPlayer(FiveQuillasPhase $phase): bool
    {
        $expectedEntryIds = $phase->competition->entries()
            ->where('entry_phase_id', $phase->id)
            ->whereNotNull('source_slot_id')
            ->where('status', '!=', 'withdrawn')
            ->where(fn ($query) => $query->whereDoesntHave('registration')
                ->orWhereHas('registration', fn ($registration) => $registration->where('status', '!=', 'ausente')))
            ->pluck('id')->map(fn ($id): int => (int) $id)->unique();
        if ($expectedEntryIds->isEmpty()) {
            return false;
        }
        // El cierre depende de las zonas reales, no de cruces residuales sin
        // group_id. Los jugadores faltantes se verifican contra sus integrantes.
        $groups = $phase->groups()->with('groupEntries:id,group_id,entry_id')->get();
        if ($groups->isEmpty() || $groups->contains(fn ($group): bool => $group->status !== 'completed')) {
            return false;
        }

        $assignedEntryIds = $groups->flatMap->groupEntries->pluck('entry_id')
            ->map(fn ($id): int => (int) $id)->unique();

        return $expectedEntryIds->diff($assignedEntryIds)->isEmpty();
    }

    /**
     * Comprueba que cada horario tenga todos sus cruces configurados.
     */
    private function slotEliminationHasEveryCrossing(FiveQuillasPhase $phase): bool
    {
        if ($phase->matches()->doesntExist()
            || $phase->matches()->where('status', '!=', 'completed')->exists()) {
            return false;
        }

        $qualifiers = (int) data_get($phase->settings, 'qualifiers', 0);
        if ($qualifiers > 0) {
            $winnerCount = $phase->matches()->where('status', 'completed')
                ->whereNotNull('winner_entry_id')->distinct()->count('winner_entry_id');

            return $winnerCount >= $qualifiers;
        }

        $previous = $this->previousPhase($phase);
        if (! $previous || $previous->phase_type !== 'zones' || $previous->status !== 'completed') {
            return false;
        }

        $groupIds = $previous->groups()->pluck('id')->map(fn ($id): int => (int) $id)->unique();
        if ($groupIds->isEmpty()) {
            return false;
        }

        $crossings = collect(data_get($phase->settings, 'slot_crossings', []));
        $firstGroupIds = $crossings->pluck('first_group_id')->map(fn ($id): int => (int) $id)->filter()->unique();
        $secondGroupIds = $crossings->pluck('second_group_id')->map(fn ($id): int => (int) $id)->filter()->unique();

        return $groupIds->diff($firstGroupIds)->isEmpty()
            && $groupIds->diff($secondGroupIds)->isEmpty();
    }

    /**
     * Reconstruye posiciones finales desde el recorrido y rendimiento de cada participante.
     */
    public function recalculateFinalStandings(FiveQuillasCompetition $competition): void
    {
        DB::transaction(function () use ($competition): void {
            $this->lockCompetition($competition->id);
            $competition->entries()->update(['final_position' => null]);
            $phases = $competition->phases()->where('is_enabled', true)
                ->orderBy('sort_order')->get();

            foreach ($phases as $phase) {
                $hasLaterPhase = $competition->phases()->where('is_enabled', true)
                    ->where('sort_order', '>', $phase->sort_order)->exists();

                if (! $hasLaterPhase && $phase->phase_type === 'bracket'
                    && ($phase->status === 'completed' || $this->usesFinalWithPairings($phase))) {
                    $this->assignFinalPoints($phase);
                } elseif ($phase->status === 'completed') {
                    $this->assignPhaseEliminationPoints($phase);
                }
            }
        });
    }

    /**
     * Garantiza que las posiciones persistidas formen un orden completo y coherente.
     */
    public function ensureFinalStandingsOrder(FiveQuillasCompetition $competition): void
    {
        if ((int) data_get($competition->settings, 'standings_order_version', 0) >= 6) {
            if ($competition->status !== 'completed') {
                return;
            }
            $participantIds = $competition->phases->where('is_enabled', true)
                ->where('status', 'completed')->flatMap(fn ($phase) => $phase->phase_type === 'zones'
                    ? $phase->groups->flatMap->groupEntries->pluck('entry_id')
                    : $phase->matches->flatMap(fn ($match): array => [
                        $match->player_one_entry_id, $match->player_two_entry_id,
                    ]))->filter()->unique();
            $participants = $competition->entries()->whereIn('id', $participantIds)
                ->where('status', '!=', 'withdrawn')->get(['id', 'final_position']);
            $positions = $participants->pluck('final_position')->sort()->values()->all();
            if ($participants->isEmpty() || $positions === range(1, $participants->count())) {
                return;
            }
        }

        $this->normalizeByeScores($competition);
        $this->recalculateFinalStandings($competition);
        $competition->update([
            'settings' => array_merge($competition->settings ?? [], ['standings_order_version' => 6]),
        ]);
    }

    /**
     * Normaliza partidos contra LIBRE con los sets y puntos computados de la fase.
     */
    private function normalizeByeScores(FiveQuillasCompetition $competition): void
    {
        $groupIds = collect();
        $matches = FiveQuillasMatch::query()->with('phase')
            ->whereHas('phase', fn ($query) => $query->where('competition_id', $competition->id))
            ->where('status', 'completed')
            ->where(fn ($query) => $query
                ->where(fn ($one) => $one->whereNotNull('player_one_entry_id')->whereNull('player_two_entry_id'))
                ->orWhere(fn ($two) => $two->whereNull('player_one_entry_id')->whereNotNull('player_two_entry_id')))
            ->get();

        foreach ($matches as $match) {
            $bestOf = (int) $match->phase->sets_to_play;
            $winsNeeded = intdiv($bestOf, 2) + 1;
            $winnerIsOne = filled($match->player_one_entry_id);
            $match->update([
                'winner_entry_id' => $winnerIsOne ? $match->player_one_entry_id : $match->player_two_entry_id,
                'set_scores' => ['bye' => true, 'sets' => []],
                'player_one_actual_sets' => $winnerIsOne ? $winsNeeded : 0,
                'player_two_actual_sets' => $winnerIsOne ? 0 : $winsNeeded,
                'player_one_computed_sets' => $winnerIsOne ? $bestOf : 0,
                'player_two_computed_sets' => $winnerIsOne ? 0 : $bestOf,
                'player_one_points' => 0,
                'player_two_points' => 0,
                'is_bye' => true,
            ]);
            if ($match->group_id) {
                $groupIds->push((int) $match->group_id);
            }
        }

        $groupIds->unique()->each(fn (int $groupId) => $this->recalculateGroupStatistics($groupId));
    }

    /**
     * Resume partidos, sets, puntos y promedio usados para ordenar una entrada.
     */
    public function finalStandingPerformance(FiveQuillasCompetition $competition, int $entryId): array
    {
        $phase = $competition->phases()
            ->where('phase_type', '!=', 'zones')
            ->whereHas('matches', fn ($query) => $query
                ->where(fn ($players) => $players->where('player_one_entry_id', $entryId)
                    ->orWhere('player_two_entry_id', $entryId)))
            ->orderByDesc('sort_order')
            ->first();

        if ($phase) {
            return $this->entryPerformance(
                $phase->matches()->where('status', 'completed')->get(),
                $entryId,
            );
        }

        $zoneRow = FiveQuillasGroupEntry::query()->where('entry_id', $entryId)
            ->whereHas('group.phase', fn ($query) => $query
                ->where('competition_id', $competition->id)->where('phase_type', 'zones'))
            ->first();

        return [
            'wins' => (int) ($zoneRow?->match_wins ?? 0),
            'sets_difference' => (int) ($zoneRow?->sets_difference ?? 0),
            'average' => (float) ($zoneRow?->points_average ?? 0),
            'points_for' => (int) ($zoneRow?->points_for ?? 0),
        ];
    }

    /**
     * Asigna puntuación asociada a puestos finales de la fase.
     */
    private function assignFinalPoints(FiveQuillasPhase $phase): void
    {
        if ($phase->phase_type !== 'bracket') {
            return;
        }

        $matches = $phase->matches()->with('winner')->get();
        $lastRound = (int) $matches->max('round_number');
        $final = $matches->where('round_number', $lastRound)->first();
        $completed = $final?->status === 'completed' && $final->winner_entry_id;
        if (! $completed && (! $this->usesFinalWithPairings($phase) || $matches->where('round_number', 1)->count() !== 16)) {
            return;
        }

        $placements = collect();
        $position = 3;
        if ($completed) {
            $placements->put((int) $final->winner_entry_id, 1);
            if ($finalLoser = $this->loserEntryId($final)) {
                $placements->put($finalLoser, 2);
            }
        }
        for ($round = $lastRound - 1; $round >= 0; $round--) {
            $roundLosers = $matches->where('round_number', $round)->map(fn ($match) => $this->loserEntryId($match))
                ->filter()->unique()->sort(function (int $left, int $right) use ($matches): int {
                    $leftStats = $this->entryPerformance($matches, $left);
                    $rightStats = $this->entryPerformance($matches, $right);
                    // Todos los jugadores de este bloque fueron eliminados en la
                    // misma ronda. El orden deportivo se define exclusivamente
                    // por diferencia de sets y, en caso de igualdad, promedio.
                    foreach (['sets_difference', 'average'] as $field) {
                        if ($leftStats[$field] !== $rightStats[$field]) {
                            return $rightStats[$field] <=> $leftStats[$field];
                        }
                    }
                    return $left <=> $right;
                });
            if (! $completed) {
                $position = intdiv(32, 2 ** $round) + 1;
            }
            foreach ($roundLosers as $loser) {
                if (! $placements->has($loser)) { $placements->put($loser, $position++); }
            }
        }

        $entries = $phase->competition->entries()->with('registration')->whereIn('id', $placements->keys())->get()->keyBy('id');
        foreach ($placements as $entryId => $place) {
            $entry = $entries->get($entryId);
            if (! $entry) { continue; }
            $entry->update([
                'final_position' => $place,
                'status' => $place === 1 ? 'qualified' : 'eliminated',
            ]);
        }
    }

    /**
     * Asigna puntuación según la ronda en que cada entrada fue eliminada.
     */
    private function assignPhaseEliminationPoints(FiveQuillasPhase $phase): void
    {
        $qualified = $this->qualifiedEntriesFromPhase($phase)->pluck('id')->map(fn ($id): int => (int) $id);
        $futureEntrants = $phase->competition->entries()
            ->whereHas('entryPhase', fn ($query) => $query->where('sort_order', '>', $phase->sort_order))
            ->where('status', '!=', 'withdrawn')->pluck('id')->map(fn ($id): int => (int) $id);
        $stillCompeting = $qualified->merge($futureEntrants)->unique();

        $participantIds = $phase->phase_type === 'zones'
            ? $phase->groups()->with('groupEntries')->get()->flatMap->groupEntries->pluck('entry_id')
            : $phase->matches()->get()->flatMap(fn ($match): array => [
                $match->player_one_entry_id, $match->player_two_entry_id,
            ])->filter();
        $eliminated = $phase->competition->entries()->whereIn('id', $participantIds->unique())
            ->whereNotIn('id', $qualified)->where('status', '!=', 'withdrawn')->get();
        if ($eliminated->isEmpty()) {
            return;
        }

        $matches = $phase->matches()->where('status', 'completed')->get();
        $zoneRows = $phase->phase_type === 'zones'
            ? $phase->groups()->with('groupEntries')->get()->flatMap->groupEntries->keyBy('entry_id')
            : collect();
        $ordered = $eliminated->sort(function ($left, $right) use ($matches, $zoneRows, $phase): int {
            if ($phase->phase_type === 'zones') {
                $leftRow = $zoneRows->get($left->id);
                $rightRow = $zoneRows->get($right->id);
                foreach ([
                    [(int) ($leftRow?->final_place ?? 99), (int) ($rightRow?->final_place ?? 99), 'asc'],
                    [(int) ($leftRow?->sets_difference ?? 0), (int) ($rightRow?->sets_difference ?? 0), 'desc'],
                    [(float) ($leftRow?->points_average ?? 0), (float) ($rightRow?->points_average ?? 0), 'desc'],
                ] as [$a, $b, $direction]) {
                    if ($a !== $b) { return $direction === 'asc' ? $a <=> $b : $b <=> $a; }
                }

                return (int) $left->id <=> (int) $right->id;
            }

            // Una eliminación en una ronda posterior siempre representa una
            // mejor posición. Dentro de la misma ronda se aplican DS y promedio.
            $leftRound = $this->lastRoundPlayed($matches, (int) $left->id);
            $rightRound = $this->lastRoundPlayed($matches, (int) $right->id);
            if ($leftRound !== $rightRound) {
                return $rightRound <=> $leftRound;
            }

            $leftStats = $this->entryPerformance($matches, (int) $left->id);
            $rightStats = $this->entryPerformance($matches, (int) $right->id);
            foreach (['sets_difference', 'average'] as $field) {
                if ($leftStats[$field] !== $rightStats[$field]) {
                    return $rightStats[$field] <=> $leftStats[$field];
                }
            }
            return ($left->national_ranking_snapshot ?: PHP_INT_MAX)
                <=> ($right->national_ranking_snapshot ?: PHP_INT_MAX);
        })->values();

        $position = $stillCompeting->count() + 1;
        foreach ($ordered as $entry) {
            $place = $position++;
            $entry->update(['status' => 'eliminated', 'final_position' => $place]);
        }
    }

    /**
     * Obtiene la última ronda disputada por una entrada.
     */
    private function lastRoundPlayed($matches, int $entryId): int
    {
        return (int) $matches
            ->filter(fn ($match): bool => in_array($entryId, [
                (int) $match->player_one_entry_id,
                (int) $match->player_two_entry_id,
            ], true))
            ->max('round_number');
    }

    /**
     * Acumula indicadores deportivos de una entrada sobre una colección de partidos.
     */
    private function entryPerformance($matches, int $entryId): array
    {
        $wins = 0; $setsFor = 0; $setsAgainst = 0; $pointsFor = 0; $pointsAgainst = 0;
        foreach ($matches as $match) {
            $isOne = (int) $match->player_one_entry_id === $entryId;
            $isTwo = (int) $match->player_two_entry_id === $entryId;
            if (! $isOne && ! $isTwo) { continue; }
            $wins += (int) $match->winner_entry_id === $entryId ? 1 : 0;
            $setsFor += $isOne ? (int) $match->player_one_computed_sets : (int) $match->player_two_computed_sets;
            $setsAgainst += $isOne ? (int) $match->player_two_computed_sets : (int) $match->player_one_computed_sets;
            $pointsFor += $isOne ? (int) $match->player_one_points : (int) $match->player_two_points;
            $pointsAgainst += $isOne ? (int) $match->player_two_points : (int) $match->player_one_points;
        }
        return [
            'wins' => $wins,
            'sets_difference' => $setsFor - $setsAgainst,
            'average' => $pointsAgainst > 0 ? $pointsFor / $pointsAgainst : 0,
            'points_for' => $pointsFor,
        ];
    }

    /**
     * Ordena participantes con la posición y rendimiento guardados en la fase anterior.
     */
    private function orderByPreviousPhaseResult(FiveQuillasPhase $phase, $source)
    {
        $previous = $this->previousPhase($phase);
        if (! $previous || $previous->phase_type !== 'zones') {
            return collect($source)->values();
        }

        $rows = $previous->groups()->with('groupEntries')->get()->flatMap->groupEntries->keyBy('entry_id');
        return collect($source)->sort(function ($left, $right) use ($rows): int {
            $a = $rows->get($left->id);
            $b = $rows->get($right->id);
            foreach ([
                [(int) ($a?->final_place ?? 99), (int) ($b?->final_place ?? 99), 'asc'],
                [(int) ($a?->sets_difference ?? 0), (int) ($b?->sets_difference ?? 0), 'desc'],
                [(float) ($a?->points_average ?? 0), (float) ($b?->points_average ?? 0), 'desc'],
                [(int) ($a?->points_for ?? 0), (int) ($b?->points_for ?? 0), 'desc'],
            ] as [$leftValue, $rightValue, $direction]) {
                if ($leftValue !== $rightValue) {
                    return $direction === 'asc' ? $leftValue <=> $rightValue : $rightValue <=> $leftValue;
                }
            }
            return (int) $left->id <=> (int) $right->id;
        })->values();
    }

    /**
     * Convierte tamaño de llave y ronda en una etiqueta de instancia legible.
     */
    private function eliminationRoundLabel(int $bracketSize, int $round): string
    {
        $players = max(2, intdiv($bracketSize, 2 ** ($round - 1)));
        return match ($players) {
            2 => 'Final',
            4 => 'Semifinal',
            8 => 'Cuartos de final',
            16 => 'Octavos de final',
            32 => 'Dieciseisavos de final',
            64 => 'Treintaidosavos de final',
            default => 'Ronda de '.$players,
        };
    }

    /**
     * Obtiene el identificador del perdedor de un partido completado.
     */
    private function loserEntryId(FiveQuillasMatch $match): ?int
    {
        if (! $match->winner_entry_id) { return null; }
        $ids = collect([$match->player_one_entry_id, $match->player_two_entry_id])->filter()->map(fn ($id): int => (int) $id);
        return $ids->first(fn (int $id): bool => $id !== (int) $match->winner_entry_id);
    }

    /**
     * Selecciona la regla aplicable a una posición final.
     */
    private function ruleForPlacement(array $rules, int $place): ?array
    {
        // Una posición individual configurada tiene prioridad sobre rangos.
        foreach ($rules as $rule) {
            $description = Str::lower(Str::ascii((string) ($rule['description'] ?? '')));
            if (preg_match('/\b(?:zonas?|nac|nacional)\b|\bf[12]\s*nac\b/', $description.' '.Str::lower((string) ($rule['code'] ?? '')))) {
                continue;
            }
            preg_match_all('/\d+/', $description, $numbers);
            if (count($numbers[0]) === 1 && (int) $numbers[0][0] === $place) {
                return $rule;
            }
        }
        foreach ($rules as $rule) {
            $description = Str::lower((string) ($rule['description'] ?? ''));
            if (preg_match('/\b(?:zonas?|nac|nacional)\b|\bf[12]\s*nac\b/i', Str::ascii($description.' '.($rule['code'] ?? '')))) {
                continue;
            }
            preg_match_all('/\d+/', $description, $matches);
            $numbers = collect($matches[0] ?? [])->map(fn ($value): int => (int) $value)->values();
            if ($numbers->count() >= 2 && $place >= $numbers[0] && $place <= $numbers[1]) { return $rule; }
            if ($numbers->count() === 1 && $place === $numbers[0]) { return $rule; }
            if ($place === 1 && Str::contains($description, ['campeón', 'campeon', 'ganador']) && ! Str::contains($description, ['subcampe', 'finalista'])) { return $rule; }
            if ($place === 2 && Str::contains($description, ['finalista', 'subcampeón', 'subcampeon'])) { return $rule; }
            if (in_array($place, [3, 4], true) && Str::contains($description, 'semifinal')) { return $rule; }
            if ($place >= 5 && $place <= 8 && Str::contains($description, 'cuartos')) { return $rule; }
        }
        return null;
    }

    /**
     * Selecciona la regla aplicable según posición e instancia de la entrada.
     */
    private function ruleForEntryPlacement(array $rules, FiveQuillasCompetition $competition, FiveQuillasEntry $entry): ?array
    {
        // En el cuadro terminal se puntúa el puesto real, no el nombre de la ronda.
        $finalPhase = $competition->phases->where('is_enabled', true)->sortBy('sort_order')->last();
        if ($entry->final_position > 0 && $finalPhase?->phase_type === 'bracket'
            && $finalPhase->matches->contains(fn ($match): bool => in_array((int) $entry->id, [
                (int) $match->player_one_entry_id, (int) $match->player_two_entry_id,
            ], true))) {
            $positionRule = $this->ruleForPlacement($rules, (int) $entry->final_position);
            if ($positionRule) {
                return $positionRule;
            }
        }
        $instance = Str::lower(Str::ascii($this->competitionStageForEntry($competition, $entry)));
        $instance = preg_replace('/[^a-z0-9]+/', ' ', $instance) ?: '';

        // Una regla de zonas se aplica por la fase alcanzada, aunque el puesto
        // general caiga dentro del rango numérico de una grilla incompleta.
        if (str_starts_with($instance, 'zonas ')) {
            preg_match('/\d+/', $instance, $zonePlace);
            $genericZoneRule = null;
            foreach ($rules as $rule) {
                $description = Str::lower(Str::ascii((string) ($rule['description'] ?? '')));
                if (! preg_match('/\bzonas?\b/', $description)) {
                    continue;
                }
                preg_match_all('/\d+/', $description, $places);
                if (empty($places[0])) {
                    $genericZoneRule ??= $rule;
                } elseif (in_array($zonePlace[0] ?? '', $places[0], true)) {
                    return $rule;
                }
            }
            if ($genericZoneRule) {
                return $genericZoneRule;
            }
        }

        // En Circuito Argentino las instancias F1 NAC y F2 NAC identifican
        // la ronda Nacional exacta. Si la tabla de puntuación usa esos códigos,
        // tienen prioridad sobre un rango numérico genérico.
        if (preg_match('/\bf[12]\s+nac\b/', $instance, $stage)) {
            foreach ($rules as $rule) {
                $ruleText = Str::lower(Str::ascii(
                    (string) ($rule['code'] ?? '').' '.(string) ($rule['description'] ?? '')
                ));
                $ruleText = preg_replace('/[^a-z0-9]+/', ' ', $ruleText) ?: '';
                if (preg_match('/\b'.str_replace(' ', '\\s+', preg_quote($stage[0], '/')).'\b/', $ruleText)) {
                    return $rule;
                }
            }
        }

        return $this->ruleForPlacement($rules, $this->scoringPlacementForEntry($competition, $entry));
    }

    /**
     * Los puestos generales son consecutivos, pero LIBRE no representa una
     * eliminación ni permite a la fase anterior ocupar el rango de la llave.
     */
    private function scoringPlacementForEntry(FiveQuillasCompetition $competition, FiveQuillasEntry $entry): int
    {
        $entryId = (int) $entry->id;
        $phases = $competition->phases->where('is_enabled', true);
        $participated = fn ($match): bool => in_array($entryId, [
            (int) $match->player_one_entry_id, (int) $match->player_two_entry_id,
        ], true);
        $phase = $phases->sortByDesc('sort_order')->first(function ($phase) use ($entryId, $participated): bool {
            return $phase->phase_type === 'zones'
                ? $phase->groups->flatMap->groupEntries->contains('entry_id', $entryId)
                : $phase->matches->contains($participated);
        });

        if (! $phase) {
            return (int) $entry->final_position;
        }

        if ($phase->phase_type === 'bracket') {
            $loss = $phase->matches->filter($participated)
                ->where('status', 'completed')
                ->first(fn ($match): bool => $match->winner_entry_id
                    && (int) $match->winner_entry_id !== $entryId);
            if ($loss) {
                $size = (int) data_get($phase->settings, 'bracket_size', 0);
                if ($size < 2) {
                    $size = $phase->matches->where('round_number', 1)->count() * 2;
                }
                if ($size >= 2) {
                    $losers = $phase->matches->where('round_number', $loss->round_number)
                        ->map(fn ($match) => $this->loserEntryId($match))->filter();
                    $firstPlace = $competition->entries->whereIn('id', $losers)->min('final_position');
                    $offset = $firstPlace ? max(0, (int) $entry->final_position - (int) $firstPlace) : 0;

                    return intdiv($size, 2 ** (int) $loss->round_number) + 1 + $offset;
                }
            }
        }

        $later = $phases->where('sort_order', '>', $phase->sort_order);
        $capacity = $later->where('phase_type', 'bracket')->max(function ($phase): int {
            return (int) data_get($phase->settings, 'bracket_size', 0)
                ?: $phase->matches->where('round_number', 1)->count() * 2;
        }) ?? 0;
        $laterEntrants = $later->flatMap(function ($phase) {
            return $phase->phase_type === 'zones'
                ? $phase->groups->flatMap->groupEntries->pluck('entry_id')
                : $phase->matches->flatMap(fn ($match): array => [
                    $match->player_one_entry_id, $match->player_two_entry_id,
                ]);
        })->filter()->unique()->count();

        return (int) $entry->final_position + max(0, $capacity - $laterEntrants);
    }

    /**
     * Coloca al ganador en el casillero conectado de la ronda siguiente.
     */
    private function advanceEntry(?int $matchId, ?int $position, int $entryId): void
    {
        if (! $matchId || ! in_array($position, [1, 2], true)) {
            return;
        }
        FiveQuillasMatch::query()->whereKey($matchId)->update([
            $position === 1 ? 'player_one_entry_id' : 'player_two_entry_id' => $entryId,
        ]);
    }

    /**
     * Retira una propagación anterior cuando cambia el partido de origen.
     */
    private function removeAdvancedEntry(?int $matchId, ?int $position, ?int $entryId): void
    {
        if (! $matchId || ! $entryId || ! in_array($position, [1, 2], true)) {
            return;
        }

        $field = $position === 1 ? 'player_one_entry_id' : 'player_two_entry_id';
        FiveQuillasMatch::query()->whereKey($matchId)->where($field, $entryId)->update([
            $field => null,
            'table_number' => null,
            'status' => 'pending',
        ]);
    }

    /**
     * Revierte avances automáticos encadenados originados por lugares LIBRE.
     */
    private function resetAutomaticByeChain(int $matchId): void
    {
        $match = FiveQuillasMatch::query()->find($matchId);
        if (! $match || $match->status !== 'completed' || ! $match->is_bye) {
            return;
        }

        $dependentIds = collect([$match->next_match_id, $match->loser_next_match_id])->filter()->unique();
        $hasPlayedDependent = FiveQuillasMatch::query()
            ->whereIn('id', $dependentIds)
            ->where('status', 'completed')
            ->where('is_bye', false)
            ->exists();
        if ($hasPlayedDependent) {
            throw ValidationException::withMessages([
                'match' => 'Primero tenés que reiniciar los partidos posteriores que ya fueron disputados.',
            ]);
        }

        foreach ($dependentIds as $dependentId) {
            $this->resetAutomaticByeChain((int) $dependentId);
        }

        $winnerId = (int) $match->winner_entry_id;
        $loserId = $this->loserEntryId($match);
        $this->removeAdvancedEntry($match->next_match_id, $match->next_match_position, $winnerId);
        $this->removeAdvancedEntry($match->loser_next_match_id, $match->loser_next_match_position, $loserId);

        $match->update([
            'set_scores' => null,
            'player_one_actual_sets' => 0,
            'player_two_actual_sets' => 0,
            'player_one_computed_sets' => 0,
            'player_two_computed_sets' => 0,
            'player_one_points' => 0,
            'player_two_points' => 0,
            'winner_entry_id' => null,
            'table_number' => null,
            'is_bye' => false,
            'status' => 'pending',
        ]);
    }

    /**
     * Proclama avances automáticos de partidos que tienen un único participante real.
     */
    private function resolveReadyByes($matchIds): void
    {
        $ids = collect($matchIds)->map(fn ($id): int => (int) $id)->unique()->values();

        // Repite el recorrido porque un pase libre resuelto puede habilitar otro
        // pase libre en la ronda siguiente.
        do {
            $resolved = 0;
            $candidates = FiveQuillasMatch::query()->whereIn('id', $ids)
                ->orderBy('round_number')->orderBy('bracket_order')->get();

            foreach ($candidates as $candidate) {
                if ($candidate->status === 'completed') {
                    continue;
                }
                $sourceMatches = FiveQuillasMatch::query()
                    ->where('next_match_id', $candidate->id)
                    ->orWhere('loser_next_match_id', $candidate->id)
                    ->get();
                if ($sourceMatches->isNotEmpty() && $sourceMatches->every(fn ($source): bool => $source->status === 'completed')) {
                    $before = $candidate->status;
                    $this->resolveBye($candidate);
                    $candidate->refresh();
                    $resolved += $before !== 'completed' && $candidate->status === 'completed' ? 1 : 0;
                }
            }
        } while ($resolved > 0);
    }

    /**
     * Recalcula desde cero la tabla de una zona a partir de sus partidos.
     */
    private function recalculateGroupStatistics(int $groupId): void
    {
        $group = FiveQuillasGroup::query()->with(['groupEntries', 'matches'])->findOrFail($groupId);
        foreach ($group->groupEntries as $row) {
            $wins = 0; $setsFor = 0; $setsAgainst = 0; $pointsFor = 0; $pointsAgainst = 0;
            foreach ($group->matches->where('status', 'completed') as $match) {
                $isOne = (int) $match->player_one_entry_id === (int) $row->entry_id;
                $isTwo = (int) $match->player_two_entry_id === (int) $row->entry_id;
                if (! $isOne && ! $isTwo) { continue; }
                $wins += (int) $match->winner_entry_id === (int) $row->entry_id ? 1 : 0;
                $setsFor += $isOne ? $match->player_one_computed_sets : $match->player_two_computed_sets;
                $setsAgainst += $isOne ? $match->player_two_computed_sets : $match->player_one_computed_sets;
                $pointsFor += $isOne ? $match->player_one_points : $match->player_two_points;
                $pointsAgainst += $isOne ? $match->player_two_points : $match->player_one_points;
            }
            $row->update([
                'match_wins' => $wins,
                'sets_difference' => $setsFor - $setsAgainst,
                'points_for' => $pointsFor,
                'points_against' => $pointsAgainst,
                'points_average' => $pointsAgainst > 0 ? round($pointsFor / $pointsAgainst, 3) : 0,
            ]);
        }

        $matchesByLabel = $group->matches->keyBy('label');
        $firstMatch = $matchesByLabel->get('Definición del primer puesto');
        $secondMatch = $matchesByLabel->get('Definición del segundo puesto');
        $definedPlaces = collect();
        if ($firstMatch?->status === 'completed' && $firstMatch->winner_entry_id) {
            $definedPlaces->put((int) $firstMatch->winner_entry_id, 1);
        }
        if ($secondMatch?->status === 'completed' && $secondMatch->winner_entry_id) {
            $definedPlaces->put((int) $secondMatch->winner_entry_id, 2);
        }
        foreach ($definedPlaces as $entryId => $place) {
            $group->groupEntries()->where('entry_id', $entryId)->update(['final_place' => $place]);
            $group->groupEntries()->where('entry_id', '!=', $entryId)
                ->where('final_place', $place)->update(['final_place' => null]);
            $group->groupEntries->firstWhere('entry_id', $entryId)?->entry()
                ->update(['status' => 'qualified']);
        }
        $group->load('groupEntries');
        $this->refreshConfiguredSlotCrossings($group);

        if ($group->matches->isNotEmpty() && $group->matches->every(fn ($match): bool => $match->status === 'completed')) {
            $recoveryMatch = $matchesByLabel->get('Perdedores')
                ?? $matchesByLabel->get('Partido de recuperación');
            $places = collect();
            if ($firstMatch?->winner_entry_id) { $places->put((int) $firstMatch->winner_entry_id, 1); }
            if ($secondMatch?->winner_entry_id) { $places->put((int) $secondMatch->winner_entry_id, 2); }
            $third = $secondMatch ? $this->loserEntryId($secondMatch) : null;
            if ($third) { $places->put($third, 3); }
            $fourth = $recoveryMatch ? $this->loserEntryId($recoveryMatch) : null;
            if ($fourth && ! $places->has($fourth)) { $places->put($fourth, 4); }

            $remaining = $group->groupEntries()->whereNotIn('entry_id', $places->keys())
                ->orderByDesc('match_wins')->orderByDesc('sets_difference')
                ->orderByDesc('points_average')->orderByDesc('points_for')->get();
            foreach ($remaining as $row) {
                $places->put((int) $row->entry_id, $places->count() + 1);
            }
            foreach ($group->groupEntries as $row) {
                $place = (int) $places->get((int) $row->entry_id);
                $row->update(['final_place' => $place]);
                $row->entry()->update(['status' => $place <= 2 ? 'qualified' : 'eliminated']);
            }
            $group->update(['status' => 'completed']);
            if ($group->phase->groups()->where('status', '!=', 'completed')->doesntExist()) {
                $zonePhase = $group->phase()->first();
                if ($this->zonesHaveEveryScheduledPlayer($zonePhase)) {
                    $zonePhase->update(['status' => 'completed']);
                    $this->assignPhaseEliminationPoints($zonePhase);
                } else {
                    $zonePhase->update(['status' => 'in_progress']);
                    $zonePhase->competition()->update(['status' => 'in_progress']);
                }
            }
        }
    }

    /**
     * Actualiza nombres pendientes de cruces al conocerse los clasificados de zona.
     */
    private function refreshConfiguredSlotCrossings(FiveQuillasGroup $group): void
    {
        $phases = $group->phase->competition->phases()->where('phase_type', 'slot_elimination')
            ->where('is_enabled', true)->get();

        foreach ($phases as $phase) {
            if ((int) ($this->previousPhase($phase)?->id ?? 0) !== (int) $group->phase_id) {
                continue;
            }
            $crossings = collect(data_get($phase->settings, 'slot_crossings', []));
            foreach ($crossings as $index => $crossing) {
                $attributes = [];
                if ((int) ($crossing['first_group_id'] ?? 0) === (int) $group->id) {
                    $attributes['player_one_entry_id'] = $group->groupEntries
                        ->firstWhere('final_place', 1)?->entry_id;
                }
                if ((int) ($crossing['second_group_id'] ?? 0) === (int) $group->id) {
                    $attributes['player_two_entry_id'] = $group->groupEntries
                        ->firstWhere('final_place', 2)?->entry_id;
                }
                if ($attributes !== []) {
                    $phase->matches()->where('round_number', 1)
                        ->where('bracket_order', $index + 1)
                        ->whereIn('status', ['pending', 'scheduled'])
                        ->update($attributes);
                }
            }
        }
    }

    /**
     * Genera un código de fase estable y no repetido dentro de la competencia.
     */
    private function uniquePhaseCode(FiveQuillasCompetition $competition, string $name, $usedCodes): string
    {
        $base = Str::slug($name) ?: 'fase';
        $code = $base;
        $suffix = 2;
        while ($usedCodes->contains($code) || $competition->phases()->where('code', $code)->exists()) {
            $code = $base.'-'.$suffix++;
        }
        return $code;
    }

    /**
     * Crea partidos de zona y definiciones de puestos para sus integrantes.
     */
    private function createZoneBracket(FiveQuillasPhase $phase, FiveQuillasGroup $group, $entries): void
    {
        $public = $group->is_public;
        // Todas las zonas pertenecientes al mismo horario comienzan juntas.
        // La mesa se asigna manualmente al llamar cada partido.
        $slotStartsAt = $group->slot()->value('starts_at');
        $secondPlace = $group->matches()->create([
            'phase_id' => $phase->id, 'round_number' => 3, 'bracket_order' => 1,
            'label' => 'Definición del segundo puesto', 'is_public' => $public,
        ]);
        $winnersFinal = $group->matches()->create([
            'phase_id' => $phase->id, 'round_number' => 2, 'bracket_order' => 1,
            'label' => 'Definición del primer puesto', 'loser_next_match_id' => $secondPlace->id,
            'loser_next_match_position' => 1, 'is_public' => $public,
        ]);
        $losersMatch = $group->matches()->create([
            'phase_id' => $phase->id, 'round_number' => 2, 'bracket_order' => 2,
            'label' => 'Perdedores', 'next_match_id' => $secondPlace->id,
            'next_match_position' => 2, 'is_public' => $public,
        ]);
        $matchOne = $group->matches()->create([
            'phase_id' => $phase->id, 'round_number' => 1, 'bracket_order' => 1,
            'label' => 'Partido 1', 'player_one_entry_id' => $entries->get(1)?->id,
            'player_two_entry_id' => $entries->get(2)?->id, 'next_match_id' => $winnersFinal->id,
            'next_match_position' => 1, 'loser_next_match_id' => $losersMatch->id,
            'loser_next_match_position' => 1, 'is_public' => $public,
            'scheduled_at' => $slotStartsAt,
        ]);
        $matchTwo = $group->matches()->create([
            'phase_id' => $phase->id, 'round_number' => 1, 'bracket_order' => 2,
            'label' => 'Partido 2', 'player_one_entry_id' => $entries->get(3)?->id,
            'player_two_entry_id' => $entries->get(4)?->id, 'next_match_id' => $winnersFinal->id,
            'next_match_position' => 2, 'loser_next_match_id' => $losersMatch->id,
            'loser_next_match_position' => 2, 'is_public' => $public,
            'scheduled_at' => $slotStartsAt,
        ]);
        $this->resolveBye($matchOne);
        $this->resolveBye($matchTwo);
    }

    /**
     * Completa un partido contra LIBRE y propaga al único participante.
     */
    private function resolveBye($match): void
    {
        $players = collect([$match->player_one_entry_id, $match->player_two_entry_id])->filter();
        if ($players->count() > 1) {
            return;
        }

        if ($players->isEmpty()) {
            $match->update([
                'winner_entry_id' => null,
                'set_scores' => ['bye' => true, 'sets' => []],
                'player_one_actual_sets' => 0,
                'player_two_actual_sets' => 0,
                'player_one_computed_sets' => 0,
                'player_two_computed_sets' => 0,
                'is_bye' => true,
                'status' => 'completed',
            ]);

            return;
        }

        $winnerId = (int) $players->first();
        if (FiveQuillasEntry::query()->find($winnerId)?->registration?->status === 'ausente') {
            return;
        }
        $match->update([
            'winner_entry_id' => $winnerId,
            'set_scores' => ['bye' => true, 'sets' => []],
            'player_one_actual_sets' => $match->player_one_entry_id ? intdiv((int) $match->phase()->value('sets_to_play'), 2) + 1 : 0,
            'player_two_actual_sets' => $match->player_two_entry_id ? intdiv((int) $match->phase()->value('sets_to_play'), 2) + 1 : 0,
            'player_one_computed_sets' => $match->player_one_entry_id ? (int) $match->phase()->value('sets_to_play') : 0,
            'player_two_computed_sets' => $match->player_two_entry_id ? (int) $match->phase()->value('sets_to_play') : 0,
            'is_bye' => true,
            'status' => 'completed',
        ]);
        $field = $match->next_match_position === 1 ? 'player_one_entry_id' : 'player_two_entry_id';
        $match->nextMatch()->update([$field => $winnerId]);
    }

    /**
     * Construye la definición de fases correspondiente al formato inicial elegido.
     */
    private function phaseTemplate(Tournament $tournament, string $format = 'zones_final'): array
    {
        if ($format === 'circuit_argentino') {
            $categories = Category::query()->where('discipline_id', $tournament->discipline_id)->get();
            $masters = $categories->filter(fn ($category): bool => Str::upper(trim($category->code)) === 'M'
                || Str::contains(Str::lower(Str::ascii($category->name)), 'master'))->pluck('id')->all();
            $nationals = $categories->filter(fn ($category): bool => in_array(Str::upper(trim($category->code)), ['N', 'PN'], true)
                || Str::contains(Str::lower(Str::ascii($category->name)), 'nacional'))
                ->whereNotIn('id', $masters)->pluck('id')->all();
            $initial = $categories->whereNotIn('id', array_merge($masters, $nationals))->pluck('id')->all();
            return [
                $this->phase('zones', 'Zonas', 'zones', 1, 3, 'manual', true, ['entry_category_ids' => $initial]),
                $this->phase('slot-elimination', 'Eliminación por horario', 'slot_elimination', 2, 3, 'manual', true),
                $this->phase('national-play-in', 'Emparejamientos de Primera Nacional', 'play_in', 3, 3, 'national_ranking', true, ['qualifiers' => 32]),
                $this->phase('national', 'Primera Nacional', 'bracket', 4, 5, 'national_ranking', true, [
                    'entry_category_ids' => $nationals,
                    'direct_entry_seed_count' => 32,
                    'bracket_size' => 64,
                    'qualifiers' => 16,
                    'stop_after_rounds' => 2,
                    'bracket_pairs' => $this->officialBracketPairs(64),
                    'schedules' => [
                        ['name' => 'Horario 1', 'starts_at' => null, 'round_number' => 1, 'bracket_section' => '1-64 a 61-4', 'from_match' => 1, 'to_match' => 16, 'tables' => null],
                        ['name' => 'Horario 2', 'starts_at' => null, 'round_number' => 1, 'bracket_section' => '3-62 a 2-63', 'from_match' => 17, 'to_match' => 32, 'tables' => null],
                    ],
                ]),
                $this->phase('master-final', 'Master / Etapa final', 'bracket', 5, 5, 'national_ranking', false, [
                    'entry_category_ids' => $masters,
                    'direct_entry_seed_count' => 16,
                    'bracket_size' => 32,
                    'bracket_pairs' => $this->officialBracketPairs(32),
                ]),
            ];
        }

        if ($format === 'direct_elimination') {
            return [
                $this->phase('final', 'Cuadro eliminatorio', 'bracket', 1, 3, 'number_draw', false, [
                    'bracket_size' => 16,
                    'bracket_pairs' => $this->officialBracketPairs(16),
                ]),
            ];
        }

        if ($format === 'zones_final' || $format === 'custom') {
            return [
                $this->phase('zones', 'Zonas', 'zones', 1, 3, 'manual', true),
                $this->phase('final', 'Cuadro final', 'bracket', 2, 3, 'number_draw', false, [
                    'bracket_size' => 16,
                    'bracket_pairs' => $this->officialBracketPairs(16),
                ]),
            ];
        }

        return [
            $this->phase('zones', 'Zonas', 'zones', 1, 3, 'manual', true),
            $this->phase('intermediate', 'Fase intermedia', 'slot_elimination', 2, 3, 'previous_results', true),
            $this->phase('final', 'Cuadro final', 'bracket', 3, 3, 'number_draw', false, [
                'bracket_size' => 16,
                'bracket_pairs' => $this->officialBracketPairs(16),
            ]),
        ];
    }

    /**
     * Genera el orden oficial de emparejamientos por semillas para una potencia de dos.
     */
    private function officialBracketPairs(int $size): array
    {
        return match ($size) {
            2 => [[1,2]],
            4 => [[1,4],[2,3]],
            8 => [[1,8],[4,5],[3,6],[7,2]],
            16 => [[1,16],[9,8],[5,12],[13,4],[3,14],[11,6],[7,10],[15,2]],
            32 => [[1,32],[16,17],[9,24],[25,8],[5,28],[12,21],[13,20],[29,4],
                [3,30],[14,19],[11,22],[27,6],[7,26],[10,23],[15,18],[31,2]],
            64 => [[1,64],[32,33],[17,48],[49,16],[9,56],[24,41],[25,40],[57,8],
                [5,60],[28,37],[12,53],[21,44],[13,52],[20,45],[29,36],[61,4],
                [3,62],[30,35],[19,46],[51,14],[11,54],[43,22],[27,38],[59,6],
                [7,58],[39,26],[23,42],[55,10],[15,50],[47,18],[31,34],[63,2]],
            128, 256 => $this->generatedBracketPairs($size),
            default => throw ValidationException::withMessages([
                'phases' => 'El cuadro debe tener 2, 4, 8, 16, 32, 64, 128 o 256 posiciones.',
            ]),
        };
    }

    /**
     * Obtiene la fase inmediatamente anterior por orden.
     */
    private function previousPhase(FiveQuillasPhase $phase): ?FiveQuillasPhase
    {
        $configuredId = (int) data_get($phase->settings, 'previous_phase_id', 0);
        if ($configuredId > 0) {
            $configured = $phase->competition->phases()->where('is_enabled', true)->find($configuredId);
            if ($configured) {
                return $configured;
            }
        }

        return $phase->competition->phases()->where('is_enabled', true)
            ->where('sort_order', '<', $phase->sort_order)->orderByDesc('sort_order')->first();
    }

    /**
     * Genera pares de posiciones cuyo total es el tamaño de llave más uno.
     */
    private function generatedBracketPairs(int $size): array
    {
        $order = [1, 2];
        while (count($order) < $size) {
            $sum = count($order) * 2 + 1;
            $next = [];
            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $sum - $seed;
            }
            $order = $next;
        }

        return collect($order)->chunk(2)->map(fn ($pair): array => $pair->values()->all())->all();
    }

    /**
     * Normaliza los atributos necesarios para crear una fase de plantilla.
     */
    private function phase(string $code, string $name, string $type, int $order, int $sets, string $seeding, bool $split, array $settings = []): array
    {
        if ($type !== 'zones' && ! array_key_exists('schedules', $settings)) {
            $settings['schedules'] = [[
                'name' => 'Horario principal',
                'starts_at' => null,
                'round_number' => 1,
                'bracket_section' => null,
                'from_match' => null,
                'to_match' => null,
                'tables' => null,
            ]];
        }

        return [
            'code' => $code, 'name' => $name, 'phase_type' => $type, 'sort_order' => $order,
            'sets_to_play' => $sets, 'points_per_set' => 60, 'seeding_method' => $seeding,
            'split_by_slot' => $split, 'is_enabled' => true, 'status' => 'pending', 'is_public' => false,
            'settings' => $settings,
        ];
    }

    /**
     * Genera un slug público único para la competencia.
     */
    private function uniqueSlug(Tournament $tournament): string
    {
        $base = Str::slug($tournament->name).'-'.$tournament->id;
        $slug = $base;
        $suffix = 2;
        while (FiveQuillasCompetition::query()->where('public_slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }
}
