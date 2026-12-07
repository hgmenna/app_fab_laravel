@php
    $rubberPoints = $match['result']['scores'][$rubber] ?? [null, null];
    $rubberDone = isset($rubberPoints[0]);
    $assignment = $match['markers'][$rubber] ?? null;
    $pendingMarker = in_array($assignment['status'] ?? '', ['pending','sent'], true);
    $rubberCalled = ($match['calls'][$rubber]['status'] ?? '') === 'called' && !$rubberDone;
    $rubberLive = $assignment ? ($liveScores[$assignment['id']] ?? null) : null;
    $displayPoints = $rubberDone ? $rubberPoints : ($rubberLive['points'] ?? [null,null]);
    $notRequired = $knockout && $rubber === 'relay' && $completed && in_array(3, $match['result']['sets'], true);
    $target = $rubber === 'relay' ? ($knockout ? 200 : 160) : ($knockout ? 120 : 100);
    $canPlay = false;
    $playReason = null;
    try { $service->assertCanPlay($match, $rubber, $knockout); $canPlay = true; } catch (\Illuminate\Validation\ValidationException $exception) { $playReason = collect($exception->errors())->flatten()->first(); }
    $rubberStatus = $notRequired ? 'No se disputa · 3–0' : ($rubberDone ? 'Finalizado' : (($rubberLive['status'] ?? '') === 'in_progress' ? 'En juego' : (($rubberCalled || $pendingMarker) ? 'Llamado' : 'Pendiente')));
@endphp
<section class="tc-rubber" wire:key="team-rubber-{{ $match['id'] }}-{{ $rubber }}">
    <div class="tc-rubber-head"><div><span class="tc-rubber-name">{{ $rubberLabel }}</span> <span class="tc-rubber-target">a {{ $target }} · {{ $rubber === 'relay' ? '2 puntos de set' : '1 punto de set' }}</span></div><span class="tc-caption">{{ $rubberStatus }}</span></div>
    @if(!$notRequired)
        <div class="tc-players">
            @foreach([0,1] as $side)
                @if($side === 1)<b class="tc-points"><span class="tc-score">{{ $displayPoints[0] ?? '—' }}</span><span>–</span><span class="tc-score">{{ $displayPoints[1] ?? '—' }}</span></b>@endif
                <span>{{ collect($positions)->map(fn ($position) => $playerNames[$match['lineups'][$side][$position] ?? 0] ?? 'A definir')->implode($rubber === 'relay' ? ' → ' : ' / ') }}</span>
            @endforeach
        </div>
        <div class="tc-rubber-foot"><span class="tc-caption">@if(!$editable){{ isset($match['schedule'][$rubber]['starts_at']) ? \Carbon\Carbon::parse($match['schedule'][$rubber]['starts_at'])->format('d/m H:i') : 'Sin horario' }}@endif @if(isset($match['schedule'][$rubber]['table']))Mesa {{ $match['schedule'][$rubber]['table'] }}@endif</span>
            @if($editable && $hasTeams)
                <div class="tc-actions">
                    {{ ($this->teamScheduleAction)(['match' => $match['id'], 'rubber' => $rubber]) }}
                    @if(!$rubberDone && !$rubberCalled && !$pendingMarker)
                        @if($canPlay){{ ($this->callTeamRubberAction)(['match' => $match['id'], 'rubber' => $rubber]) }}
                        @else<button type="button" disabled aria-disabled="true" title="{{ $playReason }}" class="tc-caption">Llamar</button>@endif
                    @endif
                    @if(!$rubberDone && ($rubberCalled || $pendingMarker))
                        @if($pendingMarker && ($assignment['status'] ?? '') === 'pending'){{ ($this->retryTeamCallAction)(['match' => $match['id'], 'rubber' => $rubber]) }}@endif
                        {{ ($this->cancelTeamMarkerAction)(['match' => $match['id'], 'rubber' => $rubber]) }}
                    @endif
                    @if(($canPlay || $rubberDone) && !$pendingMarker){{ ($this->recordTeamRubberAction)(['match' => $match['id'], 'rubber' => $rubber]) }}@endif
                </div>
                @if(!$canPlay && !$rubberDone)<span class="tc-caption">{{ $playReason }}</span>@endif
            @endif
        </div>
    @endif
</section>
