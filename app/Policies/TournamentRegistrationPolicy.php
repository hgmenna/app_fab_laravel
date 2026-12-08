<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TournamentRegistration;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política TournamentRegistrationPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class TournamentRegistrationPolicy
{
    use ChecksDisciplinePermissions, HandlesAuthorization;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function viewAny(User $user): bool
    {
        return $this->allowsAny($user, 'ViewAny:TournamentRegistration');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function view(User $user, TournamentRegistration $registration): bool
    {
        return $this->allowsRegistration($user, 'View:TournamentRegistration', $registration);
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function create(User $user): bool
    {
        return $this->allowsAny($user, 'Create:TournamentRegistration');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function update(User $user, TournamentRegistration $registration): bool
    {
        return $this->allowsRegistration($user, 'Update:TournamentRegistration', $registration);
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function delete(User $user, TournamentRegistration $registration): bool
    {
        return $this->allowsRegistration($user, 'Delete:TournamentRegistration', $registration);
    }

    /**
     * Autoriza restaurar el registro mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function restore(User $user, TournamentRegistration $registration): bool
    {
        return $this->allowsRegistration($user, 'Restore:TournamentRegistration', $registration);
    }

    /**
     * Autoriza eliminar definitivamente el registro mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function forceDelete(User $user, TournamentRegistration $registration): bool
    {
        return $this->allowsRegistration($user, 'ForceDelete:TournamentRegistration', $registration);
    }

    /**
     * Autoriza eliminar definitivamente registros en lote mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function forceDeleteAny(User $user): bool
    {
        return $this->allowsAny($user, 'ForceDeleteAny:TournamentRegistration');
    }

    /**
     * Autoriza restaurar registros en lote mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function restoreAny(User $user): bool
    {
        return $this->allowsAny($user, 'RestoreAny:TournamentRegistration');
    }

    /**
     * Autoriza duplicar el registro mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function replicate(User $user, TournamentRegistration $registration): bool
    {
        return $this->allowsRegistration($user, 'Replicate:TournamentRegistration', $registration);
    }

    /**
     * Autoriza cambiar el orden de los registros mediante los permisos y el alcance definidos en TournamentRegistrationPolicy.
     */
    public function reorder(User $user): bool
    {
        return $this->allowsAny($user, 'Reorder:TournamentRegistration');
    }

    /**
     * Comprueba el permiso y el alcance institucional de la inscripción solicitada.
     */
    private function allowsRegistration(User $user, string $permission, TournamentRegistration $registration): bool
    {
        $tournament = $registration->tournament;

        return $user->canAccessClubInDiscipline(
            $permission,
            $tournament?->discipline_id,
            $tournament?->organizer_club_id,
        );
    }
}
