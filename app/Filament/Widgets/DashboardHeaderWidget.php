<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/** Componente administrativo DashboardHeaderWidget integrado al ciclo de vida y autorización de Filament. */
class DashboardHeaderWidget extends Widget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected string $view = 'filament.widgets.dashboard-header-widget';

    protected int|string|array $columnSpan = 'full';

    /**
     * Prepara los datos de presentación sin recalcular reglas deportivas dentro de las plantillas.
     */
    protected function getViewData(): array
    {
        return [
            'today' => now(config('cliente.zona_horaria'))->locale(config('cliente.idioma'))->translatedFormat('l d \d\e F \d\e Y'),
        ];
    }
}
