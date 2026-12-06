@extends('layouts.app')

@section('title', 'Game Stage — Werewolf — BYC Growth')

@section('content')
<div class="ww-page ww-theme">
    <div class="ww-top-nav">
        <a href="{{ route('werewolf.member.index') }}" class="button button-ghost ww-back-btn">
            &larr; Back to Werewolf
        </a>
        <a href="{{ route('werewolf.member.role-reveal', ['roomCode' => $roomCode]) }}" class="button button-ghost ww-nav-action">
            View My Role Card
        </a>
    </div>

    <section
        class="ww-play-stage"
        id="ww-play-stage-shell"
        data-room-code="{{ $roomCode }}"
        data-play-state-url="{{ route('werewolf.member.play-state', ['roomCode' => $roomCode]) }}"
        data-heartbeat-url="{{ route('werewolf.member.heartbeat', ['roomCode' => $roomCode]) }}"
        data-werewolf-action-url="{{ route('werewolf.member.actions.werewolf', ['roomCode' => $roomCode]) }}"
        data-alpha-action-url="{{ route('werewolf.member.actions.alpha-wolf', ['roomCode' => $roomCode]) }}"
        data-heartbeat-seconds="{{ $heartbeatIntervalSeconds }}"
    >
        <div class="ww-hero-badge-row" style="justify-content: center;">
            <span class="ww-badge">Room {{ $roomCode }}</span>
            <span class="ww-badge ww-badge--maroon" id="ww-play-round-badge">Round 1</span>
            <span class="ww-conn-pill is-connecting" id="ww-play-conn-badge">Connecting...</span>
        </div>

        <div class="ww-countdown-ring">
            <span class="ww-countdown-label" id="ww-play-timer-label">Time Remaining</span>
            <strong class="ww-countdown-value" id="ww-play-countdown">--:--</strong>
        </div>

        {{-- Paused Banner --}}
        <div class="ww-paused-banner" id="ww-play-paused-banner" hidden role="status">
            <strong>Game Paused by Moderator</strong>
            <span>Please wait quietly until the host resumes the match.</span>
        </div>

        {{-- Public General Narration (Identical across all devices) --}}
        <div class="ww-narration-box" id="ww-play-public-box">
            <h1 class="ww-narration-title" id="ww-play-public-title">Synchronizing...</h1>
            <p class="ww-narration-desc" id="ww-play-public-desc">
                Connecting to the moderator engine...
            </p>
        </div>

        {{-- Private Conversion Notification (Only shown to converted player or pack members) --}}
        <div class="ww-conversion-notice" id="ww-play-conversion-notice" hidden role="status">
            <strong id="ww-play-conversion-title"></strong>
            <p id="ww-play-conversion-msg"></p>
        </div>

        {{-- Private Active-Role Box (Populated ONLY when current turn belongs to this device's role) --}}
        <div class="ww-private-turn-box" id="ww-play-private-box" hidden>
            <span class="ww-badge">Your Turn</span>
            <p id="ww-play-private-prompt"></p>
            <div id="ww-play-action-controls" class="ww-action-controls" hidden></div>
            <small class="ww-private-turn-note" id="ww-play-private-note">
                Keep your screen private from other players.
            </small>
        </div>

        <div id="ww-play-error" class="ww-config-errors" hidden role="alert"></div>
    </section>
</div>
@endsection
