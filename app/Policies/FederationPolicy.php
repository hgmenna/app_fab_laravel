<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Federation;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política FederationPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class FederationPolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Federation');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function view(AuthUser $authUser, Federation $federation): bool
    {
        return $authUser->can('View:Federation');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Federation');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function update(AuthUser $authUser, Federation $federation): bool
    {
        return $authUser->can('Update:Federation');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function delete(AuthUser $authUser, Federation $federation): bool
    {
        return $authUser->can('Delete:Federation');
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function restore(AuthUser $authUser, Federation $federation): bool
    {
        return $authUser->can('Restore:Federation');
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function forceDelete(AuthUser $authUser, Federation $federation): bool
    {
        return $authUser->can('ForceDelete:Federation');
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Federation');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Federation');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function replicate(AuthUser $authUser, Federation $federation): bool
    {
        return $authUser->can('Replicate:Federation');
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en FederationPolicy.
     */
    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Federation');
    }

}