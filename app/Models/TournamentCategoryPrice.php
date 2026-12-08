<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia TournamentCategoryPrice y sus relaciones de dominio. */
class TournamentCategoryPrice extends Model
{
    /** Tabla de persistencia correspondiente al modelo. */
    protected $table = 'tournament_category_price';

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'tournament_id',
        'tournament_modality_id',
        'category_id',
        'price',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'category_id' => 'integer',
        'price' => 'decimal:2',
    ];

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentCategoryPrice.
     */
    protected static function booted(): void
    {
        static::saving(function (self $price): void {
            if ($price->tournament_modality_id) {
                $price->tournament_id = TournamentModality::find($price->tournament_modality_id)?->tournament_id;
            }
        });
    }

    /**
     * Define la relación belongsTo con Tournament del modelo TournamentCategoryPrice.
     */
    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    /**
     * Define la relación belongsTo con Category del modelo TournamentCategoryPrice.
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Define la relación belongsTo con TournamentModality del modelo TournamentCategoryPrice.
     */
    public function tournamentModality()
    {
        return $this->belongsTo(TournamentModality::class);
    }
}
