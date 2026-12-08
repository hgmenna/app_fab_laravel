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
    protected static ?string $model = ThreeCushionRanking::class;

    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static ?string $navigationLabel = 'Ranking Carambola 3 Bandas';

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
