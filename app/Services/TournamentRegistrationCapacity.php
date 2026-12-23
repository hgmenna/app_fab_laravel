<?php

namespace App\Services;

use App\Models\Tournament;
use App\Models\TournamentRegistration;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Política compartida de cupo del torneo: cada inscripción individual o de equipo ocupa una plaza. */
class TournamentRegistrationCapacity
{
    /** Cuenta plazas reservadas, excluyendo bajas, lista de espera y el registro que se modifica. */
    public function isFull(Tournament $tournament, ?int $exceptId = null): bool
    {
        if ($tournament->registration_capacity === null) {
            return false;
        }

        return $tournament->registrations()->whereNotIn('status', ['rechazado', 'denegado'])
            ->where('is_waitlisted', false)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->count() >= (int) $tournament->registration_capacity;
    }

    /** Verifica el permiso específico en la disciplina del torneo, sin concederlo por ser organizador. */
    public function mayExceed(Tournament $tournament, ?User $user): bool
    {
        return $user?->canGloballyOrForDiscipline('RegisterBeyondCapacityTournament', $tournament->discipline_id) ?? false;
    }

    /** Devuelve el estado inicial; el pago pendiente y el cupo completo impiden la aprobación automática. */
    public function defaultStatus(Tournament $tournament, ?int $exceptId = null): string
    {
        return $tournament->is_payment_enabled || $this->isFull($tournament, $exceptId) ? 'pendiente' : 'aprobado';
    }

    /** Revalida dentro del bloqueo del torneo; las altas excedentes autorizadas quedan pendientes sin ocupar plaza. */
    public function apply(TournamentRegistration $registration, ?User $user): void
    {
        $tournament = Tournament::findOrFail($registration->tournament_id);
        if (in_array($registration->status, ['rechazado', 'denegado'], true)) {
            return;
        }
        $full = $this->isFull($tournament, $registration->exists ? $registration->getKey() : null);
        if ($full) {
            if (! ($registration->exists && $registration->getRawOriginal('is_waitlisted')) && ! $this->mayExceed($tournament, $user)) {
                throw ValidationException::withMessages(['status' => 'El cupo del torneo está completo. No tenés permiso para inscribir fuera de cupo.']);
            }
            $registration->is_waitlisted = true;
            $registration->status = 'pendiente';
        } elseif ($tournament->registration_capacity !== null || $registration->is_waitlisted) {
            $registration->is_waitlisted = false;
        }
        if (! $registration->exists && blank($registration->status)) {
            $registration->status = $this->defaultStatus($tournament);
        }
        if ($tournament->is_payment_enabled && $registration->payment_status !== 'paid') {
            $registration->status = 'pendiente';
        }
    }
}
