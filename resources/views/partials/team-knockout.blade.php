@php($knockoutMatches = $service->knockoutDisplay($state))
@if(count($knockoutMatches))
<section class="tc-section"><h2>Eliminación directa</h2>
    @if(!count($state['knockout']))<p class="team-muted">La grilla se completará con los clasificados al finalizar las zonas y resolver los desempates.</p>@endif
    <p class="team-muted">Individuales y parejas a 120 · Relevo a 200 · Con 3–0 no se disputa el relevo.</p>
    @php($rounds = collect($knockoutMatches)->groupBy('round')->sortKeys())
    <div class="tc-scroll"><div class="tc-bracket" style="grid-template-columns:repeat({{ $rounds->count() }},21rem)">
        @foreach($rounds as $round => $roundMatches)
            <section class="tc-round"><h3>{{ match($roundMatches->count()) { 1=>'Final',2=>'Semifinales',4=>'Cuartos de final',8=>'Octavos de final',default=>'Ronda '.($round+1) } }}</h3><div class="tc-round-games">
                @foreach($roundMatches->values() as $roundIndex => $match)
                    <div class="tc-ko-shell">@include('partials.team-match', ['match'=>$match,'encounterNumber'=>$roundIndex+1])</div>
                @endforeach
            </div></section>
        @endforeach
    </div></div>
</section>
@else
    <div class="tc-empty">{{ $editable ? 'Configurá las zonas para dibujar la grilla final.' : 'La grilla final todavía no está disponible.' }}</div>
@endif
