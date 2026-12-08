<?php

namespace App\Console\Commands;

use App\Services\AnnualMembershipService;
use Illuminate\Console\Command;

/** Comando ExpireAnnualMemberships: entrada de consola para las operaciones administrativas del módulo. */
class ExpireAnnualMemberships extends Command
{
    protected $signature = 'memberships:expire-overdue';

    protected $description = 'Inhabilita jugadores que no renovaron su membresía antes del cierre de su disciplina';

    /**
     * Ejecuta el comando ExpireAnnualMemberships y comunica su resultado por la consola.
     */
    public function handle(AnnualMembershipService $service): int
    {
        $count = $service->expireOverdue();
        $this->info("Jugadores inhabilitados: {$count}");

        return self::SUCCESS;
    }
}
