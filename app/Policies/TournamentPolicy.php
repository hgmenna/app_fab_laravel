<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Tournament;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política TournamentPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class TournamentPolicy
{
    use ChecksDisciplinePermissions, HandlesAuthorization;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function viewAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ViewAny:Tournament');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function view(User $authUser, Tournament $tournament): bool
    {
        return $authUser->canAccessClubInDiscipline('View:Tournament', $tournament->discipline_id, $this->clubId($tournament));
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function create(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Create:Tournament');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function update(User $authUser, Tournament $tournament): bool
    {
        if ($authUser->hasRole('federacion')) {
            return $authUser->name === $tournament->venue?->city?->state?->federation?->short_name;
        }

        return $authUser->canAccessClubInDiscipline('Update:Tournament', $tournament->discipline_id, $this->clubId($tournament));
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function delete(User $authUser, Tournament $tournament): bool
    {
        return $authUser->canAccessClubInDiscipline('Delete:Tournament', $tournament->discipline_id, $this->clubId($tournament));
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function restore(User $authUser, Tournament $tournament): bool
    {
        return $authUser->canAccessClubInDiscipline('Restore:Tournament', $tournament->discipline_id, $this->clubId($tournament));
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function forceDelete(User $authUser, Tournament $tournament): bool
    {
        return $authUser->canAccessClubInDiscipline('ForceDelete:Tournament', $tournament->discipline_id, $this->clubId($tournament));
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function forceDeleteAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'ForceDeleteAny:Tournament');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function restoreAny(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'RestoreAny:Tournament');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function replicate(User $authUser, Tournament $tournament): bool
    {
        return $authUser->canAccessClubInDiscipline('Replicate:Tournament', $tournament->discipline_id, $this->clubId($tournament));
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en TournamentPolicy.
     */
    public function reorder(User $authUser): bool
    {
        return $this->allowsAny($authUser, 'Reorder:Tournament');
    }

    /**
     * Resuelve el club usado para comprobar el alcance institucional del torneo.
     */
    private function clubId(Tournament $tournament): ?int
    {
        return filled($tournament->organizer_club_id) ? (int) $tournament->organizer_club_id : null;
    }
}
