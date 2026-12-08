<?php

namespace App\Filament\Resources\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** Comportamiento reutilizable ScopesToUserDisciplines para las clases consumidoras de este módulo. */
trait ScopesToUserDisciplines
{
    /**
     * Construye la consulta del recurso aplicando sus relaciones y restricciones de acceso. Contexto: ScopesToUserDisciplines.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user || $user->hasRole('super-admin') || ! $user->hasActiveDisciplineAssignments()) {
            return $query;
        }

        $query = static::applyDisciplineScope(
            $query,
            $user->allowedDisciplineIds(static::disciplineViewPermission()),
        );

        return static::applyAssignmentScope($query, $user);
    }

    /**
     * Limita la consulta a disciplinas habilitadas para el usuario y permiso de la operación.
     */
    protected static function applyDisciplineScope(Builder $query, array $disciplineIds): Builder
    {
        return $query->whereIn($query->qualifyColumn('discipline_id'), $disciplineIds ?: [-1]);
    }

    /**
     * Aplica las restricciones de asignación institucional del usuario a la consulta del recurso.
     */
    protected static function applyAssignmentScope(Builder $query, $user): Builder
    {
        return $query;
    }

    /**
     * Identifica el permiso de consulta usado para delimitar el recurso por disciplina.
     */
    protected static function disciplineViewPermission(): string
    {
        return 'ViewAny:'.class_basename(static::getModel());
    }
}
