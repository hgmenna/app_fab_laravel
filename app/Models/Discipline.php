<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Modelo de persistencia Discipline y sus relaciones de dominio. */
class Discipline extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'name',
        'code',
        'short_name',
        'description',
        'scoring_rules',
        'active',
        'affiliation_mode',
        'direct_federation_id',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'scoring_rules' => 'array',
        'active' => 'boolean',
    ];

    /**
     * Define la relación belongsToMany con Player del modelo Discipline.
     */
    protected static function booted(): void
    {
        static::saving(function (Discipline $discipline): void {
            if ($discipline->affiliation_mode === 'direct' && ! $discipline->direct_federation_id) {
                throw ValidationException::withMessages([
                    'direct_federation_id' => 'Seleccioná la federación para la afiliación directa.',
                ]);
            }

            if ($discipline->affiliation_mode !== 'direct') {
                $discipline->direct_federation_id = null;
            }
        });
    }

    /**
     * Define la relación belongsToMany con Player del modelo Discipline.
     */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'player_discipline')
            ->withPivot('enabled_to_compete')
            ->withTimestamps();
    }

    /**
     * Define la relación hasMany con TournamentType del modelo Discipline.
     */
    public function tournamentTypes(): HasMany
    {
        return $this->hasMany(TournamentType::class);
    }

    /**
     * Define la relación hasMany con Tournament del modelo Discipline.
     */
    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class);
    }

    /**
     * Define la relación hasOne con TournamentRegulationSetting del modelo Discipline.
     */
    public function tournamentRegulationSetting()
    {
        return $this->hasOne(TournamentRegulationSetting::class);
    }

    /**
     * Define la relación hasMany con Membership del modelo Discipline.
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Define la relación hasMany con Category del modelo Discipline.
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * Define la relación hasMany con DisciplineModality del modelo Discipline.
     */
    public function modalities(): HasMany
    {
        return $this->hasMany(DisciplineModality::class);
    }

    /**
     * Define la relación hasMany con Player del modelo Discipline.
     */
    public function primaryPlayers(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    /**
     * Define la relación belongsTo con Federation del modelo Discipline.
     */
    public function directFederation()
    {
        return $this->belongsTo(Federation::class, 'direct_federation_id');
    }

    /**
     * Resuelve la federación aplicable a un club dentro de la disciplina.
     */
    public function federationForClub(?Club $club): ?Federation
    {
        if ($this->affiliation_mode === 'direct') {
            return $this->directFederation;
        }

        return $club?->city?->state?->federation;
    }

    /**
     * Indica si la disciplina admite afiliados sin club según su configuración.
     */
    public function allowsIndependentAffiliates(): bool
    {
        return collect([$this->code, $this->short_name, $this->name])
            ->filter()
            ->contains(fn (string $value): bool => mb_strtolower(trim($value)) === 'pool');
    }
}
