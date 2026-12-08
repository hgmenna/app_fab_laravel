<?php

namespace App\Contracts;

/** Operaciones de una partida ya identificada y autorizada, independientes de su formato y almacenamiento. */
interface CompetitionMatchOperator
{
    /** Cancela el llamado y libera la mesa; un fallo remoto debe impedir confirmar el cambio local. */
    public function cancel(): void;

    /** Retira el resultado y sus clasificaciones dependientes únicamente cuando todavía no fueron disputadas. */
    public function reset(): void;
}
