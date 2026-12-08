{{-- Contenedor de llaves de cualquier formato: rounds determina columnas proporcionales dentro del ancho disponible. --}}
@props(['rounds' => 1])
<div {{ $attributes->class(['competition-bracket']) }} style="--competition-rounds:{{ max(1, (int) $rounds) }}">{{ $slot }}</div>
