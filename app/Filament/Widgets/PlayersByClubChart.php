<?php

namespace App\Filament\Widgets;

use App\Models\Federation;
use App\Models\Player;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\ChartWidget\Concerns\HasFiltersSchema;

/** Componente administrativo PlayersByClubChart integrado al ciclo de vida y autorización de Filament. */
class PlayersByClubChart extends ChartWidget
{
    use HasFiltersSchema;

    /** Encabezado visible del componente o página. */
    protected ?string $heading = 'Afiliados por Club';

    /** Altura máxima del componente gráfico dentro del panel. */
    protected ?string $maxHeight = '300px';

    /** Cantidad de columnas que ocupa el componente en la distribución del panel. */
    protected int|string|array $columnSpan = 'full';

    /** Posición del componente dentro del conjunto de indicadores del panel. */
    protected static ?int $sort = 30;

    /**
     * Construye los filtros del indicador sin modificar los datos representados.
     */
    public function filtersSchema(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('federationId')
                ->label('Federación')
                ->options(fn () => Federation::pluck('short_name', 'id')->toArray())
                ->placeholder('Todas'),
        ]);
    }

    /**
     * Recalcula los filtros dependientes después de cambiar la federación del indicador.
     */
    public function updatedFederationFilter(): void
    {
        $this->refresh();
    }

    /**
     * Prepara las etiquetas y series del gráfico a partir de los filtros y permisos actuales.
     */
    protected function getData(): array
    {

        $federationId = $this->filters['federationId'] ?? null;
        $query = Player::query()
            ->where('is_enabled_to_compete', true)
            ->selectRaw('clubs.name as club_name, COUNT(players.id) as total')
            ->join('clubs', 'players.club_id', '=', 'clubs.id')
            ->join('cities', 'clubs.city_id', '=', 'cities.id')
            ->join('states', 'cities.state_id', '=', 'states.id')
            ->join('federations', 'states.federation_id', '=', 'federations.id')
            ->groupBy('clubs.name')
            ->orderBy('clubs.name', 'asc');

        if ($federationId) {
            $query->whereHas('club.city.state.federation', function ($q) use ($federationId) {
                $q->where('id', $federationId);
            });
        }

        $rows = $query->get();

        $labels = $rows->pluck('club_name')->toArray();
        $data = $rows->pluck('total')->toArray();

        return [
            'datasets' => [
                [
                    'label' => 'Jugadores afiliados',
                    'data' => $data,
                    'backgroundColor' => $this->generateColors(count($data)),
                    'borderColor' => '#111827',
                    'borderWidth' => 1,
                ],
            ],
            'labels' => $labels,
        ];

    }

    /**
     * Define el tipo de gráfico empleado para presentar los indicadores del componente.
     */
    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * Genera la paleta requerida por las series del gráfico según la cantidad indicada.
     */
    protected function generateColors(int $count): array
    {
        $palette = [
            'rgba(59, 130, 246, 0.8)',
            'rgba(16, 185, 129, 0.8)',
            'rgba(249, 115, 22, 0.8)',
            'rgba(239, 68, 68, 0.8)',
            'rgba(139, 92, 246, 0.8)',
            'rgba(234, 179, 8, 0.8)',
        ];

        $colors = [];
        for ($i = 0; $i < $count; $i++) {
            $colors[] = $palette[$i % count($palette)];
        }

        return $colors;
    }
}
