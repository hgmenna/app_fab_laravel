<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Testing\Fluent\Concerns\Has;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Modelo de persistencia City y sus relaciones de dominio. */
class City extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'state_id',
        'name',
        'latitude',
        'longitude',
        'is_active',
        'postal_code',
        'country_id'
    ];

    /**
     * Define la relación hasMany con Club del modelo City.
     */
    public function clubs()
    {
        return $this->hasMany(Club::class);
    }

    /**
     * Define la relación belongsTo con State del modelo City.
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }
}
