<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modelo de persistencia TournamentRegulationAudit y sus relaciones de dominio. */
class TournamentRegulationAudit extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'tournament_id',
        'user_id',
        'operation',
        'result',
        'overridden',
        'override_reason',
        'tournament_snapshot',
        'conflicts',
        'technical_details',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'overridden' => 'boolean',
        'tournament_snapshot' => 'array',
        'conflicts' => 'array',
        'technical_details' => 'array',
    ];

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentRegulationAudit.
     */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /**
     * Define la relación belongsTo con User del modelo TournamentRegulationAudit.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
