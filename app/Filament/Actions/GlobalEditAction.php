<?php

namespace App\Filament\Actions;

use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;

/** Componente administrativo GlobalEditAction integrado al ciclo de vida y autorización de Filament. */
class GlobalEditAction extends EditAction
{
    /**
     * Construye el componente reutilizable de GlobalEditAction aplicando su configuración común.
     */
    public static function make(?string $name = null): static
    {
        return parent::make($name)
            ->label('Editar')
            ->icon(Heroicon::PencilSquare)
            ->color('primary');
    }
}

