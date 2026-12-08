<?php

namespace App\Filament\Resources\Tournaments;

use App\Filament\Resources\Concerns\ScopesToUserDisciplines;
use App\Filament\Resources\TournamentRegistrations\TournamentRegistrationResource;
use App\Filament\Resources\Tournaments\Pages\CreateTournament;
use App\Filament\Resources\Tournaments\Pages\EditTournament;
use App\Filament\Resources\Tournaments\Pages\ListTournaments;
use App\Filament\Resources\Tournaments\Schemas\TournamentForm;
use App\Filament\Resources\Tournaments\Tables\TournamentsTable;
use App\Models\Tournament;
use App\Models\User;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Componente administrativo TournamentResource integrado al ciclo de vida y autorización de Filament. */
class TournamentResource extends Resource
{
    use ScopesToUserDisciplines;

    /**
     * Aplica las restricciones de asignación institucional del usuario a la consulta del recurso.
     */
    protected static function applyAssignmentScope(Builder $query, $user): Builder
    {
        $assignments = $user->disciplineAssignments()
            ->where('is_active', true)
            ->whereHas('role.permissions', fn ($permissions) => $permissions->where('name', static::disciplineViewPermission()))
            ->get(['discipline_id', 'club_id']);

        return $query->where(function (Builder $scope) use ($assignments): void {
            foreach ($assignments as $assignment) {
                $scope->orWhere(function (Builder $row) use ($assignment): void {
                    $row->where('discipline_id', $assignment->discipline_id);

                    if (filled($assignment->club_id)) {
                        $row->where('organizer_club_id', $assignment->club_id);
                    }
                });
            }
        });
    }

    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = Tournament::class;

    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Torneos';

    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::CalendarDateRange;

    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 11;

    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Gestion de Torneos';

    /** Recurso utilizado para administrar los registros de la relación. */
    protected static ?string $relatedResource = TournamentRegistrationResource::class;

    /** Ubicación de la navegación secundaria dentro de la ficha del recurso. */
    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: TournamentResource.
     */
    public static function form(Schema $schema): Schema
    {
        return TournamentForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: TournamentResource.
     */
    public static function table(Table $table): Table
    {
        return TournamentsTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: TournamentResource.
     */
    public static function getRelations(): array
    {
        return [
            // RegistrationsRelationManager::class,
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: TournamentResource.
     */
    public static function getPages(): array
    {
        return [

            'index' => ListTournaments::route('/'),
            'create' => CreateTournament::route('/create'),
            'edit' => EditTournament::route('/{record}/edit'),
            'registrations' => Pages\ManageTournamentRegistrations::route('/{record}/registrations'),
            'competition' => Pages\ManageTournamentCompetition::route('/{record}/competition'),
            'teamCompetition' => Pages\ManageTeamCompetition::route('/{record}/team-competition'),

        ];
    }

    /**
     * Construye la navegación entre las páginas relacionadas del mismo torneo.
     */
    public static function getRecordSubNavigation(Page $page): array
    {
        $pages = [
            Pages\EditTournament::class,
            Pages\ManageTournamentRegistrations::class, // Aquí aparece el enlace a las inscripciones
        ];

        $record = $page->getRecord();
        $user = auth()->user();

        if (
            Filament::getCurrentPanel()?->getId() === 'admin'
            && $record->discipline?->code === 'five_quillas'
            && $user instanceof User
            && $user->canAccessTournament('ManageTournamentCompetition', $record)
        ) {
            $pages[] = $page instanceof Pages\ManageTeamCompetition
                ? Pages\ManageTeamCompetition::class : Pages\ManageTournamentCompetition::class;
        }

        return $page->generateNavigationItems($pages);
    }

    // Accion para inscripciones al torneo
    /**
     * Construye el acceso a las inscripciones del torneo seleccionado.
     */
    public static function inscriptionsAction(): Action
    {
        return
            Action::make('manageRegistrations')
                ->label(fn (Tournament $record): string => ! $record->isRegistrationOpen()
                    ? 'Ver Inscriptos'
                    : 'Inscripciones')
                // ->label('Inscripciones')
                ->icon('heroicon-o-users')
                ->color('info')
                // Genera la URL usando el nombre de la página que registraste en getPages()
                ->url(fn (Tournament $record): string => TournamentResource::getUrl('registrations', ['record' => $record])
                );
    }

    /**
     * Construye el acceso al resumen administrativo o deportivo del torneo seleccionado.
     */
    public static function resumenAction(): Action
    {
        return Action::make('resumenTorneo')
            ->label('Resumen')
            ->icon('heroicon-o-chart-bar')
            ->color('success')
            ->requiresConfirmation()
            ->action(function (Tournament $record) {

                // Obtener categorías habilitadas en el torneo
                $categorias = \App\Models\Category::whereIn('id', $record->categories)
                    ->whereNotIn('name', ['MASTER', '1ra NACIONAL'])
                    ->get();

                // Obtener inscripciones con relaciones necesarias
                $inscripciones = $record->registrations()
                    ->where('status', 'aprobado')
                    ->with(['player.category', 'player.club.city.state.federation'])
                    ->get();

                // Agrupar por federacion
                $porFederacion = $inscripciones->groupBy(function ($reg) {
                    return $reg->player?->club?->city?->state?->federation?->short_name ?? 'SIN FEDERACIÓN';
                });

                // Construir matriz: provincia → categoría → cantidad
                $tabla = [];

                foreach ($porFederacion as $fed => $regs) {
                    $fila = [];

                    foreach ($categorias as $cat) {
                        $fila[$cat->name] = $regs->filter(function ($r) use ($cat) {
                            return $r->player->category_id == $cat->id;
                        })->count();
                    }

                    $fila['total'] = array_sum($fila);
                    $tabla[$fed] = $fila;
                }

                // Totales por categoría
                $totales = [];
                foreach ($categorias as $cat) {
                    $totales[$cat->name] = $inscripciones->filter(function ($r) use ($cat) {
                        return $r->player->category_id == $cat->id;
                    })->count();
                }
                $totales['total'] = array_sum($totales);

                // Render PDF
                $pdf = Pdf::loadView('pdf.resumen-torneo', [
                    'tournament' => $record,
                    'categorias' => $categorias,
                    'tabla' => $tabla,
                    'totales' => $totales,
                    'fecha' => now()->format(config('cliente.formato_fecha')),
                ])->setPaper('a4', 'landscape');

                return response()->streamDownload(
                    fn () => print ($pdf->output()),
                    "Resumen-{$record->name}.pdf"
                );
            });
    }
}
