<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Posición de una entrada dentro de una zona junto con sus estadísticas recalculables.
 */
class FiveQuillasGroupEntry extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['group_id', 'entry_id', 'position', 'match_wins', 'sets_difference', 'points_for', 'points_against', 'points_average', 'final_place'];
    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['points_average' => 'decimal:3'];

    /**
     * Define la relación belongsTo con FiveQuillasGroup del modelo FiveQuillasGroupEntry.
     */
    public function group() { return $this->belongsTo(FiveQuillasGroup::class, 'group_id'); }
    /**
     * Define la relación belongsTo con FiveQuillasEntry del modelo FiveQuillasGroupEntry.
     */
    public function entry() { return $this->belongsTo(FiveQuillasEntry::class, 'entry_id'); }
}
