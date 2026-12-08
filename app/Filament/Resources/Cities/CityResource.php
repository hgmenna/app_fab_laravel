<?php

namespace App\Filament\Resources\Cities;

use App\Filament\Resources\Cities\Pages\CreateCity;
use App\Filament\Resources\Cities\Pages\EditCity;
use App\Filament\Resources\Cities\Pages\ListCities;
use App\Filament\Resources\Cities\Schemas\CityForm;
use App\Filament\Resources\Cities\Tables\CitiesTable;
use App\Models\City;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Componente administrativo CityResource integrado al ciclo de vida y autorización de Filament. */
class CityResource extends Resource
{
    protected static ?string $model = City::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::Map;
    protected static ?string $recordTitleAttribute = 'name';
    protected static string|UnitEnum|null $navigationGroup = 'Configuración General';
    protected static ?string $navigationLabel = 'Ciudades';
    protected static ?int $navigationSort = 24;

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: CityResource.
     */
    public static function form(Schema $schema): Schema
    {
        return CityForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: CityResource.
     */
    public static function table(Table $table): Table
    {
        return CitiesTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: CityResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: CityResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListCities::route('/'),
            'create' => CreateCity::route('/create'),
            'edit' => EditCity::route('/{record}/edit'),
        ];
    }
}
