<x-filament-panels::page class="fq-organization-page">
    @include('filament.resources.tournaments.pages.partials.competition-header-style')
    @include('filament.resources.tournaments.pages.partials.competition-info')
    <div wire:poll.2s.keep-alive="refreshTeamMarkers">
        @if($markerError)<p role="status">Marcador: {{ $markerError }} · Reintentando automáticamente.</p>@endif
        @include('partials.team-competition', ['editable' => true])
    </div>
</x-filament-panels::page>
