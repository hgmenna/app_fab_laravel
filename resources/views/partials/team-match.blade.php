@php
    $knockout = isset($match['round']);
    $hasTeams = count(array_filter($match['teams'])) === 2;
    $completed = $match['result']['complete'] ?? false;
    $called = collect($match['calls'] ?? [])->contains(fn ($call, $key) => ($call['status'] ?? '') === 'called' && !isset($match['result']['scores'][$key][0]));
    $sent = collect($match['markers'] ?? [])->contains(fn ($item) => in_array($item['status'], ['pending', 'sent'], true));
    $live = collect($match['markers'] ?? [])->contains(fn ($item) => ($liveScores[$item['id']]['status'] ?? '') === 'in_progress');
    $started = collect($match['result']['scores'] ?? [])->contains(fn ($pair) => isset($pair[0]));
    $status = $completed ? 'Finalizado' : ($live ? 'En juego' : (($called || $sent) ? 'Llamado' : ($started ? 'En curso' : 'Pendiente')));
    $statusClass = $completed ? 'done' : ($live ? 'live' : (($called || $sent) ? 'called' : ''));
    // El encabezado y las partidas comparten los lados y la columna central de resultado.
    $homeLabel = $labels[$match['teams'][0]] ?? ((($match['bye'] ?? false) || ($match['seed_labels'][0] ?? '') === 'LIBRE') ? 'LIBRE' : 'A definir');
    $awayLabel = $labels[$match['teams'][1]] ?? ((($match['bye'] ?? false) || ($match['seed_labels'][1] ?? '') === 'LIBRE') ? 'LIBRE' : 'A definir');
@endphp
<article class="tc-match {{ $completed ? 'is-completed' : '' }}" wire:key="team-encounter-{{ $match['id'] }}">
    <div class="tc-match-top">
        <div class="tc-match-meta"><span class="tc-pill {{ $statusClass }}" data-team-encounter-status>{{ ($match['bye'] ?? false) ? 'Libre' : ($hasTeams ? $status : 'A definir') }}</span></div>
        <div class="tc-versus {{ $knockout ? 'competition-match-grid' : '' }}"><strong title="{{ $homeLabel }}" @class(['competition-home', 'competition-winner' => $completed && ($match['result']['winner'] ?? null) === 0])>{{ $homeLabel }}</strong><span class="tc-aggregate competition-score-pair competition-center"><x-competition.score :points="($match['preview'] ?? false) ? null : ($match['result']['sets'][0] ?? 0)" :winner="$completed && ($match['result']['winner'] ?? null) === 0" /><span>–</span><x-competition.score :points="($match['preview'] ?? false) ? null : ($match['result']['sets'][1] ?? 0)" :winner="$completed && ($match['result']['winner'] ?? null) === 1" /></span><strong title="{{ $awayLabel }}" @class(['competition-away', 'competition-winner' => $completed && ($match['result']['winner'] ?? null) === 1])>{{ $awayLabel }}</strong></div>
    </div>
    @if(!($match['bye'] ?? false))
        @if($editable && $hasTeams && !($match['preview'] ?? false))<div class="tc-match-tools competition-action-group">{{ ($this->teamResultAction)(['match' => $match['id']]) }}</div>@endif
        @foreach(['single_1' => ['Individual A', [0]], 'single_2' => ['Individual B', [1]], 'double' => ['Parejas', [2,3]], 'relay' => ['Relevo', [4,5,6,7]]] as $rubber => [$rubberLabel, $positions])
            @include('partials.team-rubber', ['rubber' => $rubber, 'rubberLabel' => $rubberLabel, 'positions' => $positions])
        @endforeach
    @endif
</article>
