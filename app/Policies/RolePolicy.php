<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Role;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política RolePolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class RolePolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Role');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function view(AuthUser $authUser, Role $role): bool
    {
        return $authUser->can('View:Role');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Role');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function update(AuthUser $authUser, Role $role): bool
    {
        return $authUser->can('Update:Role');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function delete(AuthUser $authUser, Role $role): bool
    {
        return $authUser->can('Delete:Role');
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function restore(AuthUser $authUser, Role $role): bool
    {
        return $authUser->can('Restore:Role');
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function forceDelete(AuthUser $authUser, Role $role): bool
    {
        return $authUser->can('ForceDelete:Role');
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Role');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Role');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function replicate(AuthUser $authUser, Role $role): bool
    {
        return $authUser->can('Replicate:Role');
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en RolePolicy.
     */
    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Role');
    }

}