<?php

namespace App\Filament\Resources\Players\Widgets;

use App\Models\Player;
use App\Models\Category;
use Filament\Widgets\ChartWidget;
use App\Filament\Resources\Players\Traits\AppliesPlayerFilters;

/** Componente administrativo PlayerChart integrado al ciclo de vida y autorización de Filament. */
class PlayerChart extends ChartWidget
{
    use AppliesPlayerFilters;

    /** Encabezado visible del componente o página. */
    protected ?string $heading = 'Jugadores por Categoría';

    /** Indica si el panel difiere la carga del componente hasta que sea necesario mostrarlo. */
    protected static bool $isLazy = false;
    /** Indica si el componente reacciona a cambios de parámetros del componente padre. */
    protected static bool $isReactive = true;

    /**
     * Define el tipo de gráfico empleado para presentar los indicadores del componente.
     */
    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * Prepara las etiquetas y series del gráfico a partir de los filtros y permisos actuales.
     */
    protected function getData(): array
    {
        // 🔥 Filament 4 modular: así se obtienen filtros y búsqueda
        $filters = $this->page->getTableFilters();
        $search  = $this->page->getTableSearch();

        // Aplicamos la misma lógica que la tabla
        $query = $this->applyPlayersFilters(Player::query(), $filters, $search);

        $data = $query
            ->selectRaw('category_id, COUNT(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->toArray();

        $labels = Category::whereIn('id', array_keys($data))
            ->pluck('name', 'id')
            ->toArray();

        return [
            'datasets' => [
                [
                    'label' => 'Jugadores',
                    'data' => array_values($data),
                ],
            ],
            'labels' => array_values($labels),
        ];
    }
}


