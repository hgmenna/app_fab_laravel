<?php

namespace App\Filament\Resources\Clubs;

use App\Filament\Resources\Clubs\Pages\CreateClub;
use App\Filament\Resources\Clubs\Pages\EditClub;
use App\Filament\Resources\Clubs\Pages\ListClubs;
use App\Filament\Resources\Clubs\Schemas\ClubForm;
use App\Filament\Resources\Clubs\Tables\ClubsTable;
use App\Models\Club;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;

/** Componente administrativo ClubResource integrado al ciclo de vida y autorización de Filament. */
class ClubResource extends Resource
{
    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = Club::class;
    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Gestión Deportiva';
    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::BuildingOffice2;
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Clubes';
    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 2;

    /** Atributo del registro utilizado como título en listados y acciones. */
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: ClubResource.
     */
    public static function form(Schema $schema): Schema
    {
        return ClubForm::configure($schema);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: ClubResource.
     */
    public static function table(Table $table): Table
    {
        return ClubsTable::configure($table);
    }

    /**
     * Registra las relaciones administrables desde la ficha del recurso. Contexto: ClubResource.
     */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: ClubResource.
     */
    public static function getPages(): array
    {
        return [
            'index' => ListClubs::route('/'),
            'create' => CreateClub::route('/create'),
            'edit' => EditClub::route('/{record}/edit'),
        ];
    }

    /**
     * Resuelve el registro de la ruta dentro de la consulta autorizada del recurso. Contexto: ClubResource.
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    /**
     * Prepara la exportación PDF del listado con el alcance y filtros aplicables.
     */
    public static function exportToPdf($records, string $title)
    {
        // Aumentar recursos para reportes pesados [2]
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $totalClubes = $records->count(); // Total General

        // 1. DEFINICIÓN DE COLUMNAS (Sin columna CLUB porque se agrupa) [3]
        // Ancho total aproximado: 680px para Landscape
        $columns = [
            ['label' => 'NOMBRE',  'field' => 'name',        'width' => 180],
            ['label' => 'DIRECCION',    'field' => 'address',       'width' => 180],
            ['label' => 'CIUDAD', 'field' => 'city_name','width' => 180],
            ['label' => 'AFILIADOS',       'field' => 'cant_afil', 'width' => 80],
        ];

        // 2. ORDENAMIENTO ALFABÉTICO (Directo sobre el modelo Player)
        $sortedRecords = $records->sortBy([
            ['name', 'asc'],
        ]);

        // 3. PROCESAMIENTO Y MAPEADO DE DATOS [1]
        $processed = $sortedRecords->map(function ($row) {

            return (object)[
                'name'        => $row->name,
                'address'       => $row->address,
                'city_name'=> $row->city?->name ?? 'N/A',
                'cant_afil'       => $row->players?->where('is_enabled_to_compete', true)->count() ?? 0, // Para agrupar
                'federation_group' => $row->city?->state?->federation?->name ?? '-',
            ];
        });

        // 4. AGRUPACIÓN POR CLUB Y ORDEN ALFABÉTICO DE GRUPOS
        $grouped = $processed->groupBy('federation_group')->sortKeys();

        // 5. CARGA DE VISTA Y CONFIGURACIÓN [3, 6]
        $pdf = Pdf::loadView('pdf.generic', [
            'title'        => $title,
            'subtitle'     => '',
            'date'         => now()->format(config('cliente.formato_fecha')),
            'columns'      => $columns,
            'groups'       => $grouped, // Enviamos como grupos para repetir el TH [3]
            'totalGeneral' => $totalClubes,
            'labelTotalGeneral' => 'Clubes',
            'logo'         => \App\Helpers\FabPath::logo(),
            'footer_image' => \App\Helpers\FabPath::footer(),
        ])->setPaper('a4', 'portrait'); // Orientación vertical 

        // 6. DESCARGA MEDIANTE STREAM [6]
        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->stream();
        }, $title . ' - ' . now()->format('Y-m-d') . '.pdf');
    }

    // Accion para ver Afiliados del Club seleccionado
    /**
     * Construye el acceso al listado de afiliados de la entidad seleccionada.
     */
    public static function viewAfiliatesAction(): Action
    {
        return  
            Action::make('Afiliados')
                ->label('Ver Afiliados')
                ->icon('heroicon-o-users')
                ->modalHeading(fn ($record) => "Jugadores de {$record->name}")
                ->modalContent(fn ($record) =>
                    view('filament.clubs.partials.players-table', [
                        'players' => $record->players()
                            ->with('category')
                            ->orderBy('last_name')
                            ->get(),
                    ])
                )
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Cerrar');
    }

    // Acción para abrir Google Maps mostrando la ubicación del Club
    /**
     * Construye el acceso a la ubicación de la entidad utilizando sus datos de domicilio.
     */
    public static function locationAction(): Action
    {
        return Action::make('ubicacion')
            ->label('Ubicación')
            ->icon('heroicon-o-map-pin')
            ->color('info')
            ->url(function (Club $record): string {
                $address = collect([
                    $record->address,
                    $record->city?->name,
                    $record->city?->state?->name,
                    $record->city?->state?->country?->name,
                ])
                    ->filter()
                    ->implode(', ');

                return 'https://www.google.com/maps/search/?api=1&query='
                    . urlencode($address);
            })
            ->openUrlInNewTab()
            ->visible(
                fn (Club $record): bool =>
                    filled($record->address)
                    && filled($record->city?->name)
            );
    }
}
