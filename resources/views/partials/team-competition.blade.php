@include('partials.team-competition-styles')
@php($tabScope = 'team-competition-'.($competition?->id ?? 'setup'))
@php($activePhase = $activePhase ?? 'zones')
@php($activeZone = $activeZone ?? ($state['groups'][0]['id'] ?? null))
<div class="tc-root" data-team-competition-tabs="{{ $tabScope }}" data-team-navigation="{{ $editable ? 'server' : 'public' }}">
<nav class="tc-tabs tc-phase-tabs" role="tablist" aria-label="Fases del torneo">
    <button type="button" role="tab" id="{{ $tabScope }}-tab-zones" aria-controls="{{ $tabScope }}-zones" aria-selected="{{ $activePhase === 'zones' ? 'true' : 'false' }}" data-team-phase="zones" @if($editable) wire:click="selectTeamPhase('zones')" @else wire:ignore.self @endif>Fase de zonas</button>
    <button type="button" role="tab" id="{{ $tabScope }}-tab-knockout" aria-controls="{{ $tabScope }}-knockout" aria-selected="{{ $activePhase === 'knockout' ? 'true' : 'false' }}" data-team-phase="knockout" @if($editable) wire:click="selectTeamPhase('knockout')" @else wire:ignore.self @endif>Eliminación · Grilla final</button>
</nav>
<div role="tabpanel" id="{{ $tabScope }}-zones" aria-labelledby="{{ $tabScope }}-tab-zones" data-team-phase-panel="zones" @if(!$editable) wire:ignore.self @endif @if($activePhase !== 'zones') hidden @endif>
@if(count($state['groups']))
<nav class="tc-tabs tc-zone-tabs" role="tablist" aria-label="Zonas de la fase">
    @foreach($state['groups'] as $group)
        <button type="button" role="tab" id="{{ $tabScope }}-tab-{{ $group['id'] }}" aria-controls="{{ $tabScope }}-zone-{{ $group['id'] }}" aria-selected="{{ $activeZone === $group['id'] ? 'true' : 'false' }}" data-team-zone="{{ $group['id'] }}" wire:key="zone-tab-{{ $group['id'] }}" @if($editable) wire:click="selectTeamZone('{{ $group['id'] }}')" @else wire:ignore.self @endif>{{ $group['name'] }}</button>
    @endforeach
</nav>
@endif
<p class="team-muted">Zonas: dos individuales y un dobles a 100, relevo a 160 (40 por jugador). Se juegan los cuatro partidos. Cada victoria de cruce otorga 3 puntos de encuentro; individuales y dobles, 1 punto de set; relevo, 2.</p>
@forelse($state['groups'] as $group)
    @php($standing = $service->groupStandings($state, $group))
    <section class="tc-zone" id="{{ $tabScope }}-zone-{{ $group['id'] }}" role="tabpanel" aria-labelledby="{{ $tabScope }}-tab-{{ $group['id'] }}" data-team-zone-panel="{{ $group['id'] }}" wire:key="zone-panel-{{ $group['id'] }}" @if(!$editable) wire:ignore.self @endif @if($activeZone !== $group['id']) hidden @endif>
        <div class="tc-heading"><div><h2>{{ $group['name'] }}</h2><p class="tc-caption">{{ $slots[$group['slot_id']] ?? 'Sin horario' }} · {{ count($group['teams']) }} equipos · Todos contra todos</p></div><span class="tc-pill">{{ $group['confirmed'] ? 'Definitiva' : 'Preliminar' }}</span></div>
        <div class="tc-encounters">
            @foreach(collect($state['matches'])->where('group_id', $group['id'])->values() as $encounterIndex => $match)
                @include('partials.team-match', ['match' => $match, 'editable' => $editable, 'encounterNumber' => $encounterIndex + 1])
            @endforeach
        </div>
        @if(!$group['confirmed'])<div class="tc-empty">{{ collect($group['teams'])->map(fn ($id) => $labels[$id] ?? 'Equipo')->implode(' · ') ?: 'Zona vacía: agregá equipos desde Zonas.' }}</div>@endif
        <details wire:ignore.self wire:key="team-zone-table-{{ $group['id'] }}"><summary>Cuadro de resultados y clasificación de la zona</summary><div class="tc-scroll">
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
        </div></details>
    </section>
