<?php

namespace App\Models;

use App\Services\TournamentScoringService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Modelo de persistencia TournamentRegistration y sus relaciones de dominio. */
class TournamentRegistration extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'tournament_id',
        'tournament_modality_id',
        'tournament_slot_id',
        'player_id',
        'partner_player_id',
        'player_ids',
        'team_name',
        'reserve_player_ids',
        'status',
        'price',
        'payment_status',
        'checked_in',
        'source',
        'notes',
        'tournament_instance_id',
        'result_code',
        'result_description',
        'result_instance_value',
        'payment_file',
        'points',
        'penalty_points',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'tournament_slot_id' => 'integer',
        'price' => 'decimal:2',
        'is_waitlisted' => 'boolean',
        'checked_in' => 'boolean',
        'result_instance_value' => 'integer',
        'player_ids' => 'array',
        'reserve_player_ids' => 'array',
    ];

    /** Serializa las altas y modificaciones de la web y la app antes de validar cupos y duplicados. */
    public function save(array $options = [])
    {
        return $this->getConnection()->transaction(function () use ($options) {
            if ($this->tournament_id) {
                Tournament::query()->whereKey($this->tournament_id)->lockForUpdate()->first(['id']);
            }

            return parent::save($options);
        });
    }

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentRegistration.
     */
    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    /** Comprueba el cupo actual bajo el bloqueo del torneo, tanto al crear como al cambiar de horario o estado. */
    private static function validateSlotCapacity(self $registration): void
    {
        if (! $registration->tournament_slot_id) return;
        $slot = TournamentSlot::query()->where('tournament_id', $registration->tournament_id)
            ->where('tournament_modality_id', $registration->tournament_modality_id)->find($registration->tournament_slot_id);
        if (! $slot) {
            throw ValidationException::withMessages(['tournament_slot_id' => 'El horario seleccionado no pertenece a la modalidad elegida.']);
        }
        if ($slot->max_players !== null && ! in_array($registration->status, ['denegado', 'rechazado'], true)) {
            $occupied = $slot->registrations()->whereNotIn('status', ['denegado', 'rechazado'])
                ->when($registration->exists, fn($query) => $query->whereKeyNot($registration->getKey()))->count();
            if ($occupied + 1 > $slot->max_players) {
                throw ValidationException::withMessages(['tournament_slot_id' => 'El horario no tiene lugares suficientes para esta inscripción.']);
            }
        }
    }

    /**
     * Define la relación morphMany con BankTransferOrderItem del modelo TournamentRegistration.
     */
    public function bankTransferOrderItems()
    {
        return $this->morphMany(BankTransferOrderItem::class, 'payable');
    }

    /**
     * Define la relación belongsTo con TournamentModality del modelo TournamentRegistration.
     */
    public function tournamentModality()
    {
        return $this->belongsTo(TournamentModality::class);
    }

    /**
     * Define la relación hasMany con TournamentRegistrationParticipant del modelo TournamentRegistration.
     */
    public function participants()
    {
        return $this->hasMany(TournamentRegistrationParticipant::class)->orderBy('position');
    }

    /**
     * Obtiene los identificadores de integrantes que participan en la inscripción.
     */
    public function participantIds(): array
    {
        if ($this->relationLoaded('participants')) {
            $ids = $this->participants->pluck('player_id')->map(fn ($id) => (int) $id)->all();

            if ($ids !== []) {
                return $ids;
            }
        } elseif ($this->exists) {
            $ids = $this->participants()->pluck('player_id')->map(fn ($id) => (int) $id)->all();

            if ($ids !== []) {
                return $ids;
            }
        }

        return collect($this->player_ids ?? [$this->player_id, $this->partner_player_id])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Construye los nombres de los integrantes para presentar la inscripción.
     */
    public function getParticipantNamesAttribute(): string
    {
        $participants = $this->relationLoaded('participants')
            ? $this->participants
            : ($this->exists ? $this->participants()->with('player')->get() : collect());

        $names = $participants
            ->map(fn (TournamentRegistrationParticipant $participant): ?string => $participant->player?->full_name)
            ->filter()
            ->implode(' / ');

        if ($names !== '') {
            return $names;
        }

        return collect([$this->player, $this->partner])
            ->filter()
            ->map(fn (Player $player): string => $player->full_name)
            ->implode(' / ');
    }

    /**
     * Define la relación belongsTo con TournamentSlot del modelo TournamentRegistration.
     */
    public function getCompetitionNameAttribute(): string
    {
        return filled($this->team_name) ? trim($this->team_name) : $this->participant_names;
    }

    /**
     * Define la relación belongsTo con TournamentSlot del modelo TournamentRegistration.
     */
    public function competitionCategories(): array
    {
        $players = $this->participants->pluck('player')->filter();
        if ((int) $this->tournamentModality?->modality?->players_per_registration === 4) {
            return app(\App\Services\RegistrationPlayerCategory::class)->codes($players)->all();
        }
        return $players->mapWithKeys(fn ($player) => [$player->id => $player->category?->name ?? 'Sin categoría'])->all();
    }

    /**
     * Define la relación belongsTo con TournamentSlot del modelo TournamentRegistration.
     */
    public function slot()
    {
        return $this->belongsTo(TournamentSlot::class, 'tournament_slot_id');
    }

    /**
     * Define la relación belongsTo con Player del modelo TournamentRegistration.
     */
    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * Define la relación belongsTo con Player del modelo TournamentRegistration.
     */
    public function partner()
    {
        return $this->belongsTo(Player::class, 'partner_player_id');
    }

    /**
     * Define la relación belongsTo con TournamentInstance del modelo TournamentRegistration.
     */
    public function tournamentInstance()
    {
        return $this->belongsTo(TournamentInstance::class, 'tournament_instance_id');
    }

    /**
     * Obtiene el puntaje de rendimiento asociado al resultado deportivo de la inscripción.
     */
    protected function performanceScore(): Attribute
    {
        return Attribute::get(fn (): array => app(TournamentScoringService::class)->performanceScore($this))
            ->shouldCache();
    }

    /**
     * Registra los eventos del modelo que mantienen sus datos derivados y restricciones al persistir cambios.
     */
    protected static function booted()
    {
        static::saving(function (TournamentRegistration $registration) {
            // Toda vía de alta o cambio de estado comparte la política bajo el bloqueo de save().
            if (! $registration->exists || $registration->isDirty(['tournament_id', 'status', 'payment_status'])) {
                app(\App\Services\TournamentRegistrationCapacity::class)->apply($registration, \Illuminate\Support\Facades\Auth::user());
            }
            if ((! $registration->exists || $registration->isDirty(['tournament_modality_id', 'team_name']))
                && ! $registration->tournament_modality_id && $registration->tournament_id) {
                $ids = TournamentModality::query()->where('tournament_id', $registration->tournament_id)->limit(2)->pluck('id');
                if ($ids->count() === 1) $registration->tournament_modality_id = $ids->first();
            }
            if (! $registration->exists || $registration->isDirty(['tournament_modality_id', 'team_name'])) {
                $size = TournamentModality::query()->with('modality')->find($registration->tournament_modality_id)?->modality?->players_per_registration;
                if ((int) $size === 4) {
                    $name = trim((string) $registration->team_name);
                    if ($name === '' || mb_strlen($name) > 255) {
                        throw ValidationException::withMessages(['team_name' => 'Ingresá un nombre de equipo de hasta 255 caracteres.']);
                    }
                    $registration->team_name = $name;
                } elseif ($registration->team_name !== null) {
                    $registration->team_name = null;
                }
            }
            if ($registration->exists && ! $registration->isDirty([
                'tournament_id',
                'tournament_modality_id',
                'player_ids',
                'player_id',
                'partner_player_id',
                'reserve_player_ids',
            ])) {
                // Un cambio de horario/estado revalida cupos, sin volver a evaluar la elegibilidad histórica del jugador.
                if ($registration->isDirty(['tournament_slot_id', 'status'])) {
                    static::validateSlotCapacity($registration);
                }
                return;
            }

            $playerIds = collect($registration->player_ids ?? [$registration->player_id, $registration->partner_player_id])
                ->filter()->map(fn ($id) => (int) $id)->unique()->values();
            $registration->player_ids = $playerIds->all();
            $registration->player_id = $playerIds->get(0);
            $registration->partner_player_id = $playerIds->get(1);

            $tournament = Tournament::query()
                ->with('type')
                ->find($registration->tournament_id);

            if (! $tournament) {
                throw ValidationException::withMessages([
                    'tournament_id' => 'El torneo seleccionado no existe.',
                ]);
            }

            if (! $registration->exists && ! $tournament->registrationSelectsSlot() && $registration->tournament_slot_id) {
                throw ValidationException::withMessages(['tournament_slot_id' => 'Este torneo asigna horarios desde las zonas definitivas.']);
            }
            if (! $registration->exists && blank($registration->status)) {
                $registration->status = $tournament->registrationDefaultStatus(\Illuminate\Support\Facades\Auth::user());
            }

            if ($registration->status === 'aprobado'
                && $tournament->is_payment_enabled
                && $registration->payment_status !== 'paid') {
                throw ValidationException::withMessages([
                    'status' => 'No se puede aprobar la inscripción hasta que Tesorería acredite la transferencia.',
                ]);
            }

            if (! $registration->tournament_modality_id) {
                $modalityIds = $tournament->tournamentModalities()->limit(2)->pluck('id');

                if ($modalityIds->count() === 1) {
                    $registration->tournament_modality_id = $modalityIds->first();
                }
            }

            $configuration = TournamentModality::query()->with('modality')
                ->where('tournament_id', $tournament->id)->find($registration->tournament_modality_id);
            if (! $configuration) {
                throw ValidationException::withMessages([
                    'tournament_modality_id' => 'Seleccioná una modalidad habilitada para el torneo.',
                ]);
            }
            $requiredPlayers = (int) $configuration->modality->players_per_registration;
            if ($playerIds->count() !== $requiredPlayers) {
                throw ValidationException::withMessages([
                    'player_ids' => "La modalidad requiere exactamente {$requiredPlayers} integrante(s).",
                ]);
            }

            static::validateSlotCapacity($registration);

            $reserves = collect($registration->reserve_player_ids ?? [])->map(fn ($id): int => (int) $id)->values();
            if ($requiredPlayers === 4) $registration->reserve_player_ids = $reserves->all();
            if ($reserves->duplicates()->isNotEmpty() || $reserves->intersect($playerIds)->isNotEmpty()
                || ($requiredPlayers !== 4 && $reserves->isNotEmpty())) {
                throw ValidationException::withMessages(['reserve_player_ids' => 'Los suplentes deben ser distintos de los cuatro titulares y exclusivos de modalidades de equipos.']);
            }
            $players = $playerIds->mapWithKeys(fn (int $id, int $index) => ["player_ids.{$index}" => $id])
                ->merge($reserves->mapWithKeys(fn (int $id, int $index) => ["reserve_player_ids.{$index}" => $id]));

            foreach ($players as $field => $playerId) {
                $player = Player::find($playerId);

                if (! $player) {
                    throw ValidationException::withMessages([
                        $field => 'El jugador seleccionado no existe.',
                    ]);
                }

                /*
                * 1) El jugador debe estar habilitado para competir.
                */
                if (! $player->is_enabled_to_compete) {
                    throw ValidationException::withMessages([
                        $field => 'Este jugador no está habilitado para competir.',
                    ]);
                }

                /*
                * 2) Categorías habilitadas para este torneo.
                */
                $enabledCategoryIds = collect($configuration->categories ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->filter()
                    ->values();

                if ($enabledCategoryIds->isEmpty()) {
                    throw ValidationException::withMessages([
                        'player_ids' => 'La modalidad no tiene categorías habilitadas.',
                    ]);
                }

                $enabledCategories = Category::query()
                    ->whereIn('id', $enabledCategoryIds)
                    ->get(['id', 'code']);

                /*
                * Master y Nacional se verifican contra el Ranking General vigente.
                */
                $rankingCodes = $enabledCategories
                    ->whereIn('code', ['M', 'N'])
                    ->pluck('code')
                    ->values();

                /*
                * Las demás categorías se verifican contra la categoría
                * permanente del jugador.
                */
                $permanentCategoryIds = $enabledCategories
                    ->whereNotIn('code', ['M', 'N'])
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values();

                $validByPermanentCategory = $permanentCategoryIds
                    ->contains((int) $player->category_id);

                $validByRanking = false;

                if ($rankingCodes->isNotEmpty()) {
                    $validByRanking = GeneralRanking::query()
                        ->where('player_id', $player->id)
                        ->whereIn('category', $rankingCodes)
                        ->exists();
                }

                if ($requiredPlayers === 4) {
                    $code = app(\App\Services\RegistrationPlayerCategory::class)->codes([$player])->get($player->id);
                    $validByRanking = $enabledCategories->contains(fn ($category) => strtoupper(trim($category->code)) === $code);
                    $validByPermanentCategory = false;
                }

                if (! $validByPermanentCategory && ! $validByRanking) {
                    throw ValidationException::withMessages([
                        $field => 'El jugador no pertenece a una categoría habilitada para este torneo.',
                    ]);
                }

                /*
                * 3) Evitar que un jugador se inscriba dos veces
                * en el mismo torneo.
                */
                $exists = self::query()
                    ->where('tournament_id', $registration->tournament_id)
                    ->where('tournament_modality_id', $registration->tournament_modality_id)
                    ->where(function ($query) use ($playerId, $requiredPlayers): void {
                        $query->whereHas('participants', fn ($query) => $query->where('player_id', $playerId));
                        if ($requiredPlayers === 4) $query->orWhereJsonContains('reserve_player_ids', $playerId);
                    })
                    ->when(
                        $registration->exists,
                        fn ($query) => $query->whereKeyNot($registration->getKey())
                    )
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages([
                        $field => 'Este jugador ya está inscripto en esta modalidad del torneo.',
                    ]);
                }
            }
        });

        static::saved(function (TournamentRegistration $registration): void {
            if (! $registration->wasRecentlyCreated && ! $registration->wasChanged([
                'tournament_id',
                'tournament_modality_id',
                'player_ids',
                'player_id',
                'partner_player_id',
            ])) {
                return;
            }

            $registration->participants()->delete();
            foreach ($registration->player_ids ?? [] as $index => $playerId) {
                $registration->participants()->create(['player_id' => $playerId, 'position' => $index + 1]);
            }

            if ($registration->wasRecentlyCreated) {
                app(\App\Services\BankTransferService::class)->createTournamentRegistrationOrder($registration->fresh());
            }
        });

        static::deleting(function (TournamentRegistration $registration): void {
            if (\Illuminate\Support\Facades\Schema::hasTable('three_cushion_stage_results')) {
                $registration->threeCushionStageResult?->delete();
            }
        });

        static::deleted(function (TournamentRegistration $registration): void {
            $items = $registration->bankTransferOrderItems()
                ->with('order')
                ->get();

            foreach ($items as $item) {
                $order = $item->order;
                $item->delete();

                if (! $order) {
                    continue;
                }

                $remainingAmount = (float) $order->items()->sum('amount');

                if ($remainingAmount <= 0) {
                    if (filled($order->receipt_path)) {
                        \Illuminate\Support\Facades\Storage::disk('public_path')->delete($order->receipt_path);
                    }

                    $order->delete();

                    continue;
                }

                $order->update(['amount' => $remainingAmount]);
            }
        });
    }

    /**
     * Calcula los puntos de la inscripción mediante la configuración deportiva aplicable al torneo.
     */
    public function calculatePoints(): float
    {
        $this->loadMissing([
            'tournament.type',
            'tournamentInstance',
        ]);

        $tournament = $this->tournament;
        $instance = $this->tournamentInstance;

        if (! $tournament || ! $instance) {
            return 0.0;
        }

        $rule = app(
            TournamentScoringService::class
        )->findRuleByTournamentInstance(
            $tournament,
            $instance
        );

        if (
            ! $rule
            || ! array_key_exists('points', $rule)
        ) {
            throw ValidationException::withMessages([
                'tournament_instance_id' => 'La posición seleccionada no tiene puntos configurados para este tipo de torneo.',
            ]);
        }

        return (float) $rule['points'];
    }

    /**
     * Define la relación hasOne con ThreeCushionStageResult del modelo TournamentRegistration.
     */
    public function threeCushionStageResult()
    {
        return $this->hasOne(ThreeCushionStageResult::class, 'tournament_registration_id');
    }
}
