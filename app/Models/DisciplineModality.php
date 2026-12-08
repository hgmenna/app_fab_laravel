<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Modelo de persistencia DisciplineModality y sus relaciones de dominio. */
class DisciplineModality extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['discipline_id', 'name', 'code', 'players_per_registration', 'order', 'is_active'];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['players_per_registration' => 'integer', 'is_active' => 'boolean'];

    /**
     * Define la relación belongsTo con Discipline del modelo DisciplineModality.
     */
    public function discipline()
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * Define la relación hasMany con TournamentModality del modelo DisciplineModality.
     */
    public function tournamentModalities()
    {
        return $this->hasMany(TournamentModality::class);
    }

    /**
     * Registra los eventos del modelo que mantienen sus datos derivados y restricciones al persistir cambios.
     */
    protected static function booted(): void
    {
        static::saving(function (self $modality): void {
            $exists = self::query()->where('discipline_id', $modality->discipline_id)
                ->where('code', $modality->code)->when($modality->exists, fn ($query) => $query->whereKeyNot($modality->id))->exists();
            if ($exists) {
                throw ValidationException::withMessages(['code' => 'El código ya existe para esta disciplina.']);
            }
        });
        static::deleting(function (self $modality): void {
            if ($modality->tournamentModalities()->exists()) {
                throw ValidationException::withMessages(['modality' => 'No se puede eliminar una modalidad utilizada por torneos.']);
            }
        });
    }
}
