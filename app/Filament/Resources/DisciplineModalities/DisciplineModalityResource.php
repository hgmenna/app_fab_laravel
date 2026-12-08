<?php

namespace App\Filament\Resources\DisciplineModalities;

use App\Filament\Actions\GlobalActionGroup;
use App\Filament\Actions\GlobalDeleteAction;
use App\Filament\Actions\GlobalEditAction;
use App\Filament\Resources\Concerns\ScopesToUserDisciplines;
use App\Filament\Resources\DisciplineModalities\Pages\CreateDisciplineModality;
use App\Filament\Resources\DisciplineModalities\Pages\EditDisciplineModality;
use App\Filament\Resources\DisciplineModalities\Pages\ListDisciplineModalities;
use App\Models\DisciplineModality;
use App\Services\AdminNotifier;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Componente administrativo DisciplineModalityResource integrado al ciclo de vida y autorización de Filament. */
class DisciplineModalityResource extends Resource
{
    use ScopesToUserDisciplines;

    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = DisciplineModality::class;

    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Modalidades';

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 6;

    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: DisciplineModalityResource.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('discipline_id')
                ->relationship('discipline', 'name', fn ($query) => Auth::user()?->scopeDisciplineQuery($query, 'Create:DisciplineModality'))
                ->label('Disciplina')
                ->searchable()
                ->preload()
                ->default(fn () => Auth::user()?->defaultDisciplineId('Create:DisciplineModality'))
                ->required(),
            TextInput::make('name')->label('Modalidad')->required()->maxLength(255),
            TextInput::make('code')->label('Código')->required()->maxLength(50),
            TextInput::make('players_per_registration')
                ->label('Jugadores por inscripción')
                ->helperText('Cantidad exacta de integrantes de cada inscripción. El valor inicial es 1.')
                ->numeric()->minValue(1)->default(1)->required(),
            TextInput::make('order')->label('Orden')->numeric()->default(0)->required(),
            Toggle::make('is_active')->label('Activa')->default(true)->required(),
        ]);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: DisciplineModalityResource.
     */
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('discipline.name')->label('Disciplina')->searchable()->sortable(),
            TextColumn::make('name')->label('Modalidad')->searchable()->sortable(),
            TextColumn::make('code')->label('Código')->searchable(),
            TextColumn::make('players_per_registration')->label('Integrantes')->alignCenter(),
            TextColumn::make('order')->label('Orden')->sortable(),
            IconColumn::make('is_active')->label('Activa')->boolean(),
            TextColumn::make('tournament_modalities_count')->label('Torneos')->counts('tournamentModalities'),
        ])->defaultSort('order')->filters([
            SelectFilter::make('discipline_id')->relationship('discipline', 'name')->label('Disciplina'),
        ])->recordActions([
            GlobalActionGroup::make([
                GlobalEditAction::make(),
                AdminNotifier::notifyAction(GlobalDeleteAction::make(), null, 'eliminó', ['name'], 'Modalidades'),
            ]),
        ]);
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: DisciplineModalityResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListDisciplineModalities::route('/'),
            'create' => CreateDisciplineModality::route('/create'),
            'edit' => EditDisciplineModality::route('/{record}/edit'),
        ];
    }
}
