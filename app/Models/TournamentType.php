<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de persistencia TournamentType y sus relaciones de dominio. */
class TournamentType extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'discipline_id',
        'name',
        'code',
        'participation_mode',
        'has_handicap',
        'is_official',
        'publication_logo_source',
        'publication_federation_id',
        'exclusive_during_dates',
        'affects_ranking',
        'assigns_points',
        'scoring_method',
        'scoring_rules',
        'is_active',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'is_official' => 'boolean',
        'exclusive_during_dates' => 'boolean',
        'has_handicap' => 'boolean',
        'affects_ranking' => 'boolean',
        'assigns_points' => 'boolean',
        'scoring_rules' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Define la relación belongsTo con Discipline del modelo TournamentType.
     */
    protected static function booted(): void
    {
        static::updated(function (self $type): void {
            if ($type->wasChanged('scoring_rules')) {
                app(\App\Services\TournamentScoringService::class)
                    ->synchronizeTypeAssignments($type);
            }
        });
    }

    /**
     * Define la relación belongsTo con Discipline del modelo TournamentType.
     */
    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * Define la relación hasMany con Tournament del modelo TournamentType.
     */
    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class);
    }

    /**
     * Define la relación belongsTo con Federation del modelo TournamentType.
     */
    public function publicationFederation(): BelongsTo
    {
        return $this->belongsTo(Federation::class, 'publication_federation_id');
    }

    /**
     * Indica si el tipo de torneo utiliza el esquema de etapas de cinco quillas.
     */
    public function usesFiveQuillasStages(): bool
    {
        if (! $this->relationLoaded('discipline')) {
            $this->load('discipline');
        }

        return $this->affects_ranking
            && $this->assigns_points
            && $this->discipline?->code === 'five_quillas';
    }
}
