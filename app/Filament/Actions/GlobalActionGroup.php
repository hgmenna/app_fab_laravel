<?php

namespace App\Filament\Actions;

use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;

/** Componente administrativo GlobalActionGroup integrado al ciclo de vida y autorización de Filament. */
class GlobalActionGroup extends ActionGroup
{
    /**
     * Construye el componente reutilizable de GlobalActionGroup aplicando su configuración común.
     */
    public static function make(array $actions = []): static
    {
        return parent::make($actions)
            ->label('Acciones')
            ->color('success')
            ->button()
            ->icon(Heroicon::Cog6Tooth)
            ->outlined();
    }
}