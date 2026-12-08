<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/** Componente administrativo DashboardHeaderWidget integrado al ciclo de vida y autorización de Filament. */
class DashboardHeaderWidget extends Widget
{
    /** Indica si el panel difiere la carga del componente hasta que sea necesario mostrarlo. */
    protected static bool $isLazy = false;

    /** Posición del componente dentro del conjunto de indicadores del panel. */
    protected static ?int $sort = 0;

    /** Plantilla Blade que presenta el estado del componente o página. */
    protected string $view = 'filament.widgets.dashboard-header-widget';

    /** Cantidad de columnas que ocupa el componente en la distribución del panel. */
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
