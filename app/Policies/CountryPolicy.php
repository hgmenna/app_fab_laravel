<?php

declare(strict_types=1);

namespace App\Policies;

/** Política de Country: hereda las operaciones comunes conservando el nombre exacto de sus permisos. */
class CountryPolicy extends PermissionPolicy
{
    /** Recurso registrado en Shield para esta política. */
    protected const RESOURCE = 'Country';
}
