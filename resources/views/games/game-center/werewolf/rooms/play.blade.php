@extends('layouts.app')

@section('title', 'Game Stage — Werewolf — BYC Growth')

@section('content')
<div class="ww-page ww-theme">
    <div class="ww-top-nav ww-play-top-bar">
        <button type="button" class="ww-role-peek-btn" id="btn-ww-role-peek" hidden aria-pressed="false">
            <span class="ww-role-peek-dot" aria-hidden="true"></span>
            <span id="ww-role-peek-label">Tap to Peek Role</span>
        </button>
        <a href="{{ route('werewolf.member.role-reveal', ['roomCode' => $roomCode, 'peek' => 1]) }}" class="button button-ghost ww-nav-action">
            Role Card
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
        data-waiting-url="{{ route('werewolf.member.waiting', ['roomCode' => $roomCode]) }}"
        data-join-url="{{ route('game.center') }}"
        data-heartbeat-seconds="{{ $heartbeatIntervalSeconds }}"
    >
        {{-- Compact Status Strip --}}
        <div class="ww-hero-badge-row ww-play-meta-strip">
            <span class="ww-badge">Room {{ $roomCode }}</span>
            <span class="ww-badge ww-badge--maroon" id="ww-play-round-badge">Round 1</span>
            <span class="ww-conn-pill is-connecting" id="ww-play-conn-badge">Connecting...</span>
        </div>

        {{-- Phase Spotlight + Timer Header --}}
        <div class="ww-stage-header-card" id="ww-play-public-box">
            <div class="ww-stage-phase-row">
                <span class="ww-phase-eyebrow" id="ww-play-phase-eyebrow">SYNCING PHASE</span>
                <div class="ww-countdown-pill" id="ww-play-countdown-pill">
                    <span class="ww-countdown-label" id="ww-play-timer-label">Time</span>
                    <strong class="ww-countdown-value" id="ww-play-countdown">--:--</strong>
                </div>
            </div>
            <h1 class="ww-narration-title" id="ww-play-public-title">Synchronizing...</h1>
            <p class="ww-narration-desc" id="ww-play-public-desc">
                Connecting to the moderator engine...
            </p>
        </div>

        {{-- Dead / Eliminated Persistent Indicator (Dark spooky view while spectating) --}}
        <div class="ww-spooky-dead-banner" id="ww-play-dead-banner" hidden role="status">
            <span class="ww-spooky-dead-badge">YOU ARE ELIMINATED</span>
            <p>You can still follow the match progression, but you may no longer speak or vote.</p>
        </div>

        {{-- Paused Banner (Strictly hidden unless paused) --}}
        <div class="ww-paused-banner ww-paused-banner--spooky" id="ww-play-paused-banner" hidden role="status">
            <span class="ww-paused-eyebrow">GAME FROZEN</span>
            <strong>The game was paused by Game Master, please take a seat before you get caught by Werewolf.</strong>
            <small>All timers and actions are frozen until the Game Master resumes the match.</small>
        </div>

        {{-- Inline Error Box --}}
        <div id="ww-play-error" class="ww-config-errors" hidden role="alert"></div>

        {{-- PRIORITY TOP SLOT: Active Role Action / Voting Panel (Immediately visible on mobile without scrolling!) --}}
        <div class="ww-private-turn-box ww-active-turn-spotlight" id="ww-play-private-box" hidden>
            <div class="ww-turn-header">
                <span class="ww-turn-kicker" id="ww-play-turn-kicker">YOUR TURN</span>
                <span class="ww-turn-pulse-dot" aria-hidden="true"></span>
            </div>
            <h2 class="ww-turn-headline" id="ww-play-turn-headline">Take Action</h2>
            <p class="ww-turn-prompt" id="ww-play-private-prompt"></p>
            <div id="ww-play-action-controls" class="ww-action-controls" hidden></div>
            <small class="ww-private-turn-note" id="ww-play-private-note">
                Keep your screen private from other players.
            </small>
        </div>

        {{-- Game Completion / Winner Banner (Strictly hidden until match ends) --}}
        <div class="ww-private-turn-box ww-victory-box" id="ww-play-victory-box" hidden role="region" aria-label="Match Result">
            <span class="ww-badge ww-badge--maroon" id="ww-play-victory-badge">Match Completed</span>
            <h2 id="ww-play-victory-title" class="ww-victory-title"></h2>
            <p id="ww-play-victory-desc" class="ww-victory-desc"></p>
            <div id="ww-play-victory-meta" class="ww-victory-meta"></div>
            <ul id="ww-play-victory-participants" class="ww-victory-list"></ul>
            <div id="ww-play-postgame-actions" style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 16px;">
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-rejoin-rematch" disabled style="flex: 1 1 200px;">
                    Rejoin (Waiting for Host Rematch...)
                </button>
                <button type="button" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-leave-match" style="flex: 1 1 160px;">
                    Leave the Match
                </button>
            </div>
        </div>

        {{-- Mayor Private Claim Box (Strictly hidden unless this player is unclaimed living Mayor during Day) --}}
        <div class="ww-private-turn-box ww-mayor-box" id="ww-play-mayor-box" hidden>
            <span class="ww-badge">Mayor Privilege</span>
            <p>Your hidden vote counts as 2. Reveal your Mayor title once to permanently raise your vote weight to 3.</p>
            <button type="button" class="button button-primary ww-action-btn" id="btn-ww-mayor-claim">
                Reveal Mayor Identity (3 Votes)
            </button>
        </div>

        {{-- Private Seer / Sorcerer Result Banner --}}
        <div class="ww-conversion-notice ww-notice--inspection" id="ww-play-inspection-notice" hidden role="status">
            <strong id="ww-play-inspection-title"></strong>
            <p id="ww-play-inspection-msg"></p>
        </div>

        {{-- Private Conversion Notification --}}
        <div class="ww-conversion-notice" id="ww-play-conversion-notice" hidden role="status">
            <strong id="ww-play-conversion-title"></strong>
            <p id="ww-play-conversion-msg"></p>
        </div>

        {{-- Private Lover Notification --}}
        <div class="ww-conversion-notice ww-notice--lovers" id="ww-play-lover-notice" hidden role="status">
            <strong>Lovers Bond</strong>
            <p id="ww-play-lover-msg"></p>
        </div>

        {{-- Public Announcements (Elimination / Mayor Claim) --}}
        <div class="ww-conversion-notice ww-notice--public" id="ww-play-announcements" hidden role="status"></div>

        {{-- Daytime Voting Results Summary --}}
        <div class="ww-private-turn-box ww-results-box" id="ww-play-day-results" hidden>
            <span class="ww-badge">Voting Result</span>
            <p id="ww-play-day-results-summary"></p>
            <ul id="ww-play-day-results-list" class="ww-victory-list"></ul>
        </div>
    </section>

    {{-- Persistent Cracked Glass Edge Overlay for Eliminated Players --}}
    <div class="byc-dead-screen-frame" id="ww-dead-screen-frame" hidden aria-hidden="true">
        <svg viewBox="0 0 1000 1000" preserveAspectRatio="none">
            <path class="byc-dead-crack-edge" stroke-width="2.4" d="M 0 110 L 95 160 L 160 120 L 220 190 M 1000 140 L 890 195 L 820 165 L 760 230 M 0 840 L 120 790 L 190 850 L 250 780 M 1000 860 L 880 800 L 810 860 L 740 810" />
            <path class="byc-dead-crack-edge" stroke-width="1.3" d="M 95 160 L 120 240 M 890 195 L 860 270 M 120 790 L 145 710 M 880 800 L 850 720" />
        </svg>
    </div>
</div>
@endsection
