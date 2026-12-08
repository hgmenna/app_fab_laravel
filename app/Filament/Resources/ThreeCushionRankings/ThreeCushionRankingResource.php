<?php

namespace App\Filament\Resources\ThreeCushionRankings;

use App\Filament\Resources\ThreeCushionRankings\Pages\ListThreeCushionRankings;
use App\Filament\Resources\ThreeCushionRankings\Tables\ThreeCushionRankingsTable;
use App\Models\ThreeCushionRanking;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Componente administrativo ThreeCushionRankingResource integrado al ciclo de vida y autorización de Filament. */
class ThreeCushionRankingResource extends Resource
{
    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = ThreeCushionRanking::class;

    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Ranking Carambola 3 Bandas';

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 2;

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: ThreeCushionRankingResource.
     */
    public static function table(Table $table): Table
    {
        return ThreeCushionRankingsTable::configure($table);
    }

    /**
     * Comprueba si el usuario puede crear registros en ThreeCushionRankingResource.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: ThreeCushionRankingResource.
     */
    public static function getPages(): array
    {
        return ['index' => ListThreeCushionRankings::route('/')];
    }
}
