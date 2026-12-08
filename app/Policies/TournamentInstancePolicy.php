<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\TournamentInstance;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política TournamentInstancePolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class TournamentInstancePolicy
{
    use HandlesAuthorization;
    
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:TournamentInstance');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function view(AuthUser $authUser, TournamentInstance $tournamentInstance): bool
    {
        return $authUser->can('View:TournamentInstance');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:TournamentInstance');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function update(AuthUser $authUser, TournamentInstance $tournamentInstance): bool
    {
        return $authUser->can('Update:TournamentInstance');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function delete(AuthUser $authUser, TournamentInstance $tournamentInstance): bool
    {
        return $authUser->can('Delete:TournamentInstance');
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function restore(AuthUser $authUser, TournamentInstance $tournamentInstance): bool
    {
        return $authUser->can('Restore:TournamentInstance');
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function forceDelete(AuthUser $authUser, TournamentInstance $tournamentInstance): bool
    {
        return $authUser->can('ForceDelete:TournamentInstance');
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:TournamentInstance');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:TournamentInstance');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function replicate(AuthUser $authUser, TournamentInstance $tournamentInstance): bool
    {
        return $authUser->can('Replicate:TournamentInstance');
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en TournamentInstancePolicy.
     */
    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:TournamentInstance');
    }

}