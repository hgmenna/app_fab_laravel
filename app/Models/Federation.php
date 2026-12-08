<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de persistencia Federation y sus relaciones de dominio. */
class Federation extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'name',
        'short_name',
        'country_id',
        'mail_contact',
        'website',
        'phone',
        'logo_path'
    ];



    /**
     * Define la relación hasMany con Tournament del modelo Federation.
     */
    public function tournaments()
    {
        return $this->hasMany(Tournament::class);

    }

    /**
     * Define la relación hasMany con State del modelo Federation.
     */
    public function states(): HasMany
    {
        return $this->hasMany(State::class);
    }

    /**
     * Define la relación hasMany con Club del modelo Federation.
     */
    public function clubs()
    {
        return $this->hasMany(Club::class);
    }

    /**
     * Define la relación morphMany con Payment del modelo Federation.
     */
    public function payments()
    {
        return $this->morphMany(Payment::class, 'payer');
    }
}
