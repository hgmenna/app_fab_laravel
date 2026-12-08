<?php

namespace App\Filament\Support;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;

/** Construye campos operativos comunes sin conocer el formato deportivo ni su persistencia. */
final class CompetitionMatchFields
{
    /**
     * Construye el horario de una partida con precisión de minutos y selector uniforme.
     *
     * @param  string  $name  Clave del campo en el estado del formulario del consumidor.
     * @param  string  $label  Etiqueta visible, independiente de la modalidad del torneo.
     * @param  bool  $required  Indica si el flujo permite dejar la partida sin programar.
     */
    public static function startsAt(string $name, string $label, bool $required = false): DateTimePicker
    {
        return DateTimePicker::make($name)->label($label)->seconds(false)->native(false)->required($required);
    }

    /**
     * Construye una distancia parametrizada para cualquier formato de competencia.
     * @param string $name Ruta del campo en el estado del formulario consumidor.
     * @param string $label Etiqueta visible del objetivo deportivo.
     * @param int $step Incremento del control; el servicio valida las restricciones deportivas, como múltiplos de cuatro.
     */
    public static function points(string $name, string $label = 'Puntos por set', int $step = 1): TextInput
    {
        return TextInput::make($name)->label($label)->numeric()->integer()->minValue(1)->maxValue(1000000)->step($step)->required();
    }

    /** Construye la duración de una partida en minutos; el consumidor decide si es obligatoria. */
    public static function estimatedMinutes(string $name = 'estimated_minutes', bool $required = false): TextInput
    {
        return TextInput::make($name)->label('Duración por partido')->suffix('min')->numeric()->integer()->minValue(1)->maxValue(1440)->required($required);
    }

    /** Construye el descanso entre partidas, con cero como ausencia de descanso adicional. */
    public static function restMinutes(string $name = 'rest_minutes'): TextInput
    {
        return TextInput::make($name)->label('Descanso entre partidos')->suffix('min')->numeric()->integer()->minValue(0)->maxValue(1440)->default(0);
    }

    /** Construye la capacidad de mesas de una fase sin asignar una mesa a ninguna partida. */
    public static function tables(string $name = 'tables', bool $required = false): TextInput
    {
        return TextInput::make($name)->label('Mesas disponibles')->numeric()->integer()->minValue(1)->maxValue(1000)->required($required);
    }
}
