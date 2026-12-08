<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia TournamentRegistrationParticipant y sus relaciones de dominio. */
class TournamentRegistrationParticipant extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['tournament_registration_id', 'player_id', 'position'];

    /**
     * Define la relación belongsTo con TournamentRegistration del modelo TournamentRegistrationParticipant.
     */
    public function registration()
    {
        return $this->belongsTo(TournamentRegistration::class, 'tournament_registration_id');
    }

    /**
     * Define la relación belongsTo con Player del modelo TournamentRegistrationParticipant.
     */
    public function player()
    {
        return $this->belongsTo(Player::class);
    }
}
