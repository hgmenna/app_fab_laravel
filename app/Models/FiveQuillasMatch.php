<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Partido conectado a una llave; conserva resultados reales, valores computados, ganador y propagación.
 */
class FiveQuillasMatch extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['phase_id', 'group_id', 'round_number', 'bracket_order', 'label', 'player_one_entry_id', 'player_two_entry_id', 'set_scores', 'player_one_actual_sets', 'player_two_actual_sets', 'player_one_computed_sets', 'player_two_computed_sets', 'player_one_points', 'player_two_points', 'winner_entry_id', 'next_match_id', 'next_match_position', 'loser_next_match_id', 'loser_next_match_position', 'table_number', 'scheduled_at', 'estimated_minutes', 'is_bye', 'status', 'is_public'];
    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['set_scores' => 'array', 'scheduled_at' => 'datetime', 'is_bye' => 'boolean', 'is_public' => 'boolean'];

    /** Identifica el estado del partido que se mostró al abrir el formulario. */
    public function editRevision(): string
    {
        $attributes = $this->getRawOriginal();
        ksort($attributes);

        return hash('sha256', serialize($attributes));
    }

    /**
     * Define la relación belongsTo con FiveQuillasPhase del modelo FiveQuillasMatch.
     */
    public function phase() { return $this->belongsTo(FiveQuillasPhase::class, 'phase_id'); }
    /**
     * Define la relación belongsTo con FiveQuillasGroup del modelo FiveQuillasMatch.
     */
    public function group() { return $this->belongsTo(FiveQuillasGroup::class, 'group_id'); }
    /**
     * Define la relación belongsTo con FiveQuillasEntry del modelo FiveQuillasMatch.
     */
    public function playerOne() { return $this->belongsTo(FiveQuillasEntry::class, 'player_one_entry_id'); }
    /**
     * Define la relación belongsTo con FiveQuillasEntry del modelo FiveQuillasMatch.
     */
    public function playerTwo() { return $this->belongsTo(FiveQuillasEntry::class, 'player_two_entry_id'); }
    /**
     * Define la relación belongsTo con FiveQuillasEntry del modelo FiveQuillasMatch.
     */
    public function winner() { return $this->belongsTo(FiveQuillasEntry::class, 'winner_entry_id'); }
    /**
     * Define la relación belongsTo con self del modelo FiveQuillasMatch.
     */
    public function nextMatch() { return $this->belongsTo(self::class, 'next_match_id'); }
    /**
     * Define la relación belongsTo con self del modelo FiveQuillasMatch.
     */
    public function loserNextMatch() { return $this->belongsTo(self::class, 'loser_next_match_id'); }
}
