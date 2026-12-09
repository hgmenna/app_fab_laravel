{{-- Adaptación de una partida del enfrentamiento a los controles y puntajes comunes; recibe match, rubber, posiciones y lecturas temporales. --}}
@php
    $rubberPoints = $match['result']['scores'][$rubber] ?? [null, null];
    $rubberDone = isset($rubberPoints[0]);
    $assignment = $match['markers'][$rubber] ?? null;
    $pendingMarker = in_array($assignment['status'] ?? '', ['pending','sent'], true);
    $rubberCalled = ($match['calls'][$rubber]['status'] ?? '') === 'called' && !$rubberDone;
    $rubberSchedule = \App\Services\TeamCompetitionService::rubberSchedule($match, $rubber);
    $rubberLive = $assignment ? ($liveScores[$assignment['id']] ?? null) : null;
    $displayPoints = $rubberDone ? $rubberPoints : ($rubberLive['points'] ?? [null,null]);
    $notRequired = $knockout && $rubber === 'relay' && $completed && in_array(3, $match['result']['sets'], true);
    $target = \App\Services\TeamFivePinsRules::target($rubber, $knockout, $match['targets'] ?? []);
    $canPlay = false;
    $playReason = null;
    try { $service->assertCanPlay($match, $rubber, $knockout); $canPlay = true; } catch (\Illuminate\Validation\ValidationException $exception) { $playReason = collect($exception->errors())->flatten()->first(); }
    $rubberStatus = $notRequired ? 'No se disputa' : ($rubberDone ? 'Finalizado' : (($rubberLive['status'] ?? '') === 'in_progress' ? 'En juego' : (($rubberCalled || $pendingMarker) ? 'Llamado' : ($hasTeams ? 'Pendiente' : 'A definir'))));
    $operationStatus = $rubberDone ? 'completed' : (($rubberLive['status'] ?? '') === 'in_progress' ? 'in_progress' : (($rubberCalled || $pendingMarker) ? 'called' : 'pending'));
@endphp
<section class="tc-rubber {{ $rubberDone ? 'is-completed' : (($rubberLive['status'] ?? '') === 'in_progress' ? 'is-live' : (($rubberCalled || $pendingMarker) ? 'is-called' : '')) }}{{ $knockout ? ' competition-match-grid' : '' }}" data-team-assignment="{{ $pendingMarker ? $assignment['id'] : '' }}" wire:key="team-rubber-{{ $match['id'] }}-{{ $rubber }}">
    <div class="tc-rubber-head" title="{{ $rubberStatus }}"><div><span class="tc-rubber-name">{{ $rubberLabel }}</span> <span class="tc-rubber-target">a {{ $target }}</span></div><span class="tc-caption" data-team-status>{{ $rubberStatus }}</span></div>
    @if(!$notRequired)
        <div class="tc-players">
            @foreach([0,1] as $side)
                @if($side === 1)<b class="tc-points competition-score-pair competition-center"><x-competition.score :points="$displayPoints[0]" :target="$target" :confirmed="$rubberDone" :live="($rubberLive['status'] ?? '') === 'in_progress'" data-team-score="0" /><span>–</span><x-competition.score :points="$displayPoints[1]" :target="$target" :confirmed="$rubberDone" :live="($rubberLive['status'] ?? '') === 'in_progress'" data-team-score="1" /></b>@endif
                @php($participantLabel = isset($match['lineups'][$side]) ? collect($positions)->map(fn ($position) => $playerNames[$match['lineups'][$side][$position] ?? 0] ?? 'A definir')->implode($rubber === 'relay' ? ' → ' : ' / ') : 'A definir')
                <span title="{{ $participantLabel }}" @class(['competition-home' => $side === 0, 'competition-away' => $side === 1, 'competition-winner' => $rubberDone && (int) $rubberPoints[$side] === $target])>{{ $participantLabel }}</span>
            @endforeach
        </div>
        <div class="tc-rubber-foot"><span class="tc-caption">{{ isset($rubberSchedule['starts_at']) ? \Carbon\Carbon::parse($rubberSchedule['starts_at'])->format('d/m H:i') : 'Sin horario' }} @if(isset($rubberSchedule['table']))· Mesa {{ $rubberSchedule['table'] }}@endif</span>
            @if($editable)
                <div class="tc-actions competition-action-group">
                    {{ ($this->teamScheduleAction)(['match' => $match['id'], 'rubber' => $rubber]) }}
                    @if(!$rubberDone && !$rubberCalled && !$pendingMarker)
                        @if($canPlay){{ ($this->callTeamRubberAction)(['match' => $match['id'], 'rubber' => $rubber]) }}
                        @else<x-filament::icon-button icon="heroicon-o-megaphone" label="Llamar" :tooltip="$playReason" disabled size="xs" color="info" />@endif
                    @endif
                    @if(\App\Services\CompetitionMatchOperations::canCancel($operationStatus))
                        @if($pendingMarker && ($assignment['status'] ?? '') === 'pending'){{ ($this->retryTeamCallAction)(['match' => $match['id'], 'rubber' => $rubber]) }}@endif
                        {{ ($this->cancelTeamMarkerAction)(['match' => $match['id'], 'rubber' => $rubber]) }}
                    @endif
                    @if(($canPlay || $rubberDone) && !$pendingMarker){{ ($this->recordTeamRubberAction)(['match' => $match['id'], 'rubber' => $rubber]) }}@endif
                    @if(\App\Services\CompetitionMatchOperations::canReset($operationStatus) && !$pendingMarker){{ ($this->resetTeamRubberAction)(['match' => $match['id'], 'rubber' => $rubber]) }}@endif
                </div>
            @endif
        </div>
    @endif
</section>
