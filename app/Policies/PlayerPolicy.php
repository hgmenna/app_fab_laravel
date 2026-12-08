<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Player;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política PlayerPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class PlayerPolicy
{
    use ChecksDisciplinePermissions, HandlesAuthorization;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function viewAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ViewAny:Player');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function view(User $authUser, Player $player): bool
    {
        return $authUser->canAccessClubInDiscipline('View:Player', $player->discipline_id, $player->club_id);
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function create(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Create:Player');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function update(User $authUser, Player $player): bool
    {
        if ($authUser->hasRole('federacion')) {
            return $authUser->name === $player->club?->city?->state?->federation?->short_name;
        }

        return $authUser->canAccessClubInDiscipline('Update:Player', $player->discipline_id, $player->club_id);
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function delete(User $authUser, Player $player): bool
    {
        return $authUser->canAccessClubInDiscipline('Delete:Player', $player->discipline_id, $player->club_id);
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function restore(User $authUser, Player $player): bool
    {
        return $authUser->canAccessClubInDiscipline('Restore:Player', $player->discipline_id, $player->club_id);
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function forceDelete(User $authUser, Player $player): bool
    {
        return $authUser->canAccessClubInDiscipline('ForceDelete:Player', $player->discipline_id, $player->club_id);
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function forceDeleteAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ForceDeleteAny:Player');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function restoreAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'RestoreAny:Player');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function replicate(User $authUser, Player $player): bool
    {
        return $authUser->canAccessClubInDiscipline('Replicate:Player', $player->discipline_id, $player->club_id);
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en PlayerPolicy.
     */
    public function reorder(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Reorder:Player');
    }
}
