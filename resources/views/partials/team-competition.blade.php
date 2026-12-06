<style>
.team-panel{border:1px solid #8895a866;border-radius:12px;padding:16px;margin:16px 0;overflow:auto}.team-panel h2{font-weight:800;font-size:1.25rem;margin-bottom:8px}.team-panel table{width:100%;border-collapse:collapse}.team-panel td,.team-panel th{padding:8px;text-align:left;border-bottom:1px solid #8895a844}.team-match{padding:12px;margin:10px 0;background:#8895a811;border:1px solid #8895a844;border-radius:8px}.team-muted{font-size:.9rem;opacity:.8}.team-result{font-weight:800}
</style>
<p class="team-muted">Zonas: dos individuales y un dobles a 100, relevo a 160 (40 por jugador). Se juegan los cuatro partidos. Cada victoria de cruce otorga 3 puntos de encuentro; individuales y dobles, 1 punto de set; relevo, 2.</p>
@forelse($state['groups'] as $group)
    @php($standing = $service->groupStandings($state, $group))
    <section class="team-panel">
        <h2>{{ $group['name'] }} · {{ $group['confirmed'] ? 'Definitiva' : 'Preliminar' }}</h2>
        <p>{{ $slots[$group['slot_id']] ?? 'Sin horario' }}</p>
        <table><thead><tr><th>Puesto</th><th>Equipo</th>@foreach($group['teams'] as $opponentId)<th>vs. {{ $labels[$opponentId] ?? 'Equipo' }}</th>@endforeach<th>PJ</th><th>Puntos encuentro</th><th>Puntos set</th><th>A favor</th><th>En contra</th><th>Promedio</th></tr></thead><tbody>
        @foreach($standing['rows'] as $row)
            <tr><td>{{ $row['place'] ?? '—' }}</td><td>{{ $labels[$row['id']] ?? 'Equipo no disponible' }}</td>
                @foreach($group['teams'] as $opponentId)
                    <td style="min-width:180px;vertical-align:top">
                        @if((int) $opponentId === (int) $row['id'])
                            <span aria-label="Mismo equipo">—</span>
                        @else
                            @php($encounter = collect($state['matches'])->first(fn ($item) => $item['group_id'] === $group['id'] && in_array((int) $row['id'], $item['teams'], true) && in_array((int) $opponentId, $item['teams'], true)))
                            @include('partials.team-zone-results', ['encounter' => $encounter, 'teamId' => (int) $row['id']])
                        @endif
                    </td>
                @endforeach
                <td>{{ $row['played'] }}</td><td>{{ $row['match_points'] }}</td><td>{{ $row['set_points'] }}</td><td>{{ $row['for'] }}</td><td>{{ $row['against'] }}</td><td>{{ is_infinite($row['average']) ? '∞' : number_format($row['average'], 4, ',', '.') }}</td></tr>
        @endforeach
        </tbody></table>
        @if(!$standing['resolved'] && $group['confirmed'])<p class="team-muted">Clasificación provisoria: faltan resultados o resolver un desempate reglamentario.</p>@endif
        @foreach($state['matches'] as $match)
            @if($match['group_id'] === $group['id'])
                @include('partials.team-match', ['match' => $match, 'editable' => $editable])
            @endif
        @endforeach
    </section>
@empty
    <div class="team-panel">Todavía no hay zonas. Configurá las zonas y sus equipos aprobados.</div>
@endforelse
@if(count($ranked['rows']))
<section class="team-panel"><h2>Orden general después de zonas</h2>
    <p class="team-muted">Primero los primeros de cada zona, luego los segundos y los demás puestos. Dentro de cada bloque: puntos de encuentro, puntos de set y promedio. Clasifican los dos primeros de cada zona.</p>
    @if(!$ranked['ready'])<p>Orden provisorio: faltan resultados, tiros de desempate o resolver una igualdad exacta entre zonas.</p>@endif
    <table><thead><tr><th>Orden</th><th>Equipo</th><th>Puesto zona</th><th>Puntos encuentro</th><th>Puntos set</th><th>Promedio</th></tr></thead><tbody>
    @foreach($ranked['rows'] as $index => $row)<tr><td>{{ $ranked['ready'] ? $index + 1 : '—' }}</td><td>{{ $labels[$row['id']] ?? 'Equipo' }}</td><td>{{ $row['group_place'] }}</td><td>{{ $row['match_points'] }}</td><td>{{ $row['set_points'] }}</td><td>{{ is_infinite($row['average']) ? '∞' : number_format($row['average'], 4, ',', '.') }}</td></tr>@endforeach
    </tbody></table>
</section>
@endif
@if(count($state['knockout']))
<section class="team-panel"><h2>Eliminación directa</h2>
    <p class="team-muted">Individuales y dobles a 120; relevo a 200 (50 por jugador). Con 3–0 no se juega el relevo. En otro caso es obligatorio. Orden: Individual 1, Individual 2, Dobles y Relevo; desde cuartos, coordinar la misma etapa de todos los cruces en simultáneo.</p>
    @foreach($state['knockout'] as $match)
        <h3>Ronda {{ $match['round'] + 1 }}</h3>
        @include('partials.team-match', ['match' => $match, 'editable' => $editable])
    @endforeach
</section>
@endif
@php($finalRows = $service->finalRanking($state))
@if(count($finalRows))
<section class="team-panel"><h2>Clasificación final</h2><table><thead><tr><th>Puesto</th><th>Equipo</th></tr></thead><tbody>
@foreach($finalRows as $row)<tr><td>{{ $row['final_place'] }}</td><td>{{ $labels[$row['id']] ?? 'Equipo' }}</td></tr>@endforeach
</tbody></table><p class="team-muted">Los semifinalistas perdedores comparten el tercer puesto. No hay partido por el tercer puesto.</p></section>
@endif
