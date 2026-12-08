<?php

namespace App\Filament\Resources\TournamentTypes;

use App\Filament\Resources\Concerns\ScopesToUserDisciplines;
use App\Filament\Resources\TournamentTypes\Pages\CreateTournamentType;
use App\Filament\Resources\TournamentTypes\Pages\EditTournamentType;
use App\Filament\Resources\TournamentTypes\Pages\ListTournamentTypes;
use App\Filament\Resources\TournamentTypes\Schemas\TournamentTypeForm;
use App\Filament\Resources\TournamentTypes\Tables\TournamentTypesTable;
use App\Models\TournamentType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/** Componente administrativo TournamentTypeResource integrado al ciclo de vida y autorización de Filament. */
class TournamentTypeResource extends Resource
{
    use ScopesToUserDisciplines;

    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = TournamentType::class;

    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Torneos';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::ArrowDownOnSquareStack;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Tipos de torneo';

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 12;

    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: TournamentTypeResource.
     */
    public static function form(Schema $schema): Schema
    {
        return TournamentTypeForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: TournamentTypeResource.
     */
    public static function table(Table $table): Table
    {
        return TournamentTypesTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: TournamentTypeResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: TournamentTypeResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListTournamentTypes::route('/'),
            'create' => CreateTournamentType::route('/create'),
            'edit' => EditTournamentType::route('/{record}/edit'),
        ];
    }

    /**
     * Resuelve el registro de la ruta dentro de la consulta autorizada del recurso. Contexto: TournamentTypeResource.
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return static::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
