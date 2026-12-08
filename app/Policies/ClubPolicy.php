<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Club;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política ClubPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class ClubPolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Club');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function view(AuthUser $authUser, Club $club): bool
    {
        return $authUser->can('View:Club');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Club');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function update(AuthUser $authUser, Club $club): bool
    {
        if ($authUser->hasRole('federacion')) 
        {
            return $authUser->name === $club->city?->state?->federation?->short_name;
        }

        return $authUser->can('Update:Club');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function delete(AuthUser $authUser, Club $club): bool
    {
        return $authUser->can('Delete:Club');
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function restore(AuthUser $authUser, Club $club): bool
    {
        return $authUser->can('Restore:Club');
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function forceDelete(AuthUser $authUser, Club $club): bool
    {
        return $authUser->can('ForceDelete:Club');
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Club');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Club');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function replicate(AuthUser $authUser, Club $club): bool
    {
        return $authUser->can('Replicate:Club');
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en ClubPolicy.
     */
    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Club');
    }

}