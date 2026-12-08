<?php

namespace App\Services;

use App\Models\Tournament;
use Illuminate\Support\Facades\Storage;

/** Prepara la identidad pública del torneo con una estructura común para todos los formatos de competencia. */
class CompetitionPublicPresentation
{
    /**
     * Prepara los datos comunes de identidad, sede, fechas, modalidad y logo para la vista pública del torneo.
     */
    public function tournamentInfo(Tournament $tournament): array
    {
        $logo = $tournament->publicationLogoPath();
        $start = $tournament->start_date;
        $end = $tournament->end_date;

        return [
            'name' => $tournament->name,
            'venue' => $tournament->venueName(),
            'date' => $start
                ? ($end && ! $end->isSameDay($start)
                    ? $start->format(config('cliente.formato_fecha')).' al '.$end->format(config('cliente.formato_fecha'))
                    : $start->format(config('cliente.formato_fecha')))
                : 'Sin fecha',
            'type' => $tournament->type?->name ?? 'Sin tipo',
            'official' => $tournament->type?->is_official ? 'Oficial' : 'No oficial',
            'modality' => $tournament->tournamentModalities->pluck('modality.name')->filter()->implode(', ') ?: 'Sin modalidad',
            'logo' => $logo ? Storage::disk('public_path')->url($logo) : null,
        ];
    }
}
