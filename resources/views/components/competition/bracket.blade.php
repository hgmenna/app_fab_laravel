{{-- Llave compartida: columnas proporcionales y ajuste al espacio visible; el contenido conserva sus controles originales. --}}
@props(['rounds' => 1])
<div class="competition-bracket-viewport" data-competition-fit>
    <div class="competition-bracket-canvas" data-competition-canvas>
        <div {{ $attributes->class(['competition-bracket']) }} style="--competition-rounds:{{ max(1, (int) $rounds) }}">{{ $slot }}</div>
    </div>
</div>
