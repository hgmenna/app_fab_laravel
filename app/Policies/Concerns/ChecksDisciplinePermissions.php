<?php

namespace App\Policies\Concerns;

use App\Models\User;

/** Comportamiento reutilizable ChecksDisciplinePermissions para las clases consumidoras de este módulo. */
trait ChecksDisciplinePermissions
{
    /**
     * Comprueba un permiso en el alcance global o en alguna disciplina asignada.
     */
    protected function allowsAny(User $user, string $permission): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->hasActiveDisciplineAssignments()
            ? $user->hasPermissionInAnyDiscipline($permission)
            : $user->can($permission);
    }

    /**
     * Comprueba un permiso dentro de la disciplina o entidad vinculada al registro.
     */
    protected function allowsFor(User $user, string $permission, int|string|null $disciplineId): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->hasActiveDisciplineAssignments()
            ? $user->hasDisciplinePermission($permission, $disciplineId)
            : $user->can($permission);
    }
}
