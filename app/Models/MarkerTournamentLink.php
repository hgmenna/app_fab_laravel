<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de persistencia MarkerTournamentLink y sus relaciones de dominio. */
class MarkerTournamentLink extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['tournament_id', 'external_id', 'club_code', 'club_name', 'marker_username', 'token', 'expires_at'];

    /** Atributos internos que no deben exponerse al serializar el modelo. */
    protected $hidden = ['token'];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['token' => 'encrypted', 'expires_at' => 'datetime'];

    /**
     * Define la relación hasMany con MarkerMatchAssignment del modelo MarkerTournamentLink.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(MarkerMatchAssignment::class);
    }
}
