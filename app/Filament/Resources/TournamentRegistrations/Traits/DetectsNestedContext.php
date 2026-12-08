<?php

namespace App\Filament\Resources\TournamentRegistrations\Traits;

/** Comportamiento reutilizable DetectsNestedContext para las clases consumidoras de este módulo. */
trait DetectsNestedContext
{
    /**
     * Detecta si el recurso se está usando dentro de otra pantalla para conservar el contexto padre.
     */
    public static function isNested($livewire): bool
    {
        return filled($livewire->ownerRecord ?? null);
    }
}

