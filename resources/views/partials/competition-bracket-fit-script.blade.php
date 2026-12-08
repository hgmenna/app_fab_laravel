{{-- Inicialización única del ajuste de llaves. Se incluye en la página completa, nunca en respuestas JSON de resultados. --}}
@once
<script>{!! file_get_contents(public_path('fab-competition-bracket-fit.js')) !!}</script>
@endonce
