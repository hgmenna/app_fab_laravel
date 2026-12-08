<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** Modelo de persistencia TournamentInstance y sus relaciones de dominio. */
class TournamentInstance extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'code',
        'points',
        'description',
        'instance',
    ];
}
