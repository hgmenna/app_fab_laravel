<?php

declare(strict_types=1);

namespace App\Policies;

/** Política de Club: hereda las operaciones comunes conservando el nombre exacto de sus permisos. */
class ClubPolicy extends PermissionPolicy
{
    /** Recurso registrado en Shield para esta política. */
    protected const RESOURCE = 'Club';
}
