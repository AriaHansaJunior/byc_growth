@extends('layouts.admin')

@section('title', 'Werewolf Moderator — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Interactive Gaming Arena</span>
        <h1>Werewolf Moderator</h1>
        <p>Host isolated Werewolf rooms, manage participant lobbies, and run automated Night &amp; Day phases.</p>
    </div>
</div>
@endsection

@section('content')
<div class="ww-theme ww-admin-hub">
    <section class="ww-hero-card ww-hero-card--admin ww-admin-hub-hero">
        <div class="ww-admin-hub-hero__text">
            <span class="ww-badge">HOST CONTROL HUB</span>
            <h2 class="ww-subtitle" style="margin-top: 10px;">Werewolf Host &amp; Room Hub</h2>
            <p class="ww-lead" style="margin-bottom: 0;">
                Create a room with automatic or custom role distributions, phase timers, and a unique 6-digit code.
            </p>
        </div>

        <div class="ww-admin-hub-hero__cta">
            <a href="{{ route('werewolf.admin.rooms.create') }}" class="button button-primary ww-action-btn ww-admin-hub-cta-btn" id="btn-ww-admin-create-room">
                Create Room
            </a>
        </div>
    </section>

    <section class="ww-admin-hub-grid">
        <article class="ww-admin-hub-card">
            <span class="ww-badge">GUIDE</span>
            <h3>How to Play</h3>
            <p>Review moderator pacing, Night &amp; Day phase flow, and automated victory conditions.</p>
            <a href="{{ route('werewolf.admin.how-to-play') }}" class="button button-secondary ww-action-btn" id="btn-ww-admin-how-to-play">
                How to Play
            </a>
        </article>

        <article class="ww-admin-hub-card">
            <span class="ww-badge">ROLES</span>
            <h3>Character Roles (11)</h3>
            <p>Inspect all 4 core roles and 7 optional roles with their abilities, factions, and limits.</p>
            <a href="{{ route('werewolf.admin.roles') }}" class="button button-secondary ww-action-btn" id="btn-ww-admin-roles">
                Character Roles (11)
            </a>
        </article>
    </section>
</div>
@endsection
