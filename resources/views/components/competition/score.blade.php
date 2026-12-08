{{-- Representación común del puntaje; Score prepara points, isWinner e isLive sin reglas deportivas en la plantilla. --}}
<span {{ $attributes->class(['competition-score', 'is-set-winner' => $isWinner, 'is-live' => $isLive]) }}>{{ $points ?? '—' }}</span>
