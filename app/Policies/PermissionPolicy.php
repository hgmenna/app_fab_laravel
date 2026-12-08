<?php

namespace App\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as AuthUser;

/** Política abstracta para recursos con permisos CRUD directos; las políticas con alcance deportivo conservan sus reglas adicionales. */
abstract class PermissionPolicy
{
    use HandlesAuthorization;

    /** Nombre de recurso registrado en Shield; las subclases aportan únicamente este parámetro. */
    protected const RESOURCE = '';

    /** Resuelve el permiso exacto de una operación sobre el recurso configurado por la subclase. */
    protected function allows(AuthUser $user, string $ability): bool
    {
        return $user->can($ability.':'.static::RESOURCE);
    }

    /** Autoriza consultar el listado del recurso. */
    public function viewAny(AuthUser $user): bool
    {
        return $this->allows($user, 'ViewAny');
    }

    /** Autoriza consultar un registro; Model permite sustituir el tipo concreto sin cambiar el contrato. */
    public function view(AuthUser $user, Model $record): bool
    {
        return $this->allows($user, 'View');
    }

    /** Autoriza crear un registro del recurso. */
    public function create(AuthUser $user): bool
    {
        return $this->allows($user, 'Create');
    }

    /** Autoriza actualizar un registro del recurso. */
    public function update(AuthUser $user, Model $record): bool
    {
        return $this->allows($user, 'Update');
    }

    /** Autoriza eliminar un registro del recurso. */
    public function delete(AuthUser $user, Model $record): bool
    {
        return $this->allows($user, 'Delete');
    }

    /** Autoriza restaurar un registro eliminado lógicamente. */
    public function restore(AuthUser $user, Model $record): bool
    {
        return $this->allows($user, 'Restore');
    }

    /** Autoriza eliminar definitivamente un registro. */
    public function forceDelete(AuthUser $user, Model $record): bool
    {
        return $this->allows($user, 'ForceDelete');
    }

    /** Autoriza eliminar definitivamente un conjunto de registros. */
    public function forceDeleteAny(AuthUser $user): bool
    {
        return $this->allows($user, 'ForceDeleteAny');
    }

    /** Autoriza restaurar un conjunto de registros. */
    public function restoreAny(AuthUser $user): bool
    {
        return $this->allows($user, 'RestoreAny');
    }

    /** Autoriza duplicar un registro existente. */
    public function replicate(AuthUser $user, Model $record): bool
    {
        return $this->allows($user, 'Replicate');
    }

    /** Autoriza cambiar el orden de registros del recurso. */
    public function reorder(AuthUser $user): bool
    {
        return $this->allows($user, 'Reorder');
    }
}
