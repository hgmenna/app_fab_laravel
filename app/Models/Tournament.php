<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tournament extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Tournament $tournament): void {
            if (\Illuminate\Support\Facades\Auth::id()) {
                $tournament->created_by = \Illuminate\Support\Facades\Auth::id();
            }
        });
        static::saving(function (Tournament $tournament): void {
            $type = $tournament->tournament_type_id
                ? TournamentType::query()->with('discipline')->find($tournament->tournament_type_id)
                : null;

            if (! $type?->usesFiveQuillasStages()) {
                $tournament->stage_number = null;
            }
        });
    }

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

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'registration_open_at' => 'datetime',
        'registration_close_at' => 'datetime',
        'registration_enabled' => 'boolean',
        'registration_selects_slot' => 'boolean',
        'regulatory_override' => 'boolean',
        'regulatory_override_at' => 'datetime',
        'manual_route_checks' => 'array',
        'scoring_rules' => 'array',
        'categories' => 'array',
        'is_payment_enabled' => 'boolean',
    ];

    public function registrationSelectsSlot(): bool
    {
        return $this->registration_selects_slot ?? true;
    }

    public function registrationDefaultStatus(?User $user): string
    {
        return ! $this->is_payment_enabled && $user && ($user->hasRole('super-admin')
            || ($this->created_by && (int) $this->created_by === (int) $user->getKey()))
            ? 'aprobado' : 'pendiente';
    }

    public function discipline()
    {
        return $this->belongsTo(Discipline::class);
    }

    public function type()
    {
        return $this->belongsTo(TournamentType::class, 'tournament_type_id');
    }

    public function federation()
    {
        return $this->belongsTo(Federation::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function registrations()
    {
        return $this->hasMany(TournamentRegistration::class);
    }

    public function slots()
    {
        return $this->hasMany(TournamentSlot::class);
    }

    public function categoryPrices()
    {
        return $this->hasMany(TournamentCategoryPrice::class);
    }

    public function tournamentModalities()
    {
        return $this->hasMany(TournamentModality::class);
    }

    public function venue()
    {
        return $this->belongsTo(Club::class, 'venue_id');
    }

    public function organizerClub(): BelongsTo
    {
        return $this->belongsTo(Club::class, 'organizer_club_id');
    }

    public function contacts()
    {
        return $this->hasMany(TournamentContact::class)->orderBy('sort_order');
    }

    public function fiveQuillasCompetition(): HasOne
    {
        return $this->hasOne(FiveQuillasCompetition::class);
    }

    public function teamCompetitions(): HasManyThrough
    {
        return $this->hasManyThrough(TeamCompetition::class, TournamentModality::class);
    }

    public function publishedCompetition(): FiveQuillasCompetition|TeamCompetition|null
    {
        return $this->fiveQuillasCompetition?->is_public
            ? $this->fiveQuillasCompetition : $this->teamCompetitions->first(fn ($competition) => $competition->is_public);
    }

    public function externalVenueState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'external_venue_state_id');
    }

    public function hasAssignedVenue(): bool
    {
        return $this->venue_type === 'external'
            ? filled($this->external_venue_name)
            : $this->venue_type === 'club' && filled($this->venue_id);
    }

    public function venueName(): string
    {
        return $this->venue_type === 'external'
            ? (string) ($this->external_venue_name ?: 'SIN ASIGNAR')
            : (string) ($this->venue?->name ?: 'SIN ASIGNAR');
    }

    public function venueStateId(): ?int
    {
        return $this->venue_type === 'external'
            ? $this->external_venue_state_id
            : $this->venue?->city?->state_id;
    }

    public function venueStateName(): ?string
    {
        return $this->venue_type === 'external'
            ? $this->externalVenueState?->name
            : $this->venue?->city?->state?->name;
    }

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

    public function regulationAudits()
    {
        return $this->hasMany(TournamentRegulationAudit::class);
    }

    public function latestSuccessfulRegulationAudit(): HasOne
    {
        return $this->hasOne(TournamentRegulationAudit::class)
            ->whereIn('result', ['approved', 'overridden'])
            ->latestOfMany();
    }

    public function regulatoryOverrideUser()
    {
        return $this->belongsTo(User::class, 'regulatory_override_by');
    }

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

    public function scopeAvailableForRegistration($query)
    {
        return $query
            ->where('registration_enabled', true)
            ->whereDate('registration_open_at', '<=', today(config('cliente.zona_horaria')))
            ->whereDate('registration_close_at', '>=', today(config('cliente.zona_horaria')))
            ->where('start_date', '>', now());
    }

    public function isRegistrationOpen(): bool
    {
        if (! $this->registration_enabled || ! $this->registration_open_at || ! $this->registration_close_at) {
            return false;
        }

        $today = now(config('cliente.zona_horaria'))->toDateString();

        return $this->registration_open_at->toDateString() <= $today
            && $this->registration_close_at->toDateString() >= $today;
    }

    public function player()
    {
        return $this->belongsTo(Player::class);
    }
}
