{{-- Fila reutilizable: label identifica la partida, points contiene ambos lados y target/confirmed determinan el estilo de resultado. --}}
@props(['label', 'points' => [null, null], 'target' => null, 'confirmed' => false, 'total' => false])
<div {{ $attributes->class(['competition-result-row', 'competition-result-total' => $total]) }}>
    <span class="competition-result-label">{{ $label }}</span>
    <x-competition.score :points="$points[0] ?? null" :target="$target" :confirmed="$confirmed" />
    <span class="competition-result-divider">–</span>
    <x-competition.score :points="$points[1] ?? null" :target="$target" :confirmed="$confirmed" />
</div>
