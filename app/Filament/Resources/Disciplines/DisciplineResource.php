<?php

namespace App\Filament\Resources\Disciplines;

use App\Filament\Resources\Concerns\ScopesToUserDisciplines;
use App\Filament\Resources\Disciplines\Pages\CreateDiscipline;
use App\Filament\Resources\Disciplines\Pages\EditDiscipline;
use App\Filament\Resources\Disciplines\Pages\ListDisciplines;
use App\Filament\Resources\Disciplines\Schemas\DisciplineForm;
use App\Filament\Resources\Disciplines\Tables\DisciplinesTable;
use App\Models\Discipline;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Componente administrativo DisciplineResource integrado al ciclo de vida y autorización de Filament. */
class DisciplineResource extends Resource
{
    use ScopesToUserDisciplines;

    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = Discipline::class;

    /**
     * Limita la consulta a disciplinas habilitadas para el usuario y permiso de la operación.
     */
    protected static function applyDisciplineScope(\Illuminate\Database\Eloquent\Builder $query, array $disciplineIds): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereKey($disciplineIds ?: [-1]);
    }

    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Disciplinas';

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 4;

    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: DisciplineResource.
     */
    public static function form(Schema $schema): Schema
    {
        return DisciplineForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: DisciplineResource.
     */
    public static function table(Table $table): Table
    {
        return DisciplinesTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: DisciplineResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: DisciplineResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListDisciplines::route('/'),
            'create' => CreateDiscipline::route('/create'),
            'edit' => EditDiscipline::route('/{record}/edit'),
        ];
    }
}
