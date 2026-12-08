<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\City;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política CityPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class CityPolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:City');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function view(AuthUser $authUser, City $city): bool
    {
        return $authUser->can('View:City');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:City');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function update(AuthUser $authUser, City $city): bool
    {
        return $authUser->can('Update:City');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function delete(AuthUser $authUser, City $city): bool
    {
        return $authUser->can('Delete:City');
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function restore(AuthUser $authUser, City $city): bool
    {
        return $authUser->can('Restore:City');
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function forceDelete(AuthUser $authUser, City $city): bool
    {
        return $authUser->can('ForceDelete:City');
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:City');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:City');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function replicate(AuthUser $authUser, City $city): bool
    {
        return $authUser->can('Replicate:City');
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en CityPolicy.
     */
    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:City');
    }

}