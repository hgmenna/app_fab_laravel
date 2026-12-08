<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Country;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política CountryPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class CountryPolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Country');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function view(AuthUser $authUser, Country $country): bool
    {
        return $authUser->can('View:Country');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Country');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function update(AuthUser $authUser, Country $country): bool
    {
        return $authUser->can('Update:Country');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function delete(AuthUser $authUser, Country $country): bool
    {
        return $authUser->can('Delete:Country');
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function restore(AuthUser $authUser, Country $country): bool
    {
        return $authUser->can('Restore:Country');
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function forceDelete(AuthUser $authUser, Country $country): bool
    {
        return $authUser->can('ForceDelete:Country');
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Country');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Country');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function replicate(AuthUser $authUser, Country $country): bool
    {
        return $authUser->can('Replicate:Country');
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en CountryPolicy.
     */
    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Country');
    }

}