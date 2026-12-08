<?php

namespace App\Filament\Resources\MembershipPayments;

use App\Filament\Resources\MembershipPayments\Pages\EditMembershipPayment;
use App\Filament\Resources\MembershipPayments\Pages\ListMembershipPayments;
use App\Models\Payment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use UnitEnum;

/** Componente administrativo MembershipPaymentResource integrado al ciclo de vida y autorización de Filament. */
class MembershipPaymentResource extends Resource
{
    /** Clase Eloquent administrada por el recurso. */
    protected static ?string $model = Payment::class;
    /** Grupo de navegación que reúne las opciones del módulo. */
    protected static string|UnitEnum|null $navigationGroup = 'Tesorería';
    /** Icono utilizado por el panel para identificar la opción de navegación. */
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Movimientos de membresías';
    /** Nombre singular del recurso mostrado en la interfaz. */
    protected static ?string $modelLabel = 'movimiento de membresía';
    /** Nombre plural del recurso mostrado en la interfaz. */
    protected static ?string $pluralModelLabel = 'movimientos de membresías';
    /** Posición de la opción dentro de su grupo de navegación. */
    protected static ?int $navigationSort = 3;

    /**
     * Comprueba si el usuario puede consultar el listado en MembershipPaymentResource.
     */
    public static function canViewAny(): bool
    {
        return Auth::user()?->canGloballyOrInAnyDiscipline('RenewClubMemberships') ?? false;
    }
    /**
     * Comprueba si el usuario puede crear registros en MembershipPaymentResource.
     */
    public static function canCreate(): bool { return false; }
    /**
     * Comprueba si el usuario puede editar el registro en MembershipPaymentResource.
     */
    public static function canEdit($record): bool
    {
        return Auth::user()?->canGloballyOrInAnyDiscipline('RenewClubMemberships') ?? false;
    }
    /**
     * Comprueba si el usuario puede eliminar el registro en MembershipPaymentResource.
     */
    public static function canDelete($record): bool { return false; }

    /**
     * Construye la consulta del recurso aplicando sus relaciones y restricciones de acceso. Contexto: MembershipPaymentResource.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'membership.player.club', 'membership.membership.discipline', 'payer', 'recorder',
        ]);
        $user = Auth::user();
        if (! $user || $user->hasRole('super-admin') || ! $user->hasActiveDisciplineAssignments()) {
            return $query;
        }
        return $query->whereHas('membership.membership', fn (Builder $membership) => $membership
            ->whereIn('discipline_id', $user->allowedDisciplineIds('RenewClubMemberships') ?: [-1]));
    }

    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: MembershipPaymentResource.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Movimiento')->columns(3)->schema([
                Placeholder::make('player')->label('Jugador')->content(fn (?Payment $record) => $record?->membership?->player?->full_name ?? '—'),
                Placeholder::make('amount_display')->label('Importe')->content(fn (?Payment $record) => \App\Helpers\Cliente::money((float)$record?->amount)),
                Placeholder::make('date_display')->label('Fecha')->content(fn (?Payment $record) => ($record?->paid_at ?? $record?->created_at)?->format(config('cliente.formato_fecha').' H:i') ?? '—'),
                Textarea::make('notes')->label('Observación')->placeholder('Ej.: efectivo entregado a Juan Pérez')->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: MembershipPaymentResource.
     */
    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('created_at')->label('Fecha')->dateTime(config('cliente.formato_fecha').' H:i')->sortable(),
            TextColumn::make('membership.player.full_name')->label('Jugador')->searchable(['first_name','last_name']),
            TextColumn::make('membership.membership.discipline.name')->label('Disciplina'),
            TextColumn::make('payer_name')->label('Pagador')->state(fn (Payment $record): string => $record->payer?->name ?? $record->payer?->full_name ?? 'Jugador'),
            TextColumn::make('manual_method')->label('Medio')->formatStateUsing(fn ($state, Payment $record): string => match($state){'cash'=>'Efectivo','bank_transfer'=>'Transferencia','other'=>'Otro medio',default=>ucfirst($record->method)}),
            TextColumn::make('external_reference')->label('Referencia')->placeholder('—'),
            TextColumn::make('amount')->label('Importe')->formatStateUsing(fn ($state): string => \App\Helpers\Cliente::money($state))->alignEnd(),
            TextColumn::make('notes')->label('Observación')->limit(45)->placeholder('—')->wrap(),
        ])->filters([
            SelectFilter::make('method')->label('Tipo')->options(['manual'=>'Manual','pluspagos'=>'PlusPagos','mercadopago'=>'Mercado Pago']),
        ])->recordActions([
            EditAction::make()->label('Editar observación')->icon('heroicon-o-pencil-square')->iconButton()->tooltip('Editar observación'),
            Action::make('print')->label('Ver / imprimir')->icon('heroicon-o-printer')->iconButton()->tooltip('Ver o imprimir comprobante')->openUrlInNewTab()
                ->url(fn (Payment $record): string => URL::temporarySignedRoute('membership-payments.pdf', now()->addDays(7), ['payment'=>$record])),
            Action::make('share')->label('Compartir')->icon('heroicon-o-share')->iconButton()->color('success')->tooltip('Compartir por WhatsApp')->openUrlInNewTab()
                ->url(function (Payment $record): string {
                    $url = URL::temporarySignedRoute('membership-payments.pdf', now()->addDays(7), ['payment'=>$record]);
                    $message = "Comprobante de pago de membresía\n{$record->membership?->player?->full_name}\nImporte: ".\App\Helpers\Cliente::money((float)$record->amount)."\n{$url}";
                    return 'https://wa.me/?text='.rawurlencode($message);
                }),
        ]);
    }

    /**
     * Registra las rutas y páginas del recurso en el panel. Contexto: MembershipPaymentResource.
     */
    public static function getPages(): array
    {
        return ['index'=>ListMembershipPayments::route('/'),'edit'=>EditMembershipPayment::route('/{record}/edit')];
    }
}
