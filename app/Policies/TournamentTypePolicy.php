<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TournamentType;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política TournamentTypePolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class TournamentTypePolicy
{
    use ChecksDisciplinePermissions, HandlesAuthorization;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function viewAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ViewAny:TournamentType');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function view(User $authUser, TournamentType $tournamentType): bool
    {
        return $this->allowsFor($authUser, 'View:TournamentType', $tournamentType->discipline_id);
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function create(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Create:TournamentType');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function update(User $authUser, TournamentType $tournamentType): bool
    {
        return $this->allowsFor($authUser, 'Update:TournamentType', $tournamentType->discipline_id);
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function delete(User $authUser, TournamentType $tournamentType): bool
    {
        return $this->allowsFor($authUser, 'Delete:TournamentType', $tournamentType->discipline_id);
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function restore(User $authUser, TournamentType $tournamentType): bool
    {
        return $this->allowsFor($authUser, 'Restore:TournamentType', $tournamentType->discipline_id);
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function forceDelete(User $authUser, TournamentType $tournamentType): bool
    {
        return $this->allowsFor($authUser, 'ForceDelete:TournamentType', $tournamentType->discipline_id);
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function forceDeleteAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ForceDeleteAny:TournamentType');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function restoreAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'RestoreAny:TournamentType');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function replicate(User $authUser, TournamentType $tournamentType): bool
    {
        return $this->allowsFor($authUser, 'Replicate:TournamentType', $tournamentType->discipline_id);
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en TournamentTypePolicy.
     */
    public function reorder(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Reorder:TournamentType');
    }
}
