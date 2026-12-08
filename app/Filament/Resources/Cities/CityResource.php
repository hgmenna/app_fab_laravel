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
    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = City::class;
    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::Map;
    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';
    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Configuración General';
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Ciudades';
    /** Posición de la opción dentro de su grupo de navegación. */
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
