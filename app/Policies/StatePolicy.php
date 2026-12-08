<?php

declare(strict_types=1);

namespace App\Policies;

/** Política de State: hereda las operaciones comunes conservando el nombre exacto de sus permisos. */
class StatePolicy extends PermissionPolicy
{
    /** Recurso registrado en Shield para esta política. */
    protected const RESOURCE = 'State';
}
