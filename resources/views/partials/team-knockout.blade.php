@php($knockoutMatches = $service->knockoutDisplay($state))
@if(count($knockoutMatches))
<section class="tc-section"><h2>Eliminación directa</h2>
    @php($rounds = collect($knockoutMatches)->groupBy('round')->sortKeys())
    <div class="tc-scroll"><x-competition.bracket :rounds="$rounds->count()" class="tc-bracket">
        @foreach($rounds as $round => $roundMatches)
            <section class="tc-round"><h3>{{ match($roundMatches->count()) { 1=>'Final',2=>'Semifinales',4=>'Cuartos de final',8=>'Octavos de final',default=>'Ronda '.($round+1) } }}</h3><div class="tc-round-games">
                @foreach($roundMatches->values() as $roundIndex => $match)
                    <div class="tc-ko-shell">@include('partials.team-match', ['match'=>$match,'encounterNumber'=>$roundIndex+1])</div>
                @endforeach
            </div></section>
        @endforeach
    </x-competition.bracket></div>
</section>
@else
    <div class="tc-empty">A definir</div>
@endif
