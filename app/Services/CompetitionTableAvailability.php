<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Política compartida: la configuración define las mesas físicas y el marcador sólo aporta ocupación y vínculo. */
final class CompetitionTableAvailability
{
    /**
     * Lista mesas configuradas libres, incluidas las que no tienen tablet.
     *
     * @param  int  $count  Capacidad configurada del torneo o bloque de competencia.
     * @param  array<int>  $occupied  Reservas vigentes del torneo, sin la partida actual.
     * @param  array{linked:array<int>,available:array<int>,unlinked?:array<int>}|null  $marker  Estado remoto; nunca amplía ni reduce la capacidad física.
     * @return array<int,string> Opciones numeradas del uno a la capacidad configurada.
     */
    public static function options(int $count, array $occupied = [], ?array $marker = null): array
    {
        $blocked = array_unique([...$occupied, ...array_diff($marker['linked'] ?? [], $marker['available'] ?? [])]);
        $options = [];
        for ($number = 1; $number <= $count; $number++) {
            if (! in_array($number, $blocked, true)) {
                $options[$number] = 'Mesa '.$number;
            }
        }

        return $options;
    }

    /** Valida nuevamente el rango configurado y la ocupación remota antes de reservar una mesa bajo bloqueo del torneo. */
    public static function assertUsable(int $count, int $number, ?array $marker = null, string $field = 'table_number'): void
    {
        if ($number < 1 || $number > $count) {
            throw ValidationException::withMessages([$field => 'Seleccioná una mesa dentro de la cantidad configurada para el torneo.']);
        }
        if (! isset(self::options($count, [], $marker)[$number])) {
            throw ValidationException::withMessages([$field => 'La mesa ya no está disponible en el marcador del club.']);
        }
    }

    /** Decide el envío automático únicamente para la mesa elegida, independientemente de la cantidad de tablets del club. */
    public static function hasTablet(int $number, ?array $marker): bool
    {
        return in_array($number, $marker['linked'] ?? [], true);
    }
}
