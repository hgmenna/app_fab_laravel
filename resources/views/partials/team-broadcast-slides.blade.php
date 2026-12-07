@include('partials.team-competition-styles')
@php($slideCount = 0)
@if(in_array('zones',$visiblePhases,true))
    @foreach($state['groups'] as $group)
        @foreach(collect($state['matches'])->where('group_id',$group['id'])->values() as $i => $match)
            <section class="team-broadcast-slide tc-root" data-team-slide="match-{{ $match['id'] }}" @if($slideCount++) hidden @endif>
                <header class="team-broadcast-heading"><div><h1>{{ $competition->tournamentModality->tournament->name }}</h1><p>{{ $group['name'] }} · {{ $slots[$group['slot_id']] ?? 'Sin horario' }}</p></div><span>Equipos · En vivo</span></header>
                <div class="team-broadcast-match">@include('partials.team-match',['encounterNumber'=>$i+1])</div>
            </section>
        @endforeach
    @endforeach
@endif
@if(in_array('knockout',$visiblePhases,true))
    @if(in_array($publication['final_sections'],['both','pairings'],true))
        @foreach($service->knockoutDisplay($state) as $i => $match)
            <section class="team-broadcast-slide tc-root" data-team-slide="match-{{ $match['id'] }}" @if($slideCount++) hidden @endif>
                <header class="team-broadcast-heading"><div><h1>{{ $competition->tournamentModality->tournament->name }}</h1><p>Eliminación directa · Enfrentamiento {{ $i+1 }}</p></div><span>Equipos · En vivo</span></header>
                <div class="team-broadcast-match">@include('partials.team-match',['encounterNumber'=>$i+1,'broadcastMatch'=>true])</div>
            </section>
        @endforeach
    @endif
    @if(in_array($publication['final_sections'],['both','grid'],true))
        <section class="team-broadcast-slide tc-root" data-team-slide="knockout-grid" @if($slideCount++) hidden @endif>
            <header class="team-broadcast-heading"><div><h1>{{ $competition->tournamentModality->tournament->name }}</h1><p>Grilla final</p></div><span>Equipos</span></header>
            @include('partials.team-knockout')
        </section>
    @endif
@endif
@php($finalRows = $showFinalStandings && in_array('knockout',$visiblePhases,true) ? $service->finalRanking($sourceState) : [])
@if(count($finalRows))
    <section class="team-broadcast-slide tc-root" data-team-slide="final-standings" @if($slideCount++) hidden @endif>
        <header class="team-broadcast-heading"><div><h1>{{ $competition->tournamentModality->tournament->name }}</h1><p>Clasificación final</p></div></header>
        <table><thead><tr><th>Puesto</th><th>Equipo</th></tr></thead><tbody>@foreach($finalRows as $row)<tr><td>{{ $row['final_place'] }}</td><td>{{ $labels[$row['id']] ?? 'Equipo' }}</td></tr>@endforeach</tbody></table>
    </section>
@endif
@if(!$slideCount)<section class="team-broadcast-slide tc-root" data-team-slide="waiting"><header class="team-broadcast-heading"><h1>{{ $competition->tournamentModality->tournament->name }}</h1></header><p>Esperando contenido publicado para la transmisión.</p></section>@endif
