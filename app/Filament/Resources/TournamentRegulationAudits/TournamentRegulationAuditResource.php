<?php
namespace App\Filament\Resources\TournamentRegulationAudits;
use App\Filament\Resources\TournamentRegulationAudits\Pages\ListTournamentRegulationAudits;
use App\Filament\Resources\TournamentRegulationAudits\Tables\TournamentRegulationAuditsTable;
use App\Models\TournamentRegulationAudit;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;
/** Componente administrativo TournamentRegulationAuditResource integrado al ciclo de vida y autorización de Filament. */
class TournamentRegulationAuditResource extends Resource
{
    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = TournamentRegulationAudit::class;
    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Torneos';
    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Auditoría reglamentaria';
    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 14;
    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: TournamentRegulationAuditResource.
     */
    public static function table(Table $table): Table { return TournamentRegulationAuditsTable::configure($table); }
    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: TournamentRegulationAuditResource.
     */
    public static function getPages(): array { return ['index' => ListTournamentRegulationAudits::route('/')]; }
}
