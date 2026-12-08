<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Raíz deportiva de un torneo de cinco quillas; agrupa fases, entradas y configuración pública.
 */
class FiveQuillasCompetition extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['tournament_id', 'public_slug', 'status', 'is_public', 'settings'];
    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['is_public' => 'boolean', 'settings' => 'array'];

    /**
     * Define la relación belongsTo con Tournament del modelo FiveQuillasCompetition.
     */
    public function tournament() { return $this->belongsTo(Tournament::class); }
    /**
     * Define la relación hasMany con FiveQuillasPhase del modelo FiveQuillasCompetition.
     */
    public function phases() { return $this->hasMany(FiveQuillasPhase::class, 'competition_id')->orderBy('sort_order'); }
    /**
     * Define la relación hasMany con FiveQuillasEntry del modelo FiveQuillasCompetition.
     */
    public function entries() { return $this->hasMany(FiveQuillasEntry::class, 'competition_id'); }
}
