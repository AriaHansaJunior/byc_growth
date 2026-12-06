@extends('layouts.app')

@section('title', 'Werewolf — BYC Growth Game Center')

@section('content')
<div class="ww-page ww-theme">
    <div class="ww-top-nav">
        <a href="{{ route('game.center') }}" class="button button-ghost ww-back-btn">
            &larr; Back to Game Center
        </a>
    </div>

    <section class="ww-hero-card" style="margin-bottom: 22px;">
        <div class="ww-hero-badge-row">
            <span class="ww-badge">Game 03</span>
            <span class="ww-badge ww-badge--maroon">Social Deduction</span>
            <span class="ww-badge ww-badge--muted">Guest Play Supported</span>
        </div>

        <h1 class="ww-title">Werewolf</h1>
        <p class="ww-lead">
            Gather together in the dark forest of BYC Growth. Uncover hidden Werewolves by day, survive the night through secret abilities, and play seamlessly on your own device without needing an account login.
        </p>

        <div class="ww-landing-actions">
            <a href="{{ route('werewolf.member.how-to-play') }}" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-member-how-to-play">
                How to Play
            </a>
            <a href="{{ route('werewolf.member.roles') }}" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-member-roles">
                Character Roles (11)
            </a>
        </div>
    </section>

    <section class="ww-join-card" aria-label="Join Werewolf Room">
        <div class="ww-join-card-head">
            <span class="ww-badge">Enter Room</span>
            <h2>Join a Werewolf Room</h2>
            <p>Enter the 6-digit code shared by your host and choose your room nickname.</p>
        </div>

        <form
            id="ww-join-room-form"
            class="ww-join-form"
            action="{{ route('werewolf.member.join') }}"
            method="POST"
            novalidate
        >
            @csrf
            <div class="ww-join-fields">
                <div class="ww-field-group">
                    <label for="ww-join-room-code" class="ww-field-label">6-Digit Room Code</label>
                    <input
                        type="text"
                        id="ww-join-room-code"
                        name="room_code"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="6"
                        pattern="\d{6}"
                        placeholder="000000"
                        required
                        class="ww-number-input ww-code-input"
                    >
                </div>

                <div class="ww-field-group">
                    <label for="ww-join-nickname" class="ww-field-label">Your Nickname (Max 24 chars)</label>
                    <input
                        type="text"
                        id="ww-join-nickname"
                        name="nickname"
                        maxlength="24"
                        autocomplete="nickname"
                        placeholder="Enter your nickname"
                        required
                        class="ww-number-input"
                    >
                </div>
            </div>

            <div id="ww-join-error" class="ww-config-errors" hidden role="alert"></div>

            <div class="ww-join-actions">
                <button type="submit" class="button button-primary ww-action-btn" id="btn-ww-join-room">
                    Join Room
                </button>
            </div>
        </form>
    </section>
</div>
@endsection
