<?php

namespace App\Policies;

use App\Models\TournamentRegulationSetting;
use App\Models\User;

/** Política TournamentRegulationSettingPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class TournamentRegulationSettingPolicy
{
    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en TournamentRegulationSettingPolicy.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en TournamentRegulationSettingPolicy.
     */
    public function view(User $user, TournamentRegulationSetting $record): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en TournamentRegulationSettingPolicy.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en TournamentRegulationSettingPolicy.
     */
    public function update(User $user, TournamentRegulationSetting $record): bool
    {
        return $user->hasRole('super-admin');
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en TournamentRegulationSettingPolicy.
     */
    public function delete(User $user, TournamentRegulationSetting $record): bool
    {
        return $user->hasRole('super-admin');
    }
}
