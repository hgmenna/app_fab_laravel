<?php

namespace App\Services;

use App\Models\TournamentModality;
use Illuminate\Validation\ValidationException;

/** Aplica la política de visibilidad de zonas, fases y secciones del formato por equipos a cada canal de publicación. */
class TeamCompetitionPublication
{
    /**
     * Obtiene la configuración de publicación guardada o los valores iniciales de web y transmisión.
     *
     * @param array $state Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
    public function defaults(array $state, bool $enabled): array
    {
        return $state['publication'] ?? [
            'web_enabled' => $enabled, 'web_phase_ids' => ['zones', 'knockout'],
            'web_zone_slot_keys' => array_keys($this->slotOptions($state)), 'show_final_standings' => true,
            'enabled' => false, 'all_phases' => true, 'phase_ids' => ['zones', 'knockout'],
            'all_zone_slots' => true, 'zone_slot_keys' => [], 'final_sections' => 'both', 'rotation_seconds' => 8,
        ];
    }

    /**
     * Relaciona los horarios presentes en las zonas con sus etiquetas para los filtros de publicación.
     *
     * @param array $state Estado de competencia con zonas, enfrentamientos, grilla y configuración vigente.
     */
    public function slotOptions(array $state, array $names = []): array
    {
        return collect($state['groups'])->mapWithKeys(fn ($group) => [
            $this->slotKey($group) => $group['slot_id'] ? ($names[$group['slot_id']] ?? 'Horario '.$group['slot_id']) : 'Sin horario asignado',
        ])->all();
    }

    /**
     * Genera la clave estable de publicación de un horario, incluyendo las zonas sin horario.
     *
     * @param array $group Configuración de la zona con integrantes, confirmación y desempates.
     */
    public function slotKey(array $group): string
    {
        return $group['slot_id'] ? 'slot_'.$group['slot_id'] : 'without_slot';
    }

    /**
     * Valida y almacena la configuración de publicación sin modificar las reglas ni los resultados deportivos.
     *
     * @param array $data Valores del formulario consumidor; se validan antes de modificar la competencia.
     */
    public function save(TournamentModality $modality, array $data): void
    {
        app(TeamCompetitionService::class)->change($modality, function (&$state, $competition) use ($data): void {
            $clean = $this->defaults($state, (bool) $competition->is_public);
            foreach (['web_enabled', 'show_final_standings', 'enabled', 'all_phases', 'all_zone_slots'] as $key) {
                $clean[$key] = (bool) ($data[$key] ?? false);
            }
            foreach (['web_phase_ids', 'phase_ids', 'web_zone_slot_keys', 'zone_slot_keys'] as $key) {
                $values = array_values(array_unique(array_map('strval', $data[$key] ?? [])));
                $allowed = str_contains($key, 'phase') ? ['zones', 'knockout'] : array_keys($this->slotOptions($state));
                if (array_diff($values, $allowed)) {
                    $this->fail($key, 'La selección contiene fases u horarios que no pertenecen a esta competencia.');
                }
                $clean[$key] = $values;
            }
            $clean['final_sections'] = $data['final_sections'] ?? 'both';
            if (! in_array($clean['final_sections'], ['both', 'pairings', 'grid'], true)) {
                $this->fail('final_sections', 'Elegí el contenido de la etapa final.');
            }
            $seconds = filter_var($data['rotation_seconds'] ?? 8, FILTER_VALIDATE_INT);
            if ($seconds === false || $seconds < 4 || $seconds > 60) {
                $this->fail('rotation_seconds', 'La duración debe ser de 4 a 60 segundos.');
            }
            $clean['rotation_seconds'] = $seconds;
            if ($clean['web_enabled'] && ! count($clean['web_phase_ids'])) {
                $this->fail('web_phase_ids', 'Seleccioná al menos una fase para la web.');
            }
            if ($clean['enabled']) {
                if (! $clean['web_enabled']) {
                    $this->fail('enabled', 'Para utilizar OBS también debe estar habilitada la publicación web.');
                }
                if (! $clean['all_phases'] && (! count($clean['phase_ids']) || array_diff($clean['phase_ids'], $clean['web_phase_ids']))) {
                    $this->fail('phase_ids', 'Elegí al menos una fase que también sea visible en la web.');
                }
                if (! $clean['all_zone_slots'] && array_diff($clean['zone_slot_keys'], $clean['web_zone_slot_keys'])) {
                    $this->fail('zone_slot_keys', 'Los horarios elegidos para OBS también deben estar publicados en la web.');
                }
            }
            $state['publication'] = $clean;
            $competition->is_public = $clean['web_enabled'];
        });
    }

    /**
     * Filtra fases y zonas según la configuración de publicación del canal solicitado.
     *
     * @param array $source Estado completo de origen antes de aplicar los filtros de publicación.
     * @param array $settings Opciones de visibilidad del canal solicitado.
     */
    public function visibleState(array $source, array $settings, bool $broadcast = false): array
    {
        $state = $source;
        $phases = $settings['web_phase_ids'];
        $slots = $settings['web_zone_slot_keys'];
        if ($broadcast) {
            if (! $settings['all_phases']) {
                $phases = array_values(array_intersect($phases, $settings['phase_ids']));
            }
            if (! $settings['all_zone_slots']) {
                $slots = array_values(array_intersect($slots, $settings['zone_slot_keys']));
            }
        }
        $state['groups'] = array_values(array_filter($source['groups'], fn ($group) => $group['confirmed'] && in_array('zones', $phases, true) && in_array($this->slotKey($group), $slots, true)));
        $ids = array_column($state['groups'], 'id');
        $state['matches'] = array_values(array_filter($source['matches'], fn ($match) => in_array($match['group_id'], $ids, true)));
        if (! in_array('knockout', $phases, true)) {
            $state['knockout'] = [];
            $state['knockout_layout'] = [];
        }

        return [$state, $phases];
    }

    /**
     * Interrumpe la operación con un error de validación que puede presentar el formulario consumidor.
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
