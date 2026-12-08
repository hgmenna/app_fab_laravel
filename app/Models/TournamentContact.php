<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modelo de persistencia TournamentContact y sus relaciones de dominio. */
class TournamentContact extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['tournament_id', 'name', 'phone', 'sort_order'];

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentContact.
     */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }
}
