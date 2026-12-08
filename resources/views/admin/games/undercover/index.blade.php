@extends('layouts.admin')

@section('title', 'UNDERCOVER Host — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Interactive Gaming Arena</span>
        <h1>UNDERCOVER Host</h1>
        <p>
            Dedicated Host portal for BYC GROWTH’s Undercover social-deduction word game.
        </p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        {{-- Host Overview Banner --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.25rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH PRESENTS • UNDERCOVER HOST</span>
                    <h2 class="uc-section-title" style="margin-top: 0.35rem;">Host &amp; Room Control Hub</h2>
                    <p class="uc-body-text" style="margin-top: 0.5rem; max-width: 680px;">
                        As Administrator, you act as the <strong>non-player Host</strong>. You do not receive a player role or secret word and do not count toward player capacity. You will configure word pairs, create multi-game rooms, and guide live rounds.
                    </p>
                </div>
                <span class="uc-badge" style="background: rgba(255, 255, 255, 0.1); color: #FAF9F5; border-color: rgba(215, 173, 102, 0.35);">
                    Non-Player Host Portal
                </span>
            </div>
        </section>

        {{-- Planned Host Entry Points (Coming in S4 & S5) --}}
        <section class="uc-role-grid--3">
            <article class="uc-panel">
                <span class="uc-badge uc-badge--amber">S5 Ready</span>
                <h3 class="uc-card-title" style="margin-top: 0.75rem;">Create Room &amp; Setup</h3>
                <p class="uc-body-text" style="margin: 0.4rem 0 1rem;">
                    Create a multi-game room with a 6-digit code, role distribution, special modifiers, and Word Pair snapshot.
                </p>
                <a href="{{ route('undercover.admin.rooms.create') }}" class="uc-btn uc-btn--primary" id="btn-uc-admin-create-room">
                    Create Room
                </a>
            </article>

            <article class="uc-panel">
                <span class="uc-badge uc-badge--teal">S4 Ready</span>
                <h3 class="uc-card-title" style="margin-top: 0.75rem;">Word Pair Management</h3>
                <p class="uc-body-text" style="margin: 0.4rem 0 1rem;">
                    Browse built-in Indonesian word pairs by difficulty or create and manage custom Civilian &amp; Undercover pairs.
                </p>
                <a href="{{ route('undercover.admin.word-pairs.index') }}" class="uc-btn uc-btn--teal" id="btn-uc-admin-word-pairs">
                    Manage Word Pairs
                </a>
            </article>

            <article class="uc-panel">
                <span class="uc-badge uc-badge--indigo">Coming in S5–S6</span>
                <h3 class="uc-card-title" style="margin-top: 0.75rem;">Room &amp; Lobby Control</h3>
                <p class="uc-body-text" style="margin: 0.4rem 0 1rem;">
                    Monitor joined players, review secret card confirmations, and start each game in the room.
                </p>
                <button type="button" class="uc-btn uc-btn--secondary" disabled aria-disabled="true">
                    Active Rooms (Coming Soon)
                </button>
            </article>
        </section>
    </div>
</div>
@endsection
