<span {{ $attributes->class(['competition-score', 'is-set-winner' => $isWinner, 'is-live' => $isLive]) }}>{{ $points ?? '—' }}</span>
