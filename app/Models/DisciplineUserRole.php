<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia DisciplineUserRole y sus relaciones de dominio. */
class DisciplineUserRole extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['user_id', 'discipline_id', 'role_id', 'club_id', 'is_active'];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['is_active' => 'boolean'];

    /**
     * Define la relación belongsTo con User del modelo DisciplineUserRole.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Define la relación belongsTo con Discipline del modelo DisciplineUserRole.
     */
    public function discipline()
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * Define la relación belongsTo con Role del modelo DisciplineUserRole.
     */
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Define la relación belongsTo con Club del modelo DisciplineUserRole.
     */
    public function club()
    {
        return $this->belongsTo(Club::class);
    }
}
