<?php

namespace App\Filament\Resources\BankTransferOrders\Pages;

use App\Filament\Resources\BankTransferOrders\BankTransferOrderResource;
use App\Filament\Resources\Tournaments\TournamentResource;
use App\Models\Tournament;
use App\Models\TournamentRegistration;
use App\Services\BankTransferService;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditBankTransferOrder integrado al ciclo de vida y autorización de Filament. */
class EditBankTransferOrder extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = BankTransferOrderResource::class;
    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Orden de transferencia';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditBankTransferOrder.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('addTournamentRegistration')
                ->label('Agregar otra inscripción')
                ->icon('heroicon-o-user-plus')
                ->iconButton()
                ->tooltip('Agregar otra inscripción a esta orden')
                ->color('info')
                ->visible(fn (): bool => $this->record->purpose === 'tournament_registration'
                    && $this->record->status === 'pending'
                    && blank($this->record->receipt_path)
                    && $this->registrationTournament() !== null)
                ->url(fn (): string => TournamentResource::getUrl('registrations', [
                    'record' => $this->registrationTournament(),
                ])),
            BankTransferOrderResource::shareByWhatsAppAction(),
            Action::make('submit')->label('Enviar a revisión')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn (): bool => in_array($this->record->status, ['pending', 'observed'], true))
                ->action(function (): void {
                    $this->save();
                    app(BankTransferService::class)->submit($this->record->refresh());
                    $this->redirect(BankTransferOrderResource::getUrl('index'));
                }),
        ];
    }

    /**
     * Construye las acciones de guardar, cancelar o continuar del formulario. Contexto: EditBankTransferOrder.
     */
    protected function getFormActions(): array
    {
        if (! in_array($this->record->status, ['pending', 'observed'], true)) {
            return [];
        }

        return parent::getFormActions();
    }

    /**
     * Normaliza los datos del formulario antes de actualizar el registro. Contexto: EditBankTransferOrder.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless($this->record->user_id === auth()->id() || auth()->user()?->hasRole('super-admin'), 403);
        abort_unless(in_array($this->record->status, ['pending', 'observed'], true), 403);

        return $data;
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditBankTransferOrder.
     */
    protected function getRedirectUrl(): string
    {
        return BankTransferOrderResource::getUrl('index');
    }

    /**
     * Resuelve el torneo asociado a la inscripción para volver a su contexto administrativo.
     */
    private function registrationTournament(): ?Tournament
    {
        $item = $this->record->items()
            ->where('payable_type', (new TournamentRegistration)->getMorphClass())
            ->with('payable.tournament')
            ->first();

        return $item?->payable?->tournament;
    }
}
