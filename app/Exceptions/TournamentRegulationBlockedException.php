<?php

namespace App\Exceptions;

use App\Services\TournamentRegulationEvaluation;
use RuntimeException;

/** Componente TournamentRegulationBlockedException del módulo Exceptions: encapsula su responsabilidad dentro de la aplicación. */
class TournamentRegulationBlockedException extends RuntimeException
{
    /**
     * Recibe las dependencias del contenedor; no consulta ni modifica la competencia al construir el servicio.
     */
    public function __construct(
        public readonly TournamentRegulationEvaluation $evaluation,
        public readonly bool $isSuperAdmin,
        string $message = 'El torneo incumple una o más reglas reglamentarias.',
    ) {
        parent::__construct($message);
    }
}
