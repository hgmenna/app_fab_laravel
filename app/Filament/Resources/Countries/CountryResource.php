<?php

namespace App\Filament\Resources\Countries;

use App\Filament\Resources\Countries\Pages\CreateCountry;
use App\Filament\Resources\Countries\Pages\EditCountry;
use App\Filament\Resources\Countries\Pages\ListCountries;
use App\Filament\Resources\Countries\Pages\ViewCountry;
use App\Filament\Resources\Countries\Schemas\CountryForm;
use App\Filament\Resources\Countries\Schemas\CountryInfolist;
use App\Filament\Resources\Countries\Tables\CountriesTable;
use App\Models\Country;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Componente administrativo CountryResource integrado al ciclo de vida y autorización de Filament. */
class CountryResource extends Resource
{
    protected static ?string $model = Country::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::GlobeAmericas;
    protected static ?string $recordTitleAttribute = 'name';
    protected static string|UnitEnum|null $navigationGroup = 'Configuración General';
    protected static ?string $navigationLabel = 'Países';
    protected static ?int $navigationSort = 21;

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: CountryResource.
     */
    public static function form(Schema $schema): Schema
    {
        return CountryForm::configure($schema);
    }

    /**
     * Configura la presentación de consulta de los datos del registro. Contexto: CountryResource.
     */
    public static function infolist(Schema $schema): Schema
    {
        return CountryInfolist::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: CountryResource.
     */
    public static function table(Table $table): Table
    {
        return CountriesTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: CountryResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: CountryResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListCountries::route('/'),
            'create' => CreateCountry::route('/create'),
            'view' => ViewCountry::route('/{record}'),
            'edit' => EditCountry::route('/{record}/edit'),
        ];
    }
}
