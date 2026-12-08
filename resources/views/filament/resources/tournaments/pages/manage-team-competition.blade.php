<x-filament-panels::page class="fq-organization-page">
    @include('filament.resources.tournaments.pages.partials.competition-header-style')
    @include('filament.resources.tournaments.pages.partials.competition-info')
    <livewire:team-tournament-marker-live :modality-id="$modalityId" :key="'team-live-'.$modalityId" />
    <div data-team-live-modality="{{ $modalityId }}">
        @include('partials.team-competition', ['editable' => true])
    </div>
    @include('partials.team-marker-live-script')
    @include('partials.competition-bracket-fit-script')
</x-filament-panels::page>
