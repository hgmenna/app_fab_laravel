<?php

namespace App\Filament\Resources\Tournaments\Pages;

use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;

/** Página base de Organización: aplica el ancho completo a todos los formatos que la extienden. */
abstract class CompetitionPage extends Page
{
    /** Ancho máximo permitido para presentar el contenido de la página. */
    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * Ejecuta polimórficamente una operación sobre una partida que la página ya autorizó.
     *
     * @param \App\Contracts\CompetitionMatchOperator $operator Adaptador de persistencia del formato deportivo.
     * @param string $operation Operación común: cancel o reset.
     */
    protected function executeMatchOperation(\App\Contracts\CompetitionMatchOperator $operator, string $operation): void
    {
        match ($operation) {
            'cancel' => $operator->cancel(),
            'reset' => $operator->reset(),
            default => throw new \InvalidArgumentException('Operación de partida no válida.'),
        };
    }
}
