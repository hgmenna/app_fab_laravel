<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Ranking5QuillasService;

/** Comando RecalculateRanking: entrada de consola para las operaciones administrativas del módulo. */
class RecalculateRanking extends Command
{
    protected $signature = 'ranking:recalculate';
    protected $description = 'Recalcula el ranking nacional de 5 Quillas';

    /**
     * Ejecuta el comando RecalculateRanking y comunica su resultado por la consola.
     */
    public function handle(Ranking5QuillasService $service)
    {
        $service->recalculate();
        $this->info('Ranking recalculado correctamente.');
    }
}
