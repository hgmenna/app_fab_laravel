<section class="tournament-info">
    @if($tournamentInfo['logo'])<img src="{{ $tournamentInfo['logo'] }}" alt="Logo del torneo">@endif
    <div class="info"><small>Torneo</small><strong>{{ $tournamentInfo['name'] }}</strong></div>
    <div class="info"><small>Sede</small><strong>{{ $tournamentInfo['venue'] }}</strong></div>
    <div class="info"><small>Fecha</small><strong>{{ $tournamentInfo['date'] }}</strong></div>
    <div class="info"><small>Tipo</small><strong>{{ $tournamentInfo['type'] }} · {{ $tournamentInfo['official'] }}</strong></div>
    <div class="info"><small>Modalidad</small><strong>{{ $tournamentInfo['modality'] }}</strong></div>
</section>
