<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\State;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política StatePolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class StatePolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:State');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function view(AuthUser $authUser, State $state): bool
    {
        return $authUser->can('View:State');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:State');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function update(AuthUser $authUser, State $state): bool
    {
        return $authUser->can('Update:State');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function delete(AuthUser $authUser, State $state): bool
    {
        return $authUser->can('Delete:State');
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function restore(AuthUser $authUser, State $state): bool
    {
        return $authUser->can('Restore:State');
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function forceDelete(AuthUser $authUser, State $state): bool
    {
        return $authUser->can('ForceDelete:State');
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:State');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:State');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function replicate(AuthUser $authUser, State $state): bool
    {
        return $authUser->can('Replicate:State');
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en StatePolicy.
     */
    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:State');
    }

}