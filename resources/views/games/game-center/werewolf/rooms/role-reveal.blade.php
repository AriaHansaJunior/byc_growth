@extends('layouts.app')

@section('title', 'Your Secret Role — Werewolf — BYC Growth')

@section('content')
<div class="ww-page ww-theme">
    <section
        class="ww-reveal-shell"
        id="ww-role-reveal-shell"
        data-room-code="{{ $roomCode }}"
        data-my-role-url="{{ route('werewolf.member.my-role', ['roomCode' => $roomCode]) }}"
        data-confirm-url="{{ route('werewolf.member.my-role.confirm', ['roomCode' => $roomCode]) }}"
        data-status-url="{{ route('werewolf.member.join-status', ['roomCode' => $roomCode]) }}"
        data-heartbeat-url="{{ route('werewolf.member.heartbeat', ['roomCode' => $roomCode]) }}"
        data-play-url="{{ route('werewolf.member.play', ['roomCode' => $roomCode]) }}"
        data-heartbeat-seconds="{{ $heartbeatIntervalSeconds }}"
        data-poll-seconds="{{ $waitingPollSeconds }}"
    >
        <div class="ww-hero-badge-row" style="justify-content: center;">
            <span class="ww-badge">Room {{ $roomCode }}</span>
            <span class="ww-conn-pill is-connecting" id="ww-reveal-conn-badge">Connecting...</span>
            <span class="ww-badge ww-badge--maroon" id="ww-reveal-phase-badge">Phase: Role Reveal</span>
        </div>

        <div id="ww-peek-back-bar" style="display: flex; justify-content: center; margin-bottom: 14px;" hidden>
            <a href="{{ route('werewolf.member.play', ['roomCode' => $roomCode]) }}" class="button button-primary ww-action-btn" id="btn-ww-back-to-game" style="max-width: 260px;">
                &larr; Back to Game Stage
            </a>
        </div>

        {{-- Closed Card State (Zero role data in initial HTML) --}}
        <div class="ww-secret-card ww-secret-card--closed" id="ww-role-closed-card">
            <div class="ww-secret-crest" aria-hidden="true">&#127769;</div>
            <h1 class="ww-waiting-title">Your identity has been assigned.</h1>
            <p class="ww-waiting-subtitle">
                Make sure nobody is looking at your screen. Reveal your card when you are ready.
            </p>
            <button type="button" class="button button-primary ww-action-btn" id="btn-ww-reveal-role">
                Reveal My Role
            </button>
        </div>

        {{-- Open Card State (Populated strictly from authenticated device-token API) --}}
        <div class="ww-secret-card ww-secret-card--open" id="ww-role-open-card" hidden>
            <div class="ww-secret-top">
                <span class="ww-faction-pill" id="ww-open-role-faction">Faction</span>
                <button type="button" class="button button-ghost ww-hide-role-btn" id="btn-ww-hide-role">
                    Hide Card
                </button>
            </div>

            <div class="ww-open-art" id="ww-open-role-art" aria-hidden="true"></div>

            <h2 class="ww-open-role-name" id="ww-open-role-name">Role</h2>
            <p class="ww-open-role-desc" id="ww-open-role-desc"></p>

            {{-- Minion Private Info Box (Populated ONLY for Minion) --}}
            <div class="ww-minion-box" id="ww-minion-wolves-box" hidden>
                <strong id="ww-minion-wolves-heading"></strong>
                <ul id="ww-minion-wolves-list"></ul>
            </div>

            <div class="ww-open-details">
                <div class="ww-detail-block">
                    <strong>Abilities</strong>
                    <ul id="ww-open-role-abilities"></ul>
                </div>
                <div class="ww-detail-block">
                    <strong>Limitations</strong>
                    <ul id="ww-open-role-limitations"></ul>
                </div>
            </div>

            <div class="ww-confirm-bar">
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-confirm-role">
                    I Have Read My Role
                </button>
                <span class="ww-confirmed-pill" id="ww-confirmed-badge" hidden>
                    &#10003; Role Confirmed
                </span>
            </div>
        </div>

        <p class="ww-waiting-subtitle" id="ww-reveal-phase-notice" style="margin-top: 16px;" hidden></p>
        <div id="ww-reveal-error" class="ww-config-errors" hidden role="alert"></div>
    </section>
</div>
@endsection
