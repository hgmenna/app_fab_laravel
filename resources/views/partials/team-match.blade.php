@php
    $knockout = isset($match['round']);
    $compactKnockout = $knockout && !$editable && !($broadcastMatch ?? false);
    $hasTeams = count(array_filter($match['teams'])) === 2;
    $completed = $match['result']['complete'] ?? false;
    $called = collect($match['calls'] ?? [])->contains(fn ($call, $key) => ($call['status'] ?? '') === 'called' && !isset($match['result']['scores'][$key][0]));
    $sent = collect($match['markers'] ?? [])->contains(fn ($item) => in_array($item['status'], ['pending', 'sent'], true));
    $live = collect($match['markers'] ?? [])->contains(fn ($item) => ($liveScores[$item['id']]['status'] ?? '') === 'in_progress');
    $started = collect($match['result']['scores'] ?? [])->contains(fn ($pair) => isset($pair[0]));
    $status = $completed ? 'Finalizado' : ($live ? 'En juego' : (($called || $sent) ? 'Llamado' : ($started ? 'En curso' : 'Pendiente')));
    $statusClass = $completed ? 'done' : ($live ? 'live' : (($called || $sent) ? 'called' : ''));
@endphp
<article class="tc-match {{ $completed ? 'is-completed' : ($live ? 'is-live' : (($called || $sent) ? 'is-called' : '')) }}" wire:key="team-encounter-{{ $match['id'] }}">
    <div class="tc-match-top">
        <div class="tc-match-meta"><span>Enfrentamiento {{ $encounterNumber ?? '' }}</span><span class="tc-pill {{ $statusClass }}">{{ ($match['preview'] ?? false) ? 'Esperando clasificación' : (($match['bye'] ?? false) ? 'Avance por libre' : $status) }}</span></div>
        <div class="tc-versus"><strong>{{ $labels[$match['teams'][0]] ?? ($match['seed_labels'][0] ?? (($match['bye'] ?? false) ? 'LIBRE' : 'A definir')) }}</strong><span class="tc-aggregate">{{ ($match['preview'] ?? false) ? '—' : ($match['result']['sets'][0] ?? 0) }} – {{ ($match['preview'] ?? false) ? '—' : ($match['result']['sets'][1] ?? 0) }}</span><strong>{{ $labels[$match['teams'][1]] ?? ($match['seed_labels'][1] ?? (($match['bye'] ?? false) ? 'LIBRE' : 'A definir')) }}</strong></div>
        @if($completed && !($match['bye'] ?? false))<p class="tc-caption">Puntos de encuentro: {{ $match['result']['winner'] === 0 ? 3 : 0 }} – {{ $match['result']['winner'] === 1 ? 3 : 0 }}</p>@endif
    </div>
    @if($match['preview'] ?? false)
        @if($editable)<div class="tc-match-tools">@foreach(\App\Services\TeamFivePinsRules::RUBBERS as $plannedRubber){{ ($this->teamScheduleAction)(['match' => $match['id'], 'rubber' => $plannedRubber]) }}@endforeach</div>@endif
        @foreach($match['schedule'] ?? [] as $plannedRubber => $planning)
            <div class="tc-caption" style="padding:.3rem .8rem">{{ ['single_1'=>'Individual A','single_2'=>'Individual B','double'=>'Parejas','relay'=>'Relevo'][$plannedRubber] }} @if(isset($planning['table']))· Mesa {{ $planning['table'] }}@endif · {{ \Carbon\Carbon::parse($planning['starts_at'])->format('d/m H:i') }}</div>
        @endforeach
    @endif
    @if(!($match['bye'] ?? false) && !($match['preview'] ?? false))
        @if($compactKnockout)<details class="tc-ko-details" wire:ignore.self wire:key="team-knockout-details-{{ $match['id'] }}"><summary>Partidas y acciones</summary>@endif
        @if($editable && $hasTeams)<div class="tc-match-tools">{{ ($this->teamResultAction)(['match' => $match['id']]) }}</div>@endif
        @if(!isset($match['lineups']))<div class="tc-match-tools"><span class="tc-caption">{{ $hasTeams ? 'Definir la formación de ambos equipos.' : 'Esperando los equipos de la ronda anterior.' }}</span></div>@endif
        @foreach(['single_1' => ['Individual A', [0]], 'single_2' => ['Individual B', [1]], 'double' => ['Parejas', [2,3]], 'relay' => ['Relevo', [4,5,6,7]]] as $rubber => [$rubberLabel, $positions])
            @include('partials.team-rubber', ['rubber' => $rubber, 'rubberLabel' => $rubberLabel, 'positions' => $positions])
        @endforeach
        @if($compactKnockout)</details>@endif
    @endif
</article>
