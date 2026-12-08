<?php

namespace App\Policies;

use App\Models\DisciplineModality;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;

/** Política DisciplineModalityPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class DisciplineModalityPolicy
{
    use ChecksDisciplinePermissions;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en DisciplineModalityPolicy.
     */
    public function viewAny(User $user): bool
    {
        return $this->allowsAny($user, 'ViewAny:DisciplineModality') || $this->allowsAny($user, 'EditField');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en DisciplineModalityPolicy.
     */
    public function view(User $user, DisciplineModality $record): bool
    {
        return $this->allowsFor($user, 'View:DisciplineModality', $record->discipline_id) || $this->allowsFor($user, 'EditField', $record->discipline_id);
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en DisciplineModalityPolicy.
     */
    public function create(User $user): bool
    {
        return $this->allowsAny($user, 'Create:DisciplineModality') || $this->allowsAny($user, 'EditField');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en DisciplineModalityPolicy.
     */
    public function update(User $user, DisciplineModality $record): bool
    {
        return $this->allowsFor($user, 'Update:DisciplineModality', $record->discipline_id) || $this->allowsFor($user, 'EditField', $record->discipline_id);
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en DisciplineModalityPolicy.
     */
    public function delete(User $user, DisciplineModality $record): bool
    {
        return $this->allowsFor($user, 'Delete:DisciplineModality', $record->discipline_id) || $this->allowsFor($user, 'EditField', $record->discipline_id);
    }
}
