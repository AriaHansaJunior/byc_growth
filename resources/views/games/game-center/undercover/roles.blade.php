@extends('layouts.app')

@section('title', 'UNDERCOVER Roles & Modifiers — BYC Growth Game Center')

@section('content')
<div class="uc-page uc-theme" style="max-width: 980px; margin: 0 auto; padding: 18px 0 40px;">
    <div style="display: flex; flex-direction: column; gap: 22px;">
        {{-- Header --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.5rem;">
                <div style="max-width: 660px;">
                    <span class="uc-eyebrow">UNDERCOVER • SECRET IDENTITIES</span>
                    <h1 class="uc-display-title" style="margin-top: 0.35rem;">Roles &amp; Modifiers</h1>
                    <p class="uc-body-text" style="margin-top: 0.55rem;">
                        Every player receives one Base Role and up to one optional Special Modifier. Players discuss face-to-face while the app keeps secret words and modifier identities private on each device.
                    </p>
                </div>
                <img src="{{ asset('assets/images/undercover/brand/mystery-emblem.svg') }}" alt="Undercover Emblem" width="80" height="80">
            </div>
        </section>

        {{-- Base Roles --}}
        <section class="uc-panel">
            <span class="uc-eyebrow">BASE ROLES (3)</span>
            <h2 class="uc-section-title" style="margin: 0.25rem 0 1rem;">Core Factions</h2>
            <div class="uc-role-grid--3">
                <article class="uc-role-card uc-role-card--civilian">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/roles/civilian.svg') }}" alt="Civilian" width="40" height="40"></div>
                    <h3 class="uc-card-title">Civilian</h3>
                    <span class="uc-badge uc-badge--teal">Base Role</span>
                    <p class="uc-caption">Shares the main word and works to identify Undercover and Mr. White.</p>
                </article>
                <article class="uc-role-card uc-role-card--undercover">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/roles/undercover.svg') }}" alt="Undercover" width="40" height="40"></div>
                    <h3 class="uc-card-title">Undercover</h3>
                    <span class="uc-badge uc-badge--indigo">Base Role</span>
                    <p class="uc-caption">Holds a subtly different related word and blends into the group.</p>
                </article>
                <article class="uc-role-card uc-role-card--mrwhite">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/roles/mr-white.svg') }}" alt="Mr. White" width="40" height="40"></div>
                    <h3 class="uc-card-title">Mr. White</h3>
                    <span class="uc-badge uc-badge--amber">Base Role</span>
                    <p class="uc-caption">Receives no word and can still win by guessing the Civilian word if caught.</p>
                </article>
            </div>
        </section>

        {{-- Special Modifiers --}}
        <section class="uc-panel">
            <span class="uc-eyebrow">SPECIAL MODIFIERS (5)</span>
            <h2 class="uc-section-title" style="margin: 0.25rem 0 1rem;">Optional Twist Roles</h2>
            <div class="uc-modifier-grid">
                <article class="uc-role-card uc-role-card--joyfool">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/modifiers/joy-fool.svg') }}" alt="Joy Fool" width="36" height="36"></div>
                    <h3 class="uc-card-title">Joy Fool</h3>
                    <span class="uc-badge uc-badge--amber">Modifier</span>
                    <p class="uc-caption">Earns +4 bonus if voted out in Round 1.</p>
                </article>
                <article class="uc-role-card uc-role-card--revenger">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/modifiers/revenger.svg') }}" alt="Revenger" width="36" height="36"></div>
                    <h3 class="uc-card-title">Revenger</h3>
                    <span class="uc-badge uc-badge--rose">Modifier</span>
                    <p class="uc-caption">Eliminates one chosen player upon exit.</p>
                </article>
                <article class="uc-role-card uc-role-card--lovers">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/modifiers/lovers.svg') }}" alt="Lovers" width="36" height="36"></div>
                    <h3 class="uc-card-title">Lovers</h3>
                    <span class="uc-badge uc-badge--rose">Pair Modifier</span>
                    <p class="uc-caption">Linked pair; if one falls, the other follows.</p>
                </article>
                <article class="uc-role-card uc-role-card--ghost">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/modifiers/ghost.svg') }}" alt="Ghost" width="36" height="36"></div>
                    <h3 class="uc-card-title">Ghost</h3>
                    <span class="uc-badge uc-badge--slate">Modifier</span>
                    <p class="uc-caption">Keeps voting rights after elimination.</p>
                </article>
                <article class="uc-role-card uc-role-card--mrmeme">
                    <div class="uc-role-card__art"><img src="{{ asset('assets/images/undercover/modifiers/mr-meme.svg') }}" alt="Mr. Meme" width="36" height="36"></div>
                    <h3 class="uc-card-title">Mr. Meme</h3>
                    <span class="uc-badge uc-badge--teal">Modifier</span>
                    <p class="uc-caption">Gives clues silently via gestures only.</p>
                </article>
            </div>
        </section>
    </div>
</div>
@endsection
