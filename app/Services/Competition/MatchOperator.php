<?php

namespace App\Services\Competition;

use App\Contracts\CompetitionMatchOperator;
use Illuminate\Support\Facades\DB;

/** Plantilla transaccional común; los adaptadores implementan únicamente la persistencia de cada formato. */
abstract class MatchOperator implements CompetitionMatchOperator
{
    /** Ejecuta toda la cancelación en una transacción, incluyendo su coordinación con el marcador. */
    final public function cancel(): void
    {
        DB::transaction(fn () => $this->cancelMatch());
    }

    /** Ejecuta el reinicio y la retirada de clasificados como una única operación atómica. */
    final public function reset(): void
    {
        DB::transaction(fn () => $this->resetMatch());
    }

    /** Aplica las reglas de cancelación al modelo concreto de la partida. */
    abstract protected function cancelMatch(): void;

    /** Aplica las reglas de reinicio y dependencia al modelo concreto de la partida. */
    abstract protected function resetMatch(): void;
}
