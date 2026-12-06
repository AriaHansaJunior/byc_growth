@extends('layouts.app')

@section('title', 'Waiting Room — Werewolf — BYC Growth')

@section('content')
<div class="ww-page ww-theme">
    <div class="ww-top-nav">
        <a href="{{ route('werewolf.member.index') }}" class="button button-ghost ww-back-btn">
            &larr; Back to Werewolf
        </a>
    </div>

    <section
        class="ww-waiting-card"
        id="ww-waiting-room-shell"
        data-room-code="{{ $roomCode }}"
        data-status-url="{{ route('werewolf.member.join-status', ['roomCode' => $roomCode]) }}"
        data-heartbeat-url="{{ route('werewolf.member.heartbeat', ['roomCode' => $roomCode]) }}"
        data-role-reveal-url="{{ route('werewolf.member.role-reveal', ['roomCode' => $roomCode]) }}"
        data-play-url="{{ route('werewolf.member.play', ['roomCode' => $roomCode]) }}"
        data-join-url="{{ route('werewolf.member.index') }}"
        data-heartbeat-seconds="{{ $heartbeatIntervalSeconds }}"
        data-poll-seconds="{{ $waitingPollSeconds }}"
    >
        <div class="ww-hero-badge-row" style="justify-content: center;">
            <span class="ww-badge">Room {{ $roomCode }}</span>
            <span class="ww-conn-pill is-connecting" id="ww-waiting-conn-badge">Connecting...</span>
        </div>

        <div class="ww-waiting-pulse" id="ww-waiting-animation" aria-hidden="true">
            <span></span><span></span><span></span>
        </div>

        <h1 class="ww-waiting-title" id="ww-waiting-heading">Joining room...</h1>
        <p class="ww-waiting-subtitle" id="ww-waiting-message">
            Verifying your device session in the room...
        </p>

        <div class="ww-waiting-meta" id="ww-waiting-meta" hidden>
            <span class="ww-badge ww-badge--muted" id="ww-waiting-role-type">Player</span>
            <span class="ww-badge ww-badge--maroon" id="ww-waiting-room-status">Status: Waiting</span>
        </div>

        <div id="ww-waiting-alert" class="ww-config-errors" hidden role="status"></div>

        <div id="ww-waiting-exit" class="ww-waiting-exit" hidden>
            <a href="{{ route('werewolf.member.index') }}" class="button button-primary ww-action-btn">
                Return to Join Page
            </a>
        </div>
    </section>
</div>
@endsection
