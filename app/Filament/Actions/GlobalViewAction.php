<?php

namespace App\Filament\Actions;

use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;

/** Componente administrativo GlobalViewAction integrado al ciclo de vida y autorización de Filament. */
class GlobalViewAction extends ViewAction
{
    /**
     * Construye el componente reutilizable de GlobalViewAction aplicando su configuración común.
     */
    public static function make(?string $name = null): static
    {
        return parent::make($name)
            ->label('Ver')
            ->icon(Heroicon::Eye)
            ->color('info');
    }
}

