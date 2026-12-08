<?php

namespace App\Filament\Resources\Memberships;

use App\Filament\Resources\Concerns\ScopesToUserDisciplines;
use App\Filament\Resources\Memberships\Pages\CreateMembership;
use App\Filament\Resources\Memberships\Pages\EditMembership;
use App\Filament\Resources\Memberships\Pages\ListMemberships;
use App\Filament\Resources\Memberships\Schemas\MembershipForm;
use App\Filament\Resources\Memberships\Tables\MembershipsTable;
use App\Models\Membership;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Componente administrativo MembershipResource integrado al ciclo de vida y autorización de Filament. */
class MembershipResource extends Resource
{
    use ScopesToUserDisciplines;

    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = Membership::class;

    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Tesorería';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Membresías anuales';

    /** Nombre singular del recurso mostrado en la interfaz. */
    protected static ?string $modelLabel = 'membresía anual';

    /** Nombre plural del recurso mostrado en la interfaz. */
    protected static ?string $pluralModelLabel = 'membresías anuales';

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 1;

    /**
     * Identifica el permiso de consulta usado para delimitar el recurso por disciplina.
     */
    protected static function disciplineViewPermission(): string
    {
        return 'RenewClubMemberships';
    }

    /**
     * Comprueba si el usuario puede consultar el listado en MembershipResource.
     */
    public static function canViewAny(): bool
    {
        return Auth::user()?->canGloballyOrInAnyDiscipline('RenewClubMemberships') ?? false;
    }

    /**
     * Comprueba si el usuario puede crear registros en MembershipResource.
     */
    public static function canCreate(): bool
    {
        return Auth::user()?->hasRole('super-admin') ?? false;
    }

    /**
     * Comprueba si el usuario puede editar el registro en MembershipResource.
     */
    public static function canEdit($record): bool
    {
        return Auth::user()?->hasRole('super-admin') ?? false;
    }

    /**
     * Comprueba si el usuario puede eliminar el registro en MembershipResource.
     */
    public static function canDelete($record): bool
    {
        return Auth::user()?->hasRole('super-admin') ?? false;
    }

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: MembershipResource.
     */
    public static function form(Schema $schema): Schema
    {
        return MembershipForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: MembershipResource.
     */
    public static function table(Table $table): Table
    {
        return MembershipsTable::configure($table);
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: MembershipResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListMemberships::route('/'),
            'create' => CreateMembership::route('/create'),
            'edit' => EditMembership::route('/{record}/edit'),
        ];
    }
}
