<?php

namespace App\Filament\Resources\TournamentRegistrations\Pages;

use App\Filament\Resources\TournamentRegistrations\TournamentRegistrationResource;
use App\Mail\TournamentRegistrationNotification;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Concerns\HasTabs;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Mail;

/** Componente administrativo EditTournamentRegistration integrado al ciclo de vida y autorización de Filament. */
class EditTournamentRegistration extends EditRecord
{
    use HasTabs;

    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentRegistrationResource::class;

    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Inscripción';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditTournamentRegistration.
     */
    protected function getHeaderActions(): array
    {
        return [
            TournamentRegistrationResource::shareByWhatsAppAction(),
            AdminNotifier::notifyAction(
                DeleteAction::make(),
                $this,
                'eliminó la inscripción de',
                'participant_names',
                'Inscripciones a torneos',
            ),
            AdminNotifier::notifyAction(
                ForceDeleteAction::make(),
                $this,
                'eliminó definitivamente la inscripción de',
                'participant_names',
                'Inscripciones a torneos',
            ),
            AdminNotifier::notifyAction(
                RestoreAction::make(),
                $this,
                'restauró la inscripción de',
                'participant_names',
                'Inscripciones a torneos',
            ),
        ];
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditTournamentRegistration.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Define el destino de la notificación después de guardar el registro.
     */
    public function getSavedNotificationRedirectUrl(): ?string
    {
        return session('pdf_url') ?? null;
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditTournamentRegistration.
     */
    protected function afterSave(): void
    {
        $tournamentName = $this->record->tournament?->name ?? 'el torneo';

        Mail::to(AdminNotifier::recipientEmails())
            ->send(new TournamentRegistrationNotification($this->record, 'Actualización de inscripción'));

        AdminNotifier::send(
            $this,
            $this->record,
            'modificó la inscripción de',
            'participant_names',
            "el torneo {$tournamentName}",
            false,
        );
    }
}
