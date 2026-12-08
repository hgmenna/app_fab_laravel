<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Etapa configurable de la competencia con su método de ingreso, reglas de juego y horarios.
 */
class FiveQuillasPhase extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['competition_id', 'code', 'name', 'phase_type', 'sort_order', 'sets_to_play', 'points_per_set', 'seeding_method', 'split_by_slot', 'is_enabled', 'status', 'is_public', 'settings'];
    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['split_by_slot' => 'boolean', 'is_enabled' => 'boolean', 'is_public' => 'boolean', 'settings' => 'array'];

    /**
     * Calcula la revisión de programación utilizada para impedir guardar horarios desactualizados.
     */
    public function scheduleRevision(): string
    {
        return hash('sha256', serialize([
            $this->id,
            data_get($this->settings, 'schedules'),
            data_get($this->settings, 'tables'),
            data_get($this->settings, 'estimated_minutes'),
        ]));
    }

    /** Reconoce fases que ya tienen actividad pero conservan un estado anterior. */
    public function displayStatus(): string
    {
        if (! in_array($this->status, ['ready', 'pending', 'draft'], true)) {
            return $this->status;
        }

        $activeStatuses = ['called', 'in_progress'];
        $hasActiveMatch = $this->relationLoaded('matches')
            ? $this->matches->whereIn('status', $activeStatuses)->contains(fn (FiveQuillasMatch $match): bool => ! $match->is_bye)
            : $this->matches()->whereIn('status', $activeStatuses)->where('is_bye', false)->exists();

        return $hasActiveMatch ? 'in_progress' : $this->status;
    }

    /** Identifica los partidos con retratos en la llave que define al campeón. */
    public function portraitRound(FiveQuillasMatch $match): ?string
    {
        if ($this->phase_type !== 'bracket' || (int) data_get($this->settings, 'qualifiers', 0) > 1
            || ! preg_match('/^(final|semifinal)(?:\s+\d+)?$/i', trim((string) $match->label), $parts)) {
            return null;
        }

        $round = strtolower($parts[1]);
        if (($round === 'final') !== ($match->next_match_id === null)) {
            return null;
        }

        $hasLaterPhase = self::query()->where('competition_id', $this->competition_id)
            ->where('is_enabled', true)->where('sort_order', '>', $this->sort_order)->exists();

        return $hasLaterPhase ? null : $round;
    }

    /**
     * Define la relación belongsTo con FiveQuillasCompetition del modelo FiveQuillasPhase.
     */
    public function competition() { return $this->belongsTo(FiveQuillasCompetition::class, 'competition_id'); }
    /**
     * Define la relación hasMany con FiveQuillasGroup del modelo FiveQuillasPhase.
     */
    public function groups() { return $this->hasMany(FiveQuillasGroup::class, 'phase_id')->orderBy('sort_order'); }
    /**
     * Define la relación hasMany con FiveQuillasMatch del modelo FiveQuillasPhase.
     */
    public function matches() { return $this->hasMany(FiveQuillasMatch::class, 'phase_id')->orderBy('round_number')->orderBy('bracket_order'); }
}
