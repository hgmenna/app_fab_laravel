<?php

namespace App\Filament\Resources\TournamentRegistrations\Pages;

use App\Filament\Resources\TournamentRegistrations\TournamentRegistrationResource;
use App\Mail\TournamentRegistrationNotification;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Mail;

/** Componente administrativo CreateTournamentRegistration integrado al ciclo de vida y autorización de Filament. */
class CreateTournamentRegistration extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentRegistrationResource::class;

    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Nueva Inscripcion';

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateTournamentRegistration.
     */
    protected function getRedirectUrl(): string
    {
        return TournamentRegistrationResource::paymentOrderUrl($this->record)
            ?? $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateTournamentRegistration.
     */
    protected function afterCreate(): void
    {
        // Obtenemos el nombre del torneo dinámicamente para el contexto
        $tournamentName = $this->record->tournament?->name ?? 'el torneo';

        Mail::to(AdminNotifier::recipientEmails())
            ->send(new TournamentRegistrationNotification($this->record, 'Nueva inscripcion'));

        AdminNotifier::send(
            $this,
            $this->record,
            'inscribió a',
            'participant_names',
            "el torneo {$tournamentName}",             // Recurso relacionado personalizado
            false,
        );
    }

    /**
     * Define el destino de la notificación después de guardar el registro.
     */
    public function getSavedNotificationRedirectUrl(): ?string
    {
        return session('pdf_url') ?? null;
    }
}
