@extends('layouts.competition-public')

@section('page-class', 'public-team')

@section('styles')
    @include('public.partials.team-competition-style')
@endsection

@section('content')
    <p id="team-public-status" role="status"></p>
    <div id="team-public-root" data-team-live-url="{{ route('team-competition.live', $competition->public_slug) }}">
        @include('partials.team-competition')
    </div>
@endsection

@section('scripts')
    <script src="{{ asset('fab-team-public.js') }}?v={{ filemtime(public_path('fab-team-public.js')) }}" defer></script>
@endsection
