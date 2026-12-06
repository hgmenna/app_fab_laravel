<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Competencia por equipos</title></head>
<body style="font:16px system-ui;max-width:1400px;margin:24px auto;padding:0 16px"><h1>{{ $competition->tournamentModality->tournament->name }} · Equipos</h1>
@include('partials.team-competition')
<script>setTimeout(() => location.reload(), 15000);</script></body></html>