@empty
    <div class="tc-empty">Todavía no hay zonas. Configurá las zonas y sus equipos aprobados.</div>
@endforelse
@if(count($ranked['rows']))
<section class="tc-section"><details wire:ignore.self wire:key="team-general-ranking"><summary>Orden general después de zonas</summary><div class="tc-scroll">
    <p class="team-muted">Primero los primeros de cada zona, luego los segundos y los demás puestos. Dentro de cada bloque: puntos de encuentro, puntos de set y promedio. Clasifican los dos primeros de cada zona.</p>
    @if(!$ranked['ready'])<p>Orden provisorio: faltan resultados, tiros de desempate o resolver una igualdad exacta entre zonas.</p>@endif
    <table><thead><tr><th>Orden</th><th>Equipo</th><th>Puesto zona</th><th>Puntos encuentro</th><th>Puntos set</th><th>Promedio</th></tr></thead><tbody>
    @foreach($ranked['rows'] as $index => $row)<tr><td>{{ $ranked['ready'] ? $index + 1 : '—' }}</td><td>{{ $labels[$row['id']] ?? 'Equipo' }}</td><td>{{ $row['group_place'] }}</td><td>{{ $row['match_points'] }}</td><td>{{ $row['set_points'] }}</td><td>{{ is_infinite($row['average']) ? '∞' : number_format($row['average'], 4, ',', '.') }}</td></tr>@endforeach
    </tbody></table>
</div></details></section>
@endif
</div>
<div role="tabpanel" id="{{ $tabScope }}-knockout" aria-labelledby="{{ $tabScope }}-tab-knockout" data-team-phase-panel="knockout" @if(!$editable) wire:ignore.self @endif @if($activePhase !== 'knockout') hidden @endif>
@php($knockoutMatches = $service->knockoutDisplay($state))
@if(count($knockoutMatches))
<section class="tc-section"><h2>Eliminación directa</h2>
    @if(!count($state['knockout']))<p class="team-muted">La grilla se completará con los clasificados al finalizar las zonas y resolver los desempates. @if($state['knockout_auto_paused'] ?? false)El armado está en revisión; se puede completar desde Eliminación y desempates.@endif</p>@endif
    <p class="team-muted">Individuales y dobles a 120; relevo a 200 (50 por jugador). Con 3–0 no se juega el relevo. En otro caso es obligatorio. Orden: Individual 1, Individual 2, Dobles y Relevo; desde cuartos, coordinar la misma etapa de todos los cruces en simultáneo.</p>
    @php($rounds = collect($knockoutMatches)->groupBy('round')->sortKeys())
    <div class="tc-scroll"><div class="tc-bracket" style="grid-template-columns:repeat({{ $rounds->count() }},21rem)">
        @foreach($rounds as $round => $roundMatches)
            <section class="tc-round"><h3>{{ match($roundMatches->count()) { 1 => 'Final', 2 => 'Semifinales', 4 => 'Cuartos de final', 8 => 'Octavos de final', default => 'Ronda '.($round + 1) } }}</h3><div class="tc-round-games">
                @foreach($roundMatches->values() as $roundIndex => $match)
                    <div class="tc-ko-shell">@include('partials.team-match', ['match' => $match, 'editable' => $editable, 'encounterNumber' => $roundIndex + 1])</div>
                @endforeach
            </div></section>
        @endforeach
    </div></div>
</section>
@else
    <div class="tc-empty">Configurá las zonas para dibujar la grilla final según la cantidad de clasificados.</div>
@endif
@php($finalRows = $service->finalRanking($state))
@if(count($finalRows))
<section class="tc-section"><h2>Clasificación final</h2><table><thead><tr><th>Puesto</th><th>Equipo</th></tr></thead><tbody>
@foreach($finalRows as $row)<tr><td>{{ $row['final_place'] }}</td><td>{{ $labels[$row['id']] ?? 'Equipo' }}</td></tr>@endforeach
</tbody></table><p class="team-muted">Los semifinalistas perdedores comparten el tercer puesto. No hay partido por el tercer puesto.</p></section>
@endif
</div>
</div>
@if(!$editable)
    @once
        <script src="{{ asset('fab-team-competition.js') }}?v={{ filemtime(public_path('fab-team-competition.js')) }}" defer></script>
    @endonce
@endif
