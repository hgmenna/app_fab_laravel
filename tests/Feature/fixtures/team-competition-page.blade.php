<div>
    <header>@foreach($this->getCachedHeaderActions() as $headerAction){{ $headerAction }}@endforeach</header>
    @include('partials.team-competition', ['editable' => true])
    <x-filament-actions::modals />
</div>
