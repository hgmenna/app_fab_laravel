<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

/** Componente administrativo Dashboard integrado al ciclo de vida y autorización de Filament. */
class Dashboard extends BaseDashboard
{
    /**
     * Reutiliza el encabezado común del torneo en la página de Organización.
     */
    public function getHeading(): string|Htmlable
    {
        return '';
    }

    /**
     * Agrega las clases de presentación que identifican el panel sin modificar sus permisos.
     */
    public function getPageClasses(): array
    {
        return [
            ...parent::getPageClasses(),
            'fab-compact-dashboard',
        ];
    }
}
