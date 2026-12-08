<?php

namespace App\Filament\Resources\States;

use App\Filament\Resources\States\Pages\CreateState;
use App\Filament\Resources\States\Pages\EditState;
use App\Filament\Resources\States\Pages\ListStates;
use App\Filament\Resources\States\Schemas\StateForm;
use App\Filament\Resources\States\Tables\StatesTable;
use App\Models\State;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Componente administrativo StateResource integrado al ciclo de vida y autorización de Filament. */
class StateResource extends Resource
{
    protected static ?string $model = State::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::GlobeAmericas;
    protected static ?string $recordTitleAttribute = 'name';
    protected static string|UnitEnum|null $navigationGroup = 'Configuración General';
    protected static ?int $navigationSort = 22;
    protected static ?string $navigationLabel = 'Provincias';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: StateResource.
     */
    public static function form(Schema $schema): Schema
    {
        return StateForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: StateResource.
     */
    public static function table(Table $table): Table
    {
        return StatesTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: StateResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: StateResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListStates::route('/'),
            'create' => CreateState::route('/create'),
            'edit' => EditState::route('/{record}/edit'),
        ];
    }
}
