<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia TournamentModality y sus relaciones de dominio. */
class TournamentModality extends Model
{
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = ['tournament_id', 'discipline_modality_id', 'categories'];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = ['categories' => 'array'];

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentModality.
     */
    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    /**
     * Define la relación belongsTo con DisciplineModality del modelo TournamentModality.
     */
    public function modality()
    {
        return $this->belongsTo(DisciplineModality::class, 'discipline_modality_id');
    }

    /**
     * Define la relación hasMany con TournamentCategoryPrice del modelo TournamentModality.
     */
    public function categoryPrices()
    {
        return $this->hasMany(TournamentCategoryPrice::class);
    }

    /**
     * Define la relación hasMany con TournamentSlot del modelo TournamentModality.
     */
    public function slots()
    {
        return $this->hasMany(TournamentSlot::class);
    }

    /**
     * Define la relación hasMany con TournamentRegistration del modelo TournamentModality.
     */
    public function registrations()
    {
        return $this->hasMany(TournamentRegistration::class);
    }

    /**
     * Registra los eventos del modelo que mantienen sus datos derivados y restricciones al persistir cambios.
     */
    protected static function booted(): void
    {
        $sync = function (self $configuration): void {
            $tournament = $configuration->tournament;
            if ($tournament) {
                $tournament->forceFill([
                    'categories' => $tournament->tournamentModalities()->get()
                        ->flatMap(fn (self $item) => $item->categories ?? [])->unique()->values()->all(),
                ])->saveQuietly();
            }
        };
        static::saved($sync);
        static::deleted($sync);
    }
}
