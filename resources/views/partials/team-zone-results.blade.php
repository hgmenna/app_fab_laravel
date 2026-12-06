@if(!$encounter)
    <span>Sin disputar</span>
@else
    @php($teamSide = array_search($teamId, $encounter['teams'], true))
    @php($opponentSide = 1 - $teamSide)
    <div aria-label="Resultados del enfrentamiento desde el equipo de esta fila">
        @foreach(['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'] as $rubber => $rubberLabel)
            <div style="white-space:nowrap">{{ $rubberLabel }}:
                {{ $encounter['result']['scores'][$rubber][$teamSide] ?? '—' }}–{{ $encounter['result']['scores'][$rubber][$opponentSide] ?? '—' }}
            </div>
        @endforeach
        <div><strong>Puntos de set: {{ $encounter['result']['sets'][$teamSide] ?? 0 }}–{{ $encounter['result']['sets'][$opponentSide] ?? 0 }}</strong></div>
        <div><strong>Puntos encuentro:
            @if($encounter['result']['complete'] ?? false)
                {{ $encounter['result']['winner'] === $teamSide ? 3 : 0 }}
            @else
                Pendientes
            @endif
        </strong></div>
    </div>
@endif
