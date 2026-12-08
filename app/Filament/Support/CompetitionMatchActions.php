<?php

namespace App\Filament\Support;

use Filament\Actions\Action;

/** Construye controles comunes de partida; no decide permisos, reglas deportivas ni persistencia. */
final class CompetitionMatchActions
{
    /**
     * Construye el control común para llamar una partida; $name identifica la acción en el componente consumidor.
     */
    public static function call(string $name): Action
    {
        return self::button($name, 'Llamar', 'heroicon-o-megaphone', 'info', 'Llamar partido');
    }

    /**
     * Construye el control común de cancelación; el consumidor conserva autorización, confirmación y liberación de mesa.
     */
    public static function cancel(string $name): Action
    {
        return self::button($name, 'Cancelar llamado', 'heroicon-o-x-mark', 'danger', 'Cancelar llamado y liberar mesa');
    }

    /**
     * Construye el control común de resultados; la modalidad agrega los campos y validaciones deportivas correspondientes.
     */
    public static function result(string $name): Action
    {
        return self::button($name, 'Cargar / editar resultado', 'heroicon-o-pencil-square', 'success', 'Cargar o editar resultado');
    }

    /**
     * Construye el control común de reintento identificado por el nombre de acción de la página consumidora.
     */
    public static function retry(string $name): Action
    {
        return self::button($name, 'Reintentar envío a tablet', 'heroicon-o-device-tablet', 'info', 'Reintentar envío a tablet');
    }

    /** Crea el control de programación; $name identifica la acción en cada página Livewire. */
    public static function schedule(string $name): Action
    {
        return self::button($name, 'Informar horario', 'heroicon-o-clock', 'primary', 'Informar o modificar el horario de esta partida');
    }

    /** Crea el reinicio con la misma confirmación para todos los formatos; el adaptador ejecuta la persistencia. */
    public static function reset(string $name): Action
    {
        return self::button($name, 'Reiniciar partido', 'heroicon-o-arrow-path', 'danger', 'Reiniciar partido')
            ->requiresConfirmation()->modalHeading('Reiniciar partido')
            ->modalDescription('Se eliminará el resultado y el partido volverá al estado No jugado. Esta acción también retira a los jugadores de los cruces posteriores que todavía no comenzaron.');
    }

    /**
     * Aplica etiqueta, icono, color, tamaño y ayuda uniformes; el consumidor agrega su formulario y ejecución.
     */
    private static function button(string $name, string $label, string $icon, string $color, string $tooltip): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)->size('xs')->iconButton()->tooltip($tooltip);
    }
}
