<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Modelo de persistencia Tournament y sus relaciones de dominio. */
class Tournament extends Model
{
    use HasFactory;

    /**
     * Registra los eventos del modelo que mantienen sus datos derivados y restricciones al persistir cambios.
     */
    protected static function booted(): void
    {
        static::creating(function (Tournament $tournament): void {
            if (\Illuminate\Support\Facades\Auth::id()) {
                $tournament->created_by = \Illuminate\Support\Facades\Auth::id();
            }
        });
        static::saving(function (Tournament $tournament): void {
            if ($tournament->registration_capacity !== null && $tournament->registration_capacity < 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'registration_capacity' => 'El cupo debe ser mayor que cero o quedar vacío para inscripciones ilimitadas.',
                ]);
            }
            $type = $tournament->tournament_type_id
                ? TournamentType::query()->with('discipline')->find($tournament->tournament_type_id)
                : null;

            if (! $type?->usesFiveQuillasStages()) {
                $tournament->stage_number = null;
            }
        });
    }

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'name',
        'flyer_path',
        'discipline_id',
        'tournament_type_id',
        'federation_id',
        'category_id',
        'start_date',
        'end_date',
        'status',
        'regulatory_override',
        'regulatory_override_reason',
        'regulatory_override_by',
        'regulatory_override_at',
        'manual_route_checks',
        'scoring_rules',
        'registration_open_at',
        'registration_close_at',
        'registration_enabled',
        'registration_selects_slot',
        'registration_capacity',
        'entry_fee',
        'venue_id',
        'organizer_club_id',
        'venue_type',
        'external_venue_name',
        'external_venue_address',
        'external_venue_city',
        'external_venue_state_id',
        'non_official_logo_source',
        'notes',
        'categories',
        'is_payment_enabled',
        'is_active',
        'stage_number',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'registration_open_at' => 'datetime',
        'registration_close_at' => 'datetime',
        'registration_enabled' => 'boolean',
        'registration_selects_slot' => 'boolean',
        'registration_capacity' => 'integer',
        'regulatory_override' => 'boolean',
        'regulatory_override_at' => 'datetime',
        'manual_route_checks' => 'array',
        'scoring_rules' => 'array',
        'categories' => 'array',
        'is_payment_enabled' => 'boolean',
    ];

    /**
     * Indica si se elige un turno al inscribirse o se asignan horarios posteriormente desde las zonas.
     */
    public function registrationSelectsSlot(): bool
    {
        return $this->registration_selects_slot ?? true;
    }

    /**
     * Consulta el estado inicial compartido: aprobado sin pago y con plaza; pendiente en los demás casos.
     * El usuario se conserva en la firma por compatibilidad; la excepción de cupo se autoriza al guardar.
     */
    public function registrationDefaultStatus(?User $user): string
    {
        return app(\App\Services\TournamentRegistrationCapacity::class)->defaultStatus($this);
    }

    /**
     * Define la relación belongsTo con Discipline del modelo Tournament.
     */
    public function discipline()
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * Define la relación belongsTo con TournamentType del modelo Tournament.
     */
    public function type()
    {
        return $this->belongsTo(TournamentType::class, 'tournament_type_id');
    }

    /**
     * Define la relación belongsTo con Federation del modelo Tournament.
     */
    public function federation()
    {
        return $this->belongsTo(Federation::class);
    }

    /**
     * Define la relación belongsTo con Category del modelo Tournament.
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Define la relación hasMany con TournamentRegistration del modelo Tournament.
     */
    public function registrations()
    {
        return $this->hasMany(TournamentRegistration::class);
    }

    /**
     * Define la relación hasMany con TournamentSlot del modelo Tournament.
     */
    public function slots()
    {
        return $this->hasMany(TournamentSlot::class);
    }

    /**
     * Define la relación hasMany con TournamentCategoryPrice del modelo Tournament.
     */
    public function categoryPrices()
    {
        return $this->hasMany(TournamentCategoryPrice::class);
    }

    /**
     * Define la relación hasMany con TournamentModality del modelo Tournament.
     */
    public function tournamentModalities()
    {
        return $this->hasMany(TournamentModality::class);
    }

    /**
     * Define la relación belongsTo con Club del modelo Tournament.
     */
    public function venue()
    {
        return $this->belongsTo(Club::class, 'venue_id');
    }

    /**
     * Define la relación belongsTo con Club del modelo Tournament.
     */
    public function organizerClub(): BelongsTo
    {
        return $this->belongsTo(Club::class, 'organizer_club_id');
    }

    /**
     * Define la relación hasMany con TournamentContact del modelo Tournament.
     */
    public function contacts()
    {
        return $this->hasMany(TournamentContact::class)->orderBy('sort_order');
    }

    /**
     * Define la relación hasOne con FiveQuillasCompetition del modelo Tournament.
     */
    public function fiveQuillasCompetition(): HasOne
    {
        return $this->hasOne(FiveQuillasCompetition::class);
    }

    /**
     * Define la relación hasManyThrough con TeamCompetition del modelo Tournament.
     */
    public function teamCompetitions(): HasManyThrough
    {
        return $this->hasManyThrough(TeamCompetition::class, TournamentModality::class);
    }

    /**
     * Define la relación belongsTo con State del modelo Tournament.
     */
    public function publishedCompetition(): FiveQuillasCompetition|TeamCompetition|null
    {
        return $this->fiveQuillasCompetition?->is_public
            ? $this->fiveQuillasCompetition : $this->teamCompetitions->first(fn ($competition) => $competition->is_public);
    }

    /**
     * Define la relación belongsTo con State del modelo Tournament.
     */
    public function externalVenueState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'external_venue_state_id');
    }

    /**
     * Comprueba si el torneo tiene una sede de club o una sede externa válida.
     */
    public function hasAssignedVenue(): bool
    {
        return $this->venue_type === 'external'
            ? filled($this->external_venue_name)
            : $this->venue_type === 'club' && filled($this->venue_id);
    }

    /**
     * Resuelve el nombre público de la sede asignada al torneo.
     */
    public function venueName(): string
    {
        return $this->venue_type === 'external'
            ? (string) ($this->external_venue_name ?: 'SIN ASIGNAR')
            : (string) ($this->venue?->name ?: 'SIN ASIGNAR');
    }

    /**
     * Obtiene la provincia de la sede para comprobaciones y filtros reglamentarios.
     */
    public function venueStateId(): ?int
    {
        return $this->venue_type === 'external'
            ? $this->external_venue_state_id
            : $this->venue?->city?->state_id;
    }

    /**
     * Obtiene el nombre de provincia de la sede para su presentación.
     */
    public function venueStateName(): ?string
    {
        return $this->venue_type === 'external'
            ? $this->externalVenueState?->name
            : $this->venue?->city?->state?->name;
    }

    /**
     * Resuelve el domicilio de la sede de club o de la sede externa del torneo.
     */
    public function venueAddress(): string
    {
        $this->loadMissing(['venue.city.state.country', 'externalVenueState.country']);

        if ($this->venue_type === 'external') {
            return implode(', ', array_filter([
                trim((string) $this->external_venue_address),
                trim((string) $this->external_venue_city),
                $this->externalVenueState?->name,
                $this->externalVenueState?->country?->name ?: config('cliente.pais_nombre'),
            ]));
        }

        return implode(', ', array_filter([
            trim((string) $this->venue?->address),
            $this->venue?->city?->name,
            $this->venue?->city?->state?->name,
            $this->venue?->city?->state?->country?->name ?: config('cliente.pais_nombre'),
        ]));
    }

    /**
     * Define la relación hasMany con TournamentRegulationAudit del modelo Tournament.
     */
    public function hasCompleteVenueAddress(): bool
    {
        return $this->venue_type === 'external'
            ? trim((string) $this->external_venue_address) !== ''
                && trim((string) $this->external_venue_city) !== ''
                && filled($this->external_venue_state_id)
            : trim((string) $this->venue?->address) !== ''
                && trim((string) $this->venue?->city?->name) !== ''
                && trim((string) $this->venue?->city?->state?->name) !== '';
    }

    /**
     * Define la relación hasMany con TournamentRegulationAudit del modelo Tournament.
     */
    public function regulationAudits()
    {
        return $this->hasMany(TournamentRegulationAudit::class);
    }

    /**
     * Define la relación hasOne con TournamentRegulationAudit del modelo Tournament.
     */
    public function latestSuccessfulRegulationAudit(): HasOne
    {
        return $this->hasOne(TournamentRegulationAudit::class)
            ->whereIn('result', ['approved', 'overridden'])
            ->latestOfMany();
    }

    /**
     * Define la relación belongsTo con User del modelo Tournament.
     */
    public function regulatoryOverrideUser()
    {
        return $this->belongsTo(User::class, 'regulatory_override_by');
    }

    /**
     * Resuelve el logo que debe identificar la publicación del torneo.
     */
    public function publicationLogoPath(): ?string
    {
        $this->loadMissing([
            'type.publicationFederation',
            'venue.city.state.federation',
            'externalVenueState.federation',
        ]);

        $venueFederationLogo = $this->venue_type === 'external'
            ? $this->externalVenueState?->federation?->logo_path
            : $this->venue?->city?->state?->federation?->logo_path;

        if (! $this->type?->is_official) {
            return match ($this->non_official_logo_source ?: 'venue_federation') {
                'venue_club' => $this->venue?->logo_path ?: $venueFederationLogo,
                default => $venueFederationLogo,
            };
        }

        return match ($this->type->publication_logo_source) {
            'national_federation' => $this->type->publicationFederation?->logo_path,
            'venue_federation' => $venueFederationLogo,
            default => null,
        };
    }

    /**
     * Resuelve el nombre de la organización que debe identificar la publicación del torneo.
     */
    public function publicationOrganizationName(): string
    {
        $this->loadMissing([
            'type.publicationFederation',
            'venue.city.state.federation',
            'externalVenueState.federation',
        ]);

        $venueFederation = $this->venue_type === 'external'
            ? $this->externalVenueState?->federation
            : $this->venue?->city?->state?->federation;

        if (! $this->type?->is_official) {
            if ($this->non_official_logo_source === 'venue_club' && $this->venue?->logo_path) {
                return $this->venue->name;
            }

            return $venueFederation?->name ?: 'Organización del torneo';
        }

        return match ($this->type->publication_logo_source) {
            'national_federation' => $this->type->publicationFederation?->name ?: 'Organización del torneo',
            'venue_federation' => $venueFederation?->name ?: 'Organización del torneo',
            default => 'Organización del torneo',
        };
    }

    /**
     * Determina el estado visible del torneo en el calendario público.
     */
    public function calendarStatus(?\Carbon\CarbonInterface $reference = null): string
    {
        // Las fechas del calendario son días civiles, no instantes UTC.
        $today = ($reference ?? today(config('cliente.zona_horaria')))->toDateString();
        $start = $this->start_date?->toDateString();
        $end = ($this->end_date ?? $this->start_date)?->toDateString();

        if ($end && $end < $today) {
            return 'Finalizado';
        }

        return $start && $start > $today ? 'Próximo' : 'En curso';
    }

    /**
     * Define la relación belongsTo con Player del modelo Tournament.
     */
    public function scopeAvailableForRegistration($query)
    {
        return $query
            ->where('registration_enabled', true)
            ->whereDate('registration_open_at', '<=', today(config('cliente.zona_horaria')))
            ->whereDate('registration_close_at', '>=', today(config('cliente.zona_horaria')))
            ->where('start_date', '>', now());
    }

    /**
     * Define la relación belongsTo con Player del modelo Tournament.
     */
    public function isRegistrationOpen(): bool
    {
        if (! $this->registration_enabled || ! $this->registration_open_at || ! $this->registration_close_at) {
            return false;
        }

        $today = now(config('cliente.zona_horaria'))->toDateString();

        return $this->registration_open_at->toDateString() <= $today
            && $this->registration_close_at->toDateString() >= $today;
    }

    /**
     * Define la relación belongsTo con Player del modelo Tournament.
     */
    public function player()
    {
        return $this->belongsTo(Player::class);
    }
}
