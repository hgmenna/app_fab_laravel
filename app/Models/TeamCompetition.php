<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia TeamCompetition y sus relaciones de dominio. */
class TeamCompetition extends Model
{
    /** Atributos protegidos frente a asignación masiva del modelo. */
    protected $guarded = ['id'];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['state' => 'array', 'is_public' => 'boolean'];

    /**
     * Define la relación belongsTo con TournamentModality del modelo TeamCompetition.
     */
    public function tournamentModality()
    {
        return $this->belongsTo(TournamentModality::class);
    }
}
