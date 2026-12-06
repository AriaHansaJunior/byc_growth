@extends('layouts.admin')

@section('title', 'Werewolf Moderator — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Interactive Gaming Arena</span>
        <h1>Werewolf Moderator</h1>
        <p>
            Dedicated moderator portal for hosting isolated Werewolf rooms, managing participant lobbies, and running automated Night &amp; Day phases.
        </p>
    </div>
    <div class="admin-header-actions">
        <a href="{{ route('admin.games') }}" class="button button-ghost" style="border: 1px solid var(--line);">
            &larr; Back to Games
        </a>
    </div>
</div>
@endsection

@section('content')
<section class="ww-hero-card ww-hero-card--admin ww-theme">
    <div class="ww-hero-badge-row">
        <span class="ww-badge">Game 03</span>
        <span class="ww-badge ww-badge--maroon">Automated Moderator</span>
        <span class="ww-badge ww-badge--muted">Admin Only</span>
    </div>

    <h2 class="ww-subtitle">Werewolf Host &amp; Room Hub</h2>
    <p class="ww-lead">
        As Administrator, you act as the non-playing moderator overseeing room setup, role distribution, phase pacing, and match history.
    </p>

    <div class="ww-landing-actions">
        <a href="{{ route('werewolf.admin.rooms.create') }}" class="button button-primary ww-action-btn" id="btn-ww-admin-create-room">
            Create Room
        </a>
        <a href="{{ route('werewolf.admin.how-to-play') }}" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-admin-how-to-play">
            How to Play
        </a>
        <a href="{{ route('werewolf.admin.roles') }}" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-admin-roles">
            Character Roles (11)
        </a>
    </div>

    <div class="ww-shell-notice">
        <strong>Step 1 Ready: Custom Room &amp; Role Configuration</strong>
        <span>Create an isolated Werewolf room with automatic or custom role distributions, phase timers, and a unique 6-digit access code.</span>
    </div>
</section>
@endsection
