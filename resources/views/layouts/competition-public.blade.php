<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $tournamentInfo['name'] }} · Desarrollo</title>
    @include('public.partials.competition-style')
    @yield('styles')
</head>
<body>
    <header class="hero"><small>{{ mb_strtoupper(config('cliente.nombre')) }}</small><h1>{{ $tournamentInfo['name'] }}</h1><p>Resultados del torneo en tiempo real</p></header>
    <main class="wrap @yield('page-class')">
        @include('public.partials.competition-info')
        @yield('content')
        <footer><strong>{{ config('cliente.nombre') }}</strong><span>Información oficial del torneo</span></footer>
    </main>
    @yield('scripts')
</body>
</html>
