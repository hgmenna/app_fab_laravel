@if(!$encounter)
    <span>Sin disputar</span>
@else
    @php($teamSide = array_search($teamId, $encounter['teams'], true))
    @php($opponentSide = 1 - $teamSide)
    <div class="competition-result-list" aria-label="Resultados del enfrentamiento desde el equipo de esta fila">
        @foreach(['single_1' => 'Individual A', 'single_2' => 'Individual B', 'double' => 'Parejas', 'relay' => 'Relevo'] as $rubber => $rubberLabel)
            <x-competition.result-line :label="$rubberLabel.':'" :points="[$encounter['result']['scores'][$rubber][$teamSide] ?? null, $encounter['result']['scores'][$rubber][$opponentSide] ?? null]" :target="\App\Services\TeamFivePinsRules::target($rubber, false, $encounter['targets'] ?? [])" confirmed />
        @endforeach
        <x-competition.result-line label="PF · PC" :points="[$encounter['result']['sets'][$teamSide] ?? null, $encounter['result']['sets'][$opponentSide] ?? null]" total />
    </div>
@endif
