<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\RankingGeneralWidget;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Componente administrativo FiveQuillasRanking integrado al ciclo de vida y autorización de Filament. */
class FiveQuillasRanking extends Page
{
    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Ranking 5 Quillas';

    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Ranking Circuito Argentino de 5 Quillas';

    /** Segmento de ruta utilizado para acceder a la página. */
    protected static ?string $slug = 'ranking-5-quillas';

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 1;

    /**
     * Selecciona los indicadores que se muestran en el encabezado de la página.
     */
    protected function getHeaderWidgets(): array
    {
        return [RankingGeneralWidget::class];
    }

    /**
     * Define la distribución adaptable de los indicadores del encabezado.
     */
    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
