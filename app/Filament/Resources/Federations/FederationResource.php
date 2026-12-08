<?php

namespace App\Filament\Resources\Federations;

use App\Filament\Resources\Federations\Pages\CreateFederation;
use App\Filament\Resources\Federations\Pages\EditFederation;
use App\Filament\Resources\Federations\Pages\ListFederations;
use App\Filament\Resources\Federations\Schemas\FederationForm;
use App\Filament\Resources\Federations\Tables\FederationsTable;
use App\Models\Federation;
use BackedEnum;
use UnitEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/** Componente administrativo FederationResource integrado al ciclo de vida y autorización de Filament. */
class FederationResource extends Resource
{
    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = Federation::class;
    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::BuildingLibrary;
    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';
    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Federaciones';
    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 3;

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: FederationResource.
     */
    public static function form(Schema $schema): Schema
    {
        return FederationForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: FederationResource.
     */
    public static function table(Table $table): Table
    {
        return FederationsTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: FederationResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: FederationResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListFederations::route('/'),
            'create' => CreateFederation::route('/create'),
            'edit' => EditFederation::route('/{record}/edit'),
        ];
    }
}
