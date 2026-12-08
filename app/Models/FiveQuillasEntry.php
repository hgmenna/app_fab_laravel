<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Participación única de un jugador; conserva origen, ranking histórico, fase de ingreso y posición final.
 */
class FiveQuillasEntry extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['competition_id', 'tournament_registration_id', 'registration_participant_id', 'player_id', 'source_slot_id', 'entry_phase_id', 'national_ranking_snapshot', 'seed', 'final_position', 'status'];

    /**
     * Define la relación belongsTo con FiveQuillasCompetition del modelo FiveQuillasEntry.
     */
    public function competition() { return $this->belongsTo(FiveQuillasCompetition::class, 'competition_id'); }
    /**
     * Define la relación belongsTo con TournamentRegistration del modelo FiveQuillasEntry.
     */
    public function registration() { return $this->belongsTo(TournamentRegistration::class, 'tournament_registration_id'); }
    /**
     * Define la relación belongsTo con TournamentRegistrationParticipant del modelo FiveQuillasEntry.
     */
    public function registrationParticipant() { return $this->belongsTo(TournamentRegistrationParticipant::class, 'registration_participant_id'); }
    /**
     * Define la relación belongsTo con Player del modelo FiveQuillasEntry.
     */
    public function player() { return $this->belongsTo(Player::class); }
    /**
     * Define la relación belongsTo con TournamentSlot del modelo FiveQuillasEntry.
     */
    public function sourceSlot() { return $this->belongsTo(TournamentSlot::class, 'source_slot_id'); }
    /**
     * Define la relación belongsTo con FiveQuillasPhase del modelo FiveQuillasEntry.
     */
    public function entryPhase() { return $this->belongsTo(FiveQuillasPhase::class, 'entry_phase_id'); }
}
