<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modelo de persistencia MarkerMatchAssignment y sus relaciones de dominio. */
class MarkerMatchAssignment extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['five_quillas_match_id', 'external_id', 'table_number', 'revision', 'points_per_set', 'sets_to_win', 'status'];

    /**
     * Define la relación belongsTo con FiveQuillasMatch del modelo MarkerMatchAssignment.
     */
    public function match(): BelongsTo
    {
        return $this->belongsTo(FiveQuillasMatch::class, 'five_quillas_match_id');
    }
}
