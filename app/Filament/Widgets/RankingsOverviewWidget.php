<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\FiveQuillasRanking;
use App\Filament\Resources\ThreeCushionRankings\ThreeCushionRankingResource;
use App\Models\GeneralRanking;
use App\Models\ThreeCushionRanking;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

/** Componente administrativo RankingsOverviewWidget integrado al ciclo de vida y autorización de Filament. */
class RankingsOverviewWidget extends Widget
{
    /** Indica si el panel difiere la carga del componente hasta que sea necesario mostrarlo. */
    protected static bool $isLazy = false;

    /** Posición del componente dentro del conjunto de indicadores del panel. */
    protected static ?int $sort = 3;

    /** Plantilla Blade que presenta el estado del componente o página. */
    protected string $view = 'filament.widgets.rankings-overview-widget';

    /** Cantidad de columnas que ocupa el componente en la distribución del panel. */
    protected int|string|array $columnSpan = 'full';

    /**
     * Prepara los datos de presentación sin recalcular reglas deportivas dentro de las plantillas.
     */
    protected function getViewData(): array
    {
        $panelId = Filament::getCurrentPanel()?->getId();
        $threeCushionSeason = ThreeCushionRanking::query()->max('season');
        $threeCushionQuery = ThreeCushionRanking::query()
            ->when($threeCushionSeason, fn ($query) => $query->where('season', $threeCushionSeason));

        return [
            'fiveQuillasTop' => GeneralRanking::query()->orderBy('RG')->limit(3)->get(),
            'fiveQuillasUrl' => FiveQuillasRanking::getUrl(panel: $panelId),
            'threeCushionUrl' => ThreeCushionRankingResource::getUrl('index', panel: $panelId),
            'threeCushionSeason' => $threeCushionSeason,
            'threeCushionPlayers' => (clone $threeCushionQuery)->distinct()->count('player_id'),
            'threeCushionCategories' => (clone $threeCushionQuery)->distinct()->count('category_id'),
        ];
    }
}
