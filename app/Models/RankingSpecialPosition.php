<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modelo de persistencia RankingSpecialPosition y sus relaciones de dominio. */
class RankingSpecialPosition extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'season',
        'champion_player_id',
        'runner_up_player_id',
    ];

    /**
     * Define la relación belongsTo con Player del modelo RankingSpecialPosition.
     */
    public function champion(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'champion_player_id');
    }

    /**
     * Define la relación belongsTo con Player del modelo RankingSpecialPosition.
     */
    public function runnerUp(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'runner_up_player_id');
    }
}