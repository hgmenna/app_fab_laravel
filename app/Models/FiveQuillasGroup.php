<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Zona perteneciente a una fase y, opcionalmente, a un horario de inscripción.
 */
class FiveQuillasGroup extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['phase_id', 'tournament_slot_id', 'name', 'sort_order', 'status', 'is_public'];
    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['is_public' => 'boolean'];

    /**
     * Define la relación belongsTo con FiveQuillasPhase del modelo FiveQuillasGroup.
     */
    public function phase() { return $this->belongsTo(FiveQuillasPhase::class, 'phase_id'); }
    /**
     * Define la relación belongsTo con TournamentSlot del modelo FiveQuillasGroup.
     */
    public function slot() { return $this->belongsTo(TournamentSlot::class, 'tournament_slot_id'); }
    /**
     * Define la relación hasMany con FiveQuillasGroupEntry del modelo FiveQuillasGroup.
     */
    public function groupEntries() { return $this->hasMany(FiveQuillasGroupEntry::class, 'group_id')->orderBy('position'); }
    /**
     * Define la relación hasMany con FiveQuillasMatch del modelo FiveQuillasGroup.
     */
    public function matches() { return $this->hasMany(FiveQuillasMatch::class, 'group_id'); }
}
