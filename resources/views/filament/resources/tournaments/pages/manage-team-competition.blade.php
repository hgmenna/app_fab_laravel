<x-filament-panels::page>
    <p><strong>{{ $modalityName }}</strong> · Un equipo ocupa un lugar en la zona o llave.</p>
    @if($competition?->is_public)
        <a href="{{ route('team-competition.public', $competition->public_slug) }}" target="_blank" rel="noopener">Ver competencia pública</a>
    @endif
    <div wire:poll.10s="refreshTeamMarkers">@include('partials.team-competition', ['editable' => true])</div>
</x-filament-panels::page>
