@php
    if (!isset($tournamentInfo)) {
        $tournament = $this->record;
        $start = $tournament->start_date;
        $end = $tournament->end_date;
        $logoPath = $tournament->publicationLogoPath();
        $tournamentInfo = [
            'name' => $tournament->name,
            'venue' => $tournament->venueName(),
            'date' => $start ? ($end && !$end->isSameDay($start) ? $start->format(config('cliente.formato_fecha')).' al '.$end->format(config('cliente.formato_fecha')) : $start->format(config('cliente.formato_fecha'))) : 'Sin fecha',
            'type' => $tournament->type?->name ?? 'Sin tipo',
            'official' => $tournament->type?->is_official ? 'Oficial' : 'No oficial',
            'modality' => $tournament->tournamentModalities->pluck('modality.name')->filter()->implode(', ') ?: 'Sin modalidad',
            'logo' => $logoPath ? \Illuminate\Support\Facades\Storage::disk('public_path')->url($logoPath) : null,
        ];
    }
@endphp
<section class="fq-tournament-info" id="fq-tournament-info">
    @if($tournamentInfo['logo'])<img class="fq-tournament-logo" src="{{ $tournamentInfo['logo'] }}" alt="Logo del torneo">@endif
    <div class="fq-info-item"><small>Torneo</small><strong>{{ $tournamentInfo['name'] }}</strong></div>
    <div class="fq-info-item"><small>Sede</small><strong>{{ $tournamentInfo['venue'] }}</strong></div>
    <div class="fq-info-item"><small>Fecha</small><strong>{{ $tournamentInfo['date'] }}</strong></div>
    <div class="fq-info-item"><small>Tipo</small><strong>{{ $tournamentInfo['type'] }} · {{ $tournamentInfo['official'] }}</strong></div>
    <div class="fq-info-item"><small>Modalidad</small><strong>{{ $tournamentInfo['modality'] }}</strong></div>
</section>
