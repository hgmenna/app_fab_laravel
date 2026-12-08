<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Resources\Categories\Tables\CategoriesTable;
use App\Filament\Resources\Concerns\ScopesToUserDisciplines;
use App\Models\Category;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Componente administrativo CategoryResource integrado al ciclo de vida y autorización de Filament. */
class CategoryResource extends Resource
{
    use ScopesToUserDisciplines;

    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = Category::class;

    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Categorías';

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 5;

    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: CategoryResource.
     */
    public static function form(Schema $schema): Schema
    {
        return CategoryForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: CategoryResource.
     */
    public static function table(Table $table): Table
    {
        return CategoriesTable::configure($table);
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: CategoryResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
