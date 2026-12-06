<div class="team-match">
    <p><strong>{{ $labels[$match['teams'][0]] ?? 'A definir' }} — {{ $labels[$match['teams'][1]] ?? 'A definir' }}</strong></p>
    @if($match['bye'] ?? false)<p>Avance por lugar libre.</p>
    @else
        @if(!isset($match['lineups']))<p><strong>Formaciones pendientes: definir ambos equipos antes de disputar el enfrentamiento.</strong></p>
        @else
            @foreach([0,1] as $side)
                <p class="team-muted"><strong>{{ $labels[$match['teams'][$side]] ?? 'Equipo' }}</strong> ·
                Individual A: {{ $playerNames[$match['lineups'][$side][0]] ?? '—' }} ·
                Individual B: {{ $playerNames[$match['lineups'][$side][1]] ?? '—' }} ·
                Parejas: {{ $playerNames[$match['lineups'][$side][2]] ?? '—' }} / {{ $playerNames[$match['lineups'][$side][3]] ?? '—' }} ·
                Relevo: {{ collect(array_slice($match['lineups'][$side], 4))->map(fn ($id) => $playerNames[$id] ?? '—')->implode(' → ') }}</p>
            @endforeach
        @endif
        <p class="team-result">Puntos de set: {{ $match['result']['sets'][0] ?? 0 }} — {{ $match['result']['sets'][1] ?? 0 }} · {{ ($match['result']['complete'] ?? false) ? 'Finalizado' : 'Pendiente / en curso' }}</p>
        @foreach(['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'] as $key => $label)
            <span style="display:inline-block;margin-right:16px">{{ $label }}: {{ $match['result']['scores'][$key][0] ?? '—' }} / {{ $match['result']['scores'][$key][1] ?? '—' }}
                @if(isset($match['schedule'][$key])) · Mesa {{ $match['schedule'][$key]['table'] }} · {{ \Carbon\Carbon::parse($match['schedule'][$key]['starts_at'])->format('d/m/Y H:i') }} @endif
            </span>
            @if(isset($match['markers'][$key]))<small>Marcador: {{ ['pending' => 'envío pendiente', 'sent' => 'enviado', 'imported' => 'resultado importado', 'cancelled' => 'cancelado'][$match['markers'][$key]['status']] ?? 'pendiente' }}</small>@endif
        @endforeach
        @if($editable && count(array_filter($match['teams'])) === 2)
            <div style="margin-top:10px">{{ ($this->teamResultAction)(['match' => $match['id']]) }}</div>
            <div style="margin-top:10px">{{ ($this->teamMarkerAction)(['match' => $match['id']]) }} {{ ($this->cancelTeamMarkerAction)(['match' => $match['id']]) }}</div>
        @endif
        @if($editable)<div style="margin-top:10px">{{ ($this->teamScheduleAction)(['match' => $match['id']]) }}</div>@endif
    @endif
</div>
