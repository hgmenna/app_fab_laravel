<?php

namespace App\Filament\Actions;

use Filament\Actions\DeleteAction;
use Filament\Support\Icons\Heroicon;

/** Componente administrativo GlobalDeleteAction integrado al ciclo de vida y autorización de Filament. */
class GlobalDeleteAction extends DeleteAction
{
    /**
     * Construye el componente reutilizable de GlobalDeleteAction aplicando su configuración común.
     */
    public static function make(?string $name = null): static
    {
        return parent::make($name)
            ->label('Eliminar')
            ->icon(Heroicon::Trash)
            ->color('danger');
    }
}

