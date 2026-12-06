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
        data-cupid-action-url="{{ route('werewolf.member.actions.cupid', ['roomCode' => $roomCode]) }}"
        data-doctor-action-url="{{ route('werewolf.member.actions.doctor', ['roomCode' => $roomCode]) }}"
        data-seer-action-url="{{ route('werewolf.member.actions.seer', ['roomCode' => $roomCode]) }}"
        data-witch-action-url="{{ route('werewolf.member.actions.witch', ['roomCode' => $roomCode]) }}"
        data-sorcerer-action-url="{{ route('werewolf.member.actions.sorcerer', ['roomCode' => $roomCode]) }}"
        data-day-vote-url="{{ route('werewolf.member.actions.day-vote', ['roomCode' => $roomCode]) }}"
        data-mayor-claim-url="{{ route('werewolf.member.actions.mayor-claim', ['roomCode' => $roomCode]) }}"
        data-hunter-action-url="{{ route('werewolf.member.actions.hunter', ['roomCode' => $roomCode]) }}"
        data-witch-day-poison-url="{{ route('werewolf.member.actions.witch-day-poison', ['roomCode' => $roomCode]) }}"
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

        {{-- Public Announcements (e.g. Mayor Claim) --}}
        <div class="ww-conversion-notice" id="ww-play-announcements" hidden role="status"></div>

        {{-- Game Completion / Winner Banner (Public-safe, no private role/Lovers leaks) --}}
        <div class="ww-private-turn-box" id="ww-play-victory-box" hidden role="region" aria-label="Match Result">
            <span class="ww-badge ww-badge--maroon" id="ww-play-victory-badge">Match Completed</span>
            <h2 id="ww-play-victory-title" style="margin: 8px 0 6px; color: #f4f7ee;"></h2>
            <p id="ww-play-victory-desc" style="margin: 0 0 12px;"></p>
            <div id="ww-play-victory-meta" style="font-size: 0.9rem; opacity: 0.9; margin-bottom: 10px;"></div>
            <ul id="ww-play-victory-participants" style="margin: 0; padding-left: 18px; color: #f4f7ee;"></ul>
        </div>

        {{-- Mayor Private Claim Box (Shown ONLY to unclaimed living Mayor during Day) --}}
        <div class="ww-private-turn-box" id="ww-play-mayor-box" hidden>
            <span class="ww-badge">Mayor Privilege</span>
            <p>Your hidden vote counts as 2. You may reveal your Mayor title once to raise your vote weight to 3.</p>
            <button type="button" class="button button-primary ww-action-btn" id="btn-ww-mayor-claim">
                Reveal Mayor Identity (3 Votes)
            </button>
        </div>

        {{-- Daytime Voting Results Summary (Sorted highest to lowest, no voter identities) --}}
        <div class="ww-private-turn-box" id="ww-play-day-results" hidden>
            <span class="ww-badge">Voting Result</span>
            <p id="ww-play-day-results-summary"></p>
            <ul id="ww-play-day-results-list" style="margin: 0; padding-left: 18px; color: #f4f7ee;"></ul>
        </div>

        {{-- Private Conversion Notification (Only shown to converted player or pack members) --}}
        <div class="ww-conversion-notice" id="ww-play-conversion-notice" hidden role="status">
            <strong id="ww-play-conversion-title"></strong>
            <p id="ww-play-conversion-msg"></p>
        </div>

        {{-- Private Lover Notification (Partner nickname only) --}}
        <div class="ww-conversion-notice" id="ww-play-lover-notice" hidden role="status">
            <strong>Lovers Bond</strong>
            <p id="ww-play-lover-msg"></p>
        </div>

        {{-- Private Seer / Sorcerer Result Banner --}}
        <div class="ww-conversion-notice" id="ww-play-inspection-notice" hidden role="status">
            <strong id="ww-play-inspection-title"></strong>
            <p id="ww-play-inspection-msg"></p>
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
