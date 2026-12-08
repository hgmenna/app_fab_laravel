<?php

namespace App\Policies;

use App\Models\TournamentRegulationAudit;
use App\Models\User;

/** Política TournamentRegulationAuditPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class TournamentRegulationAuditPolicy
{
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en TournamentRegulationAuditPolicy.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en TournamentRegulationAuditPolicy.
     */
    public function view(User $user, TournamentRegulationAudit $record): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en TournamentRegulationAuditPolicy.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en TournamentRegulationAuditPolicy.
     */
    public function update(User $user, TournamentRegulationAudit $record): bool
    {
        return false;
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en TournamentRegulationAuditPolicy.
     */
    public function delete(User $user, TournamentRegulationAudit $record): bool
    {
        return false;
    }
}
