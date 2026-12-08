<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de persistencia MarkerTournamentLink y sus relaciones de dominio. */
class MarkerTournamentLink extends Model
{
    protected $fillable = ['tournament_id', 'external_id', 'club_code', 'club_name', 'marker_username', 'token', 'expires_at'];

    protected $hidden = ['token'];

    protected $casts = ['token' => 'encrypted', 'expires_at' => 'datetime'];

    /**
     * Define la relación hasMany con MarkerMatchAssignment del modelo MarkerTournamentLink.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(MarkerMatchAssignment::class);
    }
}
