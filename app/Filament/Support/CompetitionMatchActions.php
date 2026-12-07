<?php

namespace App\Filament\Support;

use Filament\Actions\Action;

final class CompetitionMatchActions
{
    public static function call(string $name): Action
    {
        return self::button($name, 'Llamar', 'heroicon-o-megaphone', 'info', 'Llamar partido');
    }

    public static function cancel(string $name): Action
    {
        return self::button($name, 'Cancelar llamado', 'heroicon-o-x-mark', 'danger', 'Cancelar llamado y liberar mesa');
    }

    public static function result(string $name): Action
    {
        return self::button($name, 'Cargar / editar resultado', 'heroicon-o-pencil-square', 'success', 'Cargar o editar resultado');
    }

    public static function retry(string $name): Action
    {
        return self::button($name, 'Reintentar envío a tablet', 'heroicon-o-device-tablet', 'info', 'Reintentar envío a tablet');
    }

    private static function button(string $name, string $label, string $icon, string $color, string $tooltip): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)->size('xs')->iconButton()->tooltip($tooltip);
    }
}
