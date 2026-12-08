<?php

namespace App\Exceptions;

use App\Services\TournamentRegulationEvaluation;
use RuntimeException;

/** Transporta los conflictos reglamentarios que impiden guardar un torneo y el contexto de autorización de excepciones. */
class TournamentRegulationBlockedException extends RuntimeException
{
    /**
     * Adjunta la evaluación y la condición de superadministrador para presentar las acciones de resolución permitidas.
     */
    public function __construct(
        public readonly TournamentRegulationEvaluation $evaluation,
        public readonly bool $isSuperAdmin,
        string $message = 'El torneo incumple una o más reglas reglamentarias.',
    ) {
        parent::__construct($message);
    }
}
