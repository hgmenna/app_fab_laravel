<?php

namespace App\Policies;

use Illuminate\Foundation\Auth\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política UserPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class UserPolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function viewAny(?User $authUser): bool
    {
        return $authUser?->can('ViewAny:User') ?? false;
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function view(?User $authUser): bool
    {
        return $authUser?->can('View:User') ?? false;
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function create(?User $authUser): bool
    {
        return $authUser?->can('Create:User') ?? false;
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function update(?User $authUser): bool
    {
        return $authUser?->can('Update:User') ?? false;
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function delete(?User $authUser): bool
    {
        return $authUser?->can('Delete:User') ?? false;
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function restore(?User $authUser): bool
    {
        return $authUser?->can('Restore:User') ?? false;
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function forceDelete(?User $authUser): bool
    {
        return $authUser?->can('ForceDelete:User') ?? false;
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function forceDeleteAny(?User $authUser): bool
    {
        return $authUser?->can('ForceDeleteAny:User') ?? false;
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function restoreAny(?User $authUser): bool
    {
        return $authUser?->can('RestoreAny:User') ?? false;
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function replicate(?User $authUser): bool
    {
        return $authUser?->can('Replicate:User') ?? false;
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en UserPolicy.
     */
    public function reorder(?User $authUser): bool
    {
        return $authUser?->can('Reorder:User') ?? false;
    }

}