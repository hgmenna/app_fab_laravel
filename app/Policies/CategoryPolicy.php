<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Política CategoryPolicy: centraliza los permisos y el alcance de acceso a sus registros. */
class CategoryPolicy
{
    use ChecksDisciplinePermissions, HandlesAuthorization;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en CategoryPolicy.
     */
    public function viewAny(User $user): bool
    {
        return $this->allowsAny($user, 'ViewAny:Category') || $this->allowsAny($user, 'EditField');
    }

    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en CategoryPolicy.
     */
    public function view(User $user, Category $category): bool
    {
        return $this->allowsFor($user, 'View:Category', $category->discipline_id) || $this->allowsFor($user, 'EditField', $category->discipline_id);
    }

    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en CategoryPolicy.
     */
    public function create(User $user): bool
    {
        return $this->allowsAny($user, 'Create:Category') || $this->allowsAny($user, 'EditField');
    }

    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en CategoryPolicy.
     */
    public function update(User $user, Category $category): bool
    {
        return $this->allowsFor($user, 'Update:Category', $category->discipline_id) || $this->allowsFor($user, 'EditField', $category->discipline_id);
    }

    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en CategoryPolicy.
     */
    public function delete(User $user, Category $category): bool
    {
        return $this->allowsFor($user, 'Delete:Category', $category->discipline_id) || $this->allowsFor($user, 'EditField', $category->discipline_id);
    }
}
