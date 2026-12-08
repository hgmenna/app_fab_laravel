<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Discipline;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política DisciplinePolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class DisciplinePolicy
{
    use ChecksDisciplinePermissions, HandlesAuthorization;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function viewAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ViewAny:Discipline');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function view(User $authUser, Discipline $discipline): bool
    {
        return $this->allowsFor($authUser, 'View:Discipline', $discipline->id);
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function create(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Create:Discipline');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function update(User $authUser, Discipline $discipline): bool
    {
        return $this->allowsFor($authUser, 'Update:Discipline', $discipline->id);
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function delete(User $authUser, Discipline $discipline): bool
    {
        return $this->allowsFor($authUser, 'Delete:Discipline', $discipline->id);
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function restore(User $authUser, Discipline $discipline): bool
    {
        return $this->allowsFor($authUser, 'Restore:Discipline', $discipline->id);
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function forceDelete(User $authUser, Discipline $discipline): bool
    {
        return $this->allowsFor($authUser, 'ForceDelete:Discipline', $discipline->id);
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function forceDeleteAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ForceDeleteAny:Discipline');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function restoreAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'RestoreAny:Discipline');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function replicate(User $authUser, Discipline $discipline): bool
    {
        return $this->allowsFor($authUser, 'Replicate:Discipline', $discipline->id);
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en DisciplinePolicy.
     */
    public function reorder(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Reorder:Discipline');
    }
}
