<?php

namespace App\Filament\Widgets;

use App\Models\Club;
use App\Models\Player;
use App\Models\TournamentRegistration;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Componente administrativo SportsSummaryWidget integrado al ciclo de vida y autorización de Filament. */
class SportsSummaryWidget extends StatsOverviewWidget
{
    /** Indica si el panel difiere la carga del componente hasta que sea necesario mostrarlo. */
    protected static bool $isLazy = false;

    /** Posición del componente dentro del conjunto de indicadores del panel. */
    protected static ?int $sort = 1;

    /** Intervalo de consulta periódica utilizado para actualizar el componente. */
    protected ?string $pollingInterval = null;

    /** Columnas de entrada utilizadas al procesar la importación. */
    protected int|array|null $columns = [
        'default' => 1,
        'sm' => 3,
        'xl' => 3,
    ];

    /**
     * Prepara los indicadores de resumen con el alcance institucional del usuario.
     */
    protected function getStats(): array
    {
        return [
            Stat::make('Jugadores afiliados', Player::query()
                ->where('is_active', true)
                ->where('is_enabled_to_compete', true)
                ->count())
                ->color('primary'),

            Stat::make('Clubes activos', Club::query()
                ->withoutGlobalScope('ordered')
                ->where('is_active', true)
                ->count())
                ->description('Instituciones registradas')
                ->descriptionIcon('heroicon-m-building-office-2')
                ->color('info'),

            Stat::make('Inscripciones', TournamentRegistration::query()
                ->where('status', 'aprobado')
                ->whereHas('tournament', fn ($query) => $query->whereYear('end_date', now()->year))
                ->count())
                ->description('Registradas en '.now()->year)
                ->descriptionIcon('heroicon-m-clipboard-document-check')
                ->color('success'),
        ];
    }
}
