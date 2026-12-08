<?php

namespace App\Filament\Resources\MembershipPayments\Pages;

use App\Filament\Resources\MembershipPayments\MembershipPaymentResource;
use App\Services\AdminNotifier;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\URL;

/** Componente administrativo EditMembershipPayment integrado al ciclo de vida y autorización de Filament. */
class EditMembershipPayment extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = MembershipPaymentResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Detalle del movimiento';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditMembershipPayment.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Ver / imprimir')->icon('heroicon-o-printer')->openUrlInNewTab()
                ->iconButton()->tooltip('Ver o imprimir comprobante')
                ->url(fn (): string => URL::temporarySignedRoute('membership-payments.pdf', now()->addDays(7), ['payment'=>$this->record])),
        ];
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditMembershipPayment.
     */
    protected function afterSave(): void
    {
        AdminNotifier::send($this, $this->record, 'actualizó la observación del movimiento', 'id', 'Tesorería');
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditMembershipPayment.
     */
    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
