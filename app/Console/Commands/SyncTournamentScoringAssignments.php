<?php

namespace App\Console\Commands;

use App\Models\TournamentType;
use App\Services\TournamentScoringService;
use Illuminate\Console\Command;

/** Comando SyncTournamentScoringAssignments: entrada de consola para las operaciones administrativas del módulo. */
class SyncTournamentScoringAssignments extends Command
{
    /** Nombre del comando y definición de sus argumentos y opciones de consola. */
    protected $signature = 'tournaments:sync-scoring {--type= : ID del tipo de torneo}';

    /** Descripción de ayuda utilizada para identificar el comando en la consola. */
    protected $description = 'Sincroniza las puntuaciones asignadas con las tablas vigentes de los tipos de torneo';

    /**
     * Ejecuta el comando SyncTournamentScoringAssignments y comunica su resultado por la consola.
     */
    public function handle(TournamentScoringService $service): int
    {
        $query = TournamentType::query()
            ->where('assigns_points', true)
            ->orderBy('id');

        if ($this->option('type')) {
            $query->whereKey((int) $this->option('type'));
        }

        $types = $query->get();

        if ($types->isEmpty()) {
            $this->warn('No se encontraron tipos de torneo para sincronizar.');

            return self::SUCCESS;
        }

        foreach ($types as $type) {
            $service->synchronizeTypeAssignments($type);
            $this->line("Sincronizado: {$type->name}");
        }

        $this->info('Las puntuaciones quedaron sincronizadas correctamente.');

        return self::SUCCESS;
    }
}
