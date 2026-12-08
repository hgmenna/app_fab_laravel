<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Validation\ValidationException;

/** Modelo de persistencia Membership y sus relaciones de dominio. */
class Membership extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'year',
        'discipline_id',
        'amount',
        'due_date',
        'active',
        'notes',


    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'year' => 'integer',
        'amount' => 'decimal:2',
        'due_date' => 'date',
        'active' => 'boolean',
    ];

    /**
     * Define la relación belongsTo con Discipline del modelo Membership.
     */
    protected static function booted(): void
    {
        static::saving(function (Membership $membership): void {
            $duplicate = static::query()
                ->where('year', $membership->year)
                ->where('discipline_id', $membership->discipline_id)
                ->when($membership->exists, fn ($query) => $query->whereKeyNot($membership->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'year' => 'Ya existe una configuración de membresía para esta disciplina y año.',
                ]);
            }
        });
    }

    /**
     * Define la relación belongsTo con Discipline del modelo Membership.
     */
    public function discipline()
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * Define la relación hasMany con PlayerMembership del modelo Membership.
     */
    public function playerMemberships()
    {
        return $this->hasMany(PlayerMembership::class);
    }
}
