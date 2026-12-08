<?php

namespace App\View\Components\Competition;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** Modelo de presentación del puntaje compartido por todos los formatos y canales; no calcula resultados deportivos. */
class Score extends Component
{
    /** Indica si el puntaje debe usar la presentación de resultado ganador. */
    public bool $isWinner;

    /** Indica si el puntaje corresponde a una partida que continúa en juego. */
    public bool $isLive;

    /**
     * Resuelve las variantes de presentación a partir del puntaje, objetivo y estado recibidos; permite un ganador explícito para totales de encuentro.
     */
    public function __construct(
        public int|string|null $points = null,
        ?int $target = null,
        bool $confirmed = false,
        bool $live = false,
        ?bool $winner = null,
    ) {
        $this->isWinner = $winner ?? ($confirmed && $points !== null && $target !== null && (int) $points === $target);
        $this->isLive = $live && ! $confirmed;
    }

    /**
     * Entrega la plantilla del componente con su estado de presentación actual.
     */
    public function render(): View
    {
        return view('components.competition.score');
    }
}
