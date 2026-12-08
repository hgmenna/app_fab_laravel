<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia TournamentSlot y sus relaciones de dominio. */
class TournamentSlot extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'name',
        'tournament_id',
        'tournament_modality_id',
        'starts_at',
        'max_players',
        'is_active',

    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'starts_at' => 'datetime',
        'max_players' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentSlot.
     */
    protected static function booted(): void
    {
        static::saving(function (self $slot): void {
            if ($slot->tournament_modality_id) {
                $slot->tournament_id = TournamentModality::find($slot->tournament_modality_id)?->tournament_id;
            }
        });
    }

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentSlot.
     */
    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    /**
     * Define la relación hasMany con TournamentRegistration del modelo TournamentSlot.
     */
    public function registrations()
    {
        return $this->hasMany(TournamentRegistration::class, 'tournament_slot_id');
    }

    /**
     * Define la relación belongsTo con TournamentModality del modelo TournamentSlot.
     */
    public function tournamentModality()
    {
        return $this->belongsTo(TournamentModality::class);
    }

    /**
     * Cuenta los lugares ocupados para comprobar el cupo del horario.
     */
    public function occupiedPlaces(): int
    {
        return $this->registrations()
            ->whereNotIn('status', ['denegado', 'rechazado'])
            ->count();
    }
}
