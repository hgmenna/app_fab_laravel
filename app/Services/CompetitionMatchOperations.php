<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Política común de operaciones de partida; recibe estados normalizados y no conoce tablas ni modalidades. */
final class CompetitionMatchOperations
{
    /** Indica si una partida tiene un llamado o juego que puede cancelarse. */
    public static function canCancel(string $status): bool
    {
        return in_array($status, ['called', 'in_progress'], true);
    }

    /** Indica si existe juego o resultado para reiniciar; un pase libre no es una partida disputada. */
    public static function canReset(string $status, bool $bye = false): bool
    {
        return ! $bye && in_array($status, ['in_progress', 'completed'], true);
    }

    /** Valida la operación usando $field como clave del formulario consumidor. */
    public static function assertResettable(string $status, bool $bye = false, string $field = 'match'): void
    {
        if (! self::canReset($status, $bye)) {
            throw ValidationException::withMessages([$field => 'Solamente se pueden reiniciar partidos con resultados cargados.']);
        }
    }

    /** Impide invalidar resultados cuyo destino ya fue llamado o disputado, independientemente del formato. */
    public static function assertDependentsUnplayed(bool $started, string $field = 'match'): void
    {
        if ($started) {
            throw ValidationException::withMessages([$field => 'Revisá primero los partidos posteriores que ya fueron llamados o iniciados.']);
        }
    }
}
