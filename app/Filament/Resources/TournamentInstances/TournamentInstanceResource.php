<?php

namespace App\Filament\Resources\TournamentInstances;

use App\Filament\Resources\TournamentInstances\Pages\CreateTournamentInstance;
use App\Filament\Resources\TournamentInstances\Pages\EditTournamentInstance;
use App\Filament\Resources\TournamentInstances\Pages\ListTournamentInstances;
use App\Filament\Resources\TournamentInstances\Schemas\TournamentInstanceForm;
use App\Filament\Resources\TournamentInstances\Tables\TournamentInstancesTable;
use App\Models\TournamentInstance;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Componente administrativo TournamentInstanceResource integrado al ciclo de vida y autorización de Filament. */
class TournamentInstanceResource extends Resource
{
    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = TournamentInstance::class;
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Puntajes de Torneo';
    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Torneos';
    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 13;
   

    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: TournamentInstanceResource.
     */
    public static function form(Schema $schema): Schema
    {
        return TournamentInstanceForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: TournamentInstanceResource.
     */
    public static function table(Table $table): Table
    {
        return TournamentInstancesTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: TournamentInstanceResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: TournamentInstanceResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListTournamentInstances::route('/'),
            'create' => CreateTournamentInstance::route('/create'),
            'edit' => EditTournamentInstance::route('/{record}/edit'),
        ];
    }
}
