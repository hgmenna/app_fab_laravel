<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Competencia por equipos</title></head>
<body style="font:16px system-ui;max-width:1400px;margin:24px auto;padding:0 16px"><h1>{{ $competition->tournamentModality->tournament->name }} · Equipos</h1>
<p id="team-public-status" role="status"></p>
<main id="team-public-root" data-team-live-url="{{ route('team-competition.live',$competition->public_slug) }}">@include('partials.team-competition')</main>
<script src="{{ asset('fab-team-public.js') }}?v={{ filemtime(public_path('fab-team-public.js')) }}" defer></script></body></html>
