<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Modelo de persistencia Player y sus relaciones de dominio. */
class Player extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'first_name',
        'last_name',
        'document_number',
        'document_type',
        'nationality',
        'birth_date',
        'gender',
        'email',
        'phone',
        'photo_path',
        'club_id',
        'discipline_id',
        'category_id',
        'is_active',
        'is_enabled_to_compete',
        'notes',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'birth_date' => 'date',
        'is_active' => 'boolean',
        'is_enabled_to_compete' => 'boolean',
    ];

    /**
     * Registra los eventos del modelo que mantienen sus datos derivados y restricciones al persistir cambios.
     */
    protected static function booted(): void
    {
        static::saving(function (Player $player): void {
            if (! $player->discipline_id || ! $player->category_id) {
                return;
            }

            $categoryMatchesDiscipline = Category::query()
                ->whereKey($player->category_id)
                ->where('discipline_id', $player->discipline_id)
                ->exists();

            if (! $categoryMatchesDiscipline) {
                throw ValidationException::withMessages([
                    'category_id' => 'La categoría seleccionada no pertenece a la disciplina del jugador.',
                ]);
            }
        });
    }

    /**
     * Limita la consulta de jugadores a las federaciones de afiliación indicadas.
     */
    public function scopeInAffiliationFederations(Builder $query, array $federationIds): Builder
    {
        if ($federationIds === []) {
            return $query;
        }

        return $query->where(function (Builder $affiliations) use ($federationIds): void {
            $affiliations
                ->whereHas('discipline', fn (Builder $disciplines) => $disciplines
                    ->where('affiliation_mode', 'direct')
                    ->whereIn('direct_federation_id', $federationIds))
                ->orWhere(function (Builder $provincial) use ($federationIds): void {
                    $provincial
                        ->whereHas('discipline', fn (Builder $disciplines) => $disciplines
                            ->where('affiliation_mode', 'provincial'))
                        ->whereHas('club.city.state', fn (Builder $state) => $state
                            ->whereIn('federation_id', $federationIds));
                });
        });
    }

    /**
     * Define la relación belongsTo con Club del modelo Player.
     */
    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * Define la relación belongsTo con Category del modelo Player.
     */
    public function photoUrl(): ?string
    {
        return filled($this->photo_path) ? Storage::disk('public_path')->url($this->photo_path) : null;
    }

    /**
     * Define la relación belongsTo con Category del modelo Player.
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Define la relación belongsTo con Discipline del modelo Player.
     */
    public function discipline()
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * Define la relación hasMany con TournamentRegistration del modelo Player.
     */
    public function registrations()
    {
        return $this->hasMany(TournamentRegistration::class);
    }

    /**
     * Define la relación hasMany con TournamentRegistration del modelo Player.
     */
    public function partnerRegistrations()
    {
        return $this->hasMany(TournamentRegistration::class, 'partner_player_id');
    }

    /**
     * Define la relación hasMany con TournamentRegistrationParticipant del modelo Player.
     */
    public function tournamentRegistrationParticipations()
    {
        return $this->hasMany(TournamentRegistrationParticipant::class);
    }

    /**
     * Define la relación belongsToMany con Discipline del modelo Player.
     */
    public function disciplines()
    {
        return $this->belongsToMany(Discipline::class, 'player_discipline')
            ->withPivot('enabled_to_compete')
            ->withTimestamps();
    }

    /**
     * Define la relación hasMany con PlayerMembership del modelo Player.
     */
    public function affiliationLabel(): string
    {
        $this->loadMissing([
            'discipline.directFederation',
            'club.city.state.federation',
        ]);

        if (! $this->discipline) {
            return 'Sin disciplina';
        }

        $federation = $this->discipline->federationForClub($this->club);
        $disciplineName = $this->discipline->short_name ?: $this->discipline->name;
        $federationName = $federation?->short_name ?: $federation?->name;

        return $disciplineName.': '.($federationName ?: 'Sin federación');
    }

    /**
     * Define la relación hasMany con PlayerMembership del modelo Player.
     */
    public function memberships()
    {
        return $this->hasMany(PlayerMembership::class);
    }

    /**
     * Define la relación morphMany con Payment del modelo Player.
     */
    public function payments()
    {
        return $this->morphMany(Payment::class, 'payer');
    }

    /**
     * Define la relación hasMany con RankingHistory del modelo Player.
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->last_name}, {$this->first_name}";
    }

    /**
     * Define la relación hasMany con RankingHistory del modelo Player.
     */
    public function rankingHistories()
    {
        return $this->hasMany(RankingHistory::class);
    }

    /**
     * Define la relación hasMany con PlayerCategoryHistory del modelo Player.
     */
    public function categoryHistories()
    {
        return $this->hasMany(PlayerCategoryHistory::class);
    }

    /**
     * Define la relación hasMany con PlayerCategoryPromotion del modelo Player.
     */
    public function categoryPromotions()
    {
        return $this->hasMany(PlayerCategoryPromotion::class);
    }
}
