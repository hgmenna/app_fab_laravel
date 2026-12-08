<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

/** Configuración inmutable de distancias y planificación; recibe parámetros y no conoce modalidades deportivas. */
final readonly class CompetitionPhaseConfiguration
{
    /**
     * Conserva valores ya validados por fromArray; el constructor privado impide configuraciones parciales.
     * @param array<string,int> $targets Distancia de cada partida según su clave deportiva.
     * @param int $estimatedMinutes Duración estimada por bloque, en minutos.
     * @param int $restMinutes Intervalo adicional entre bloques, en minutos.
     * @param int $tables Cantidad de mesas que pueden operar simultáneamente.
     * @param string|null $startsAt Inicio local de la fase, sin convertirlo a otro huso horario.
     */
    private function __construct(public array $targets, public int $estimatedMinutes, public int $restMinutes, public int $tables, public ?string $startsAt) {}

    /**
     * Valida una configuración de fase combinando los valores del consumidor con sus valores iniciales.
     *
     * @param  array  $values  Parámetros introducidos por el organizador.
     * @param  array  $defaults  Valores iniciales del formato; el objeto no impone distancias deportivas.
     */
    public static function fromArray(array $values, array $defaults = []): self
    {
        $data = array_replace_recursive(['targets' => [], 'estimated_minutes' => 60, 'rest_minutes' => 0, 'tables' => 1, 'starts_at' => null], $defaults, $values);
        Validator::make($data, [
            'targets' => ['array'], 'targets.*' => ['required', 'integer', 'min:1', 'max:1000000'],
            'estimated_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'rest_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'tables' => ['required', 'integer', 'min:1', 'max:1000'], 'starts_at' => ['nullable', 'date'],
        ])->validate();

        return new self(array_map('intval', $data['targets']), (int) $data['estimated_minutes'], (int) $data['rest_minutes'], (int) $data['tables'], filled($data['starts_at']) ? Carbon::parse($data['starts_at'])->format('Y-m-d H:i:s') : null);
    }

    /** Serializa los parámetros para almacenarlos en settings sin objetos ni dependencias de presentación. */
    public function toArray(): array
    {
        return ['targets' => $this->targets, 'estimated_minutes' => $this->estimatedMinutes, 'rest_minutes' => $this->restMinutes, 'tables' => $this->tables, 'starts_at' => $this->startsAt];
    }

    /** Calcula el comienzo de un bloque; el formato consumidor decide qué partidas pueden jugarse en paralelo. */
    public function startForWave(int $wave): ?string
    {
        return $this->startsAt ? Carbon::parse($this->startsAt)->addMinutes(max(0, $wave) * ($this->estimatedMinutes + $this->restMinutes))->format('Y-m-d H:i:s') : null;
    }
}
