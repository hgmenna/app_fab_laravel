<?php

declare(strict_types=1);

namespace App\Policies;

/** Política de Federation: hereda las operaciones comunes conservando el nombre exacto de sus permisos. */
class FederationPolicy extends PermissionPolicy
{
    /** Recurso registrado en Shield para esta política. */
    protected const RESOURCE = 'Federation';
}
