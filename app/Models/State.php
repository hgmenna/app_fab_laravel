<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de persistencia State y sus relaciones de dominio. */
class State extends Model
{
    //
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'country_id',
        'federation_id',
        'name',
        'latitude',
        'longitude',
        'is_active'
    ];



    /**
     * Define la relación belongsTo con Federation del modelo State.
     */
    public function federation(): BelongsTo
    {
        return $this->belongsTo(Federation::class);
    }
    /**
     * Define la relación hasMany con City del modelo State.
     */
    public function cities(): HasMany
    {
        return $this->hasMany(City::class);
    }
    /**
     * Define la relación belongsTo con Country del modelo State.
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

}
