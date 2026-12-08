<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de persistencia PlayerCategoryHistory y sus relaciones de dominio. */
class PlayerCategoryHistory extends Model
{
    /** Impide registrar cruces de disciplinas desde cualquier formulario, importación o proceso automático. */
    protected static function booted(): void
    {
        static::saving(fn(self $history) => \App\Services\PlayerCategoryDiscipline::validateIds(
            (int)$history->player_id, (int)$history->category_id,
            $history->previous_category_id ? (int)$history->previous_category_id : null,
        ));
    }
    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'player_id',
        'season',
        'category_id',
        'change_type',
        'previous_category_id',
        'source',
        'tournament_id',
        'ranking_id',
        'effective_date',
        'applied_at',
        'reason',
        'notes',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'effective_date' => 'date',
        'applied_at' => 'datetime',
    ];

    /**
     * Define la relación belongsTo con Player del modelo PlayerCategoryHistory.
     */
    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * Define la relación belongsTo con Category del modelo PlayerCategoryHistory.
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Define la relación belongsTo con Category del modelo PlayerCategoryHistory.
     */
    public function previousCategory()
    {
        return $this->belongsTo(Category::class, 'previous_category_id');
    }

    /**
     * Define la relación belongsTo con Tournament del modelo PlayerCategoryHistory.
     */
    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    /**
     * Define la relación belongsTo con Ranking5Quillas del modelo PlayerCategoryHistory.
     */
    public function ranking()
    {
        return $this->belongsTo(Ranking5Quillas::class, 'ranking_id');
    }
}
