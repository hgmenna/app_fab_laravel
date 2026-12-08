<?php

namespace App\Livewire;

use Filament\Widgets\Widget;

/** Aloja la navegación por turnos de inscripción mediante la plantilla compartida del torneo. */
class TournamentSlotsTabsWidget extends Widget
{
    /** Plantilla Blade que presenta el estado del componente o página. */
    protected string $view = 'livewire.tournament-slots-tabs-widget';
}
