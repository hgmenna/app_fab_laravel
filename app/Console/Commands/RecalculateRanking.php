<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Ranking5QuillasService;

/** Comando RecalculateRanking: entrada de consola para las operaciones administrativas del módulo. */
class RecalculateRanking extends Command
{
    /** Nombre del comando y definición de sus argumentos y opciones de consola. */
    protected $signature = 'ranking:recalculate';
    /** Descripción de ayuda utilizada para identificar el comando en la consola. */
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
