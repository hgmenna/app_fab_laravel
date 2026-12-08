<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Validation\ValidationException;

/** Modelo de persistencia Category y sus relaciones de dominio. */
class Category extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'name',
        'code',
        'order',
        'discipline_id',
    ];

    /**
     * Define la relación hasMany con Player del modelo Category.
     */
    protected static function booted(): void
    {
        static::deleting(function (Category $category): void {
            $isUsedByPlayers = $category->players()->exists();
            $isUsedByTournaments = Tournament::query()
                ->where(function ($query) use ($category): void {
                    $query->whereJsonContains('categories', $category->id)
                        ->orWhereJsonContains('categories', (string) $category->id);
                })
                ->exists();

            if ($isUsedByPlayers || $isUsedByTournaments) {
                throw ValidationException::withMessages([
                    'category' => 'No se puede eliminar una categoría utilizada por jugadores o torneos.',
                ]);
            }
        });
    }

    /**
     * Define la relación hasMany con Player del modelo Category.
     */
    public function players()
    {
        return $this->hasMany(Player::class);
    }

    /**
     * Define la relación hasMany con Tournament del modelo Category.
     */
    public function tournaments()
    {
        return $this->hasMany(Tournament::class);
    }

    /**
     * Define la relación belongsTo con Discipline del modelo Category.
     */
    public function discipline()
    {
        return $this->belongsTo(Discipline::class);
    }
}
