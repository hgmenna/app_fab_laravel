<?php

namespace App\Helpers;

/** Centraliza el formato monetario de la organización según su configuración regional. */
final class Cliente
{
    /**
     * Formatea un importe de acuerdo con la moneda y configuración del cliente.
     */
    public static function money(float|int|string|null $amount): string
    {
        return config('cliente.simbolo_moneda').' '.number_format(
            (float) $amount,
            (int) config('cliente.decimales', 2),
            (string) config('cliente.separador_decimal', ','),
            (string) config('cliente.separador_miles', '.'),
        );
    }
}
