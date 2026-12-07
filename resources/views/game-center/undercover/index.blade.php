@extends('layouts.app')

@section('title', 'UNDERCOVER — BYC Growth Game Center')

@section('content')
<div class="uc-page uc-theme" style="max-width: 980px; margin: 0 auto; padding: 18px 0 40px;">
    <div style="display: flex; flex-direction: column; gap: 22px;">
        {{-- Hero Card (Clean, concise, adapted from Werewolf layout) --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.5rem;">
                <div style="max-width: 660px;">
                    <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.85rem;">
                        <span class="uc-badge" style="background: rgba(57, 124, 120, 0.28); color: #DDF3F1; border-color: rgba(57, 124, 120, 0.5);">Game 04</span>
                        <span class="uc-badge" style="background: rgba(255, 255, 255, 0.08); color: #EBD4A4; border-color: rgba(215, 173, 102, 0.28);">Social Deduction</span>
                        <span class="uc-badge" style="background: rgba(255, 255, 255, 0.08); color: #C3CCD9; border-color: rgba(255, 255, 255, 0.16);">Guest Play Supported</span>
                    </div>

                    <h1 class="uc-display-title">UNDERCOVER</h1>
                    <p class="uc-eyebrow" style="margin-top: 0.3rem;">A Social Deduction Game by BYC GROWTH</p>
                    <p class="uc-body-text" style="margin-top: 0.75rem;">
                        Each player receives a secret word on their own device. Civilians share the same word, Undercovers hold a closely related word, and Mr. White receives no word at all. Give spoken clues in real life and vote out the hidden infiltrators.
                    </p>

                    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-top: 1.25rem;">
                        <a href="{{ route('undercover.member.roles') }}" class="uc-btn uc-btn--secondary" id="btn-uc-member-roles" style="background: rgba(255, 255, 255, 0.08); color: #FAF9F5; border-color: rgba(255, 255, 255, 0.2);">
                            Roles &amp; Modifiers (8)
                        </a>
                    </div>
                </div>
                <img src="{{ asset('assets/images/undercover/brand/mystery-emblem.svg') }}" alt="Undercover Emblem" width="84" height="84">
            </div>
        </section>

        {{-- Room Join Entry Point (Placeholder until S6) --}}
        <section class="uc-panel" aria-label="Join Undercover Room">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.15rem;">
                <div>
                    <span class="uc-eyebrow">ENTER ROOM</span>
                    <h2 class="uc-section-title" style="margin-top: 0.25rem;">Join an Undercover Room</h2>
                    <p class="uc-body-text" style="margin-top: 0.25rem;">
                        Enter the 6-digit code shared by your Host and choose your room nickname.
                    </p>
                </div>
                <span class="uc-badge uc-badge--amber">Room Joining Coming Soon</span>
            </div>

            <div style="display: grid; grid-template-columns: minmax(170px, 240px) 1fr; gap: 0.9rem;">
                <div>
                    <label for="uc-preview-room-code" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.35rem;">6-Digit Room Code</label>
                    <input id="uc-preview-room-code" type="text" maxlength="6" placeholder="000000" disabled class="uc-input" style="font-family: var(--uc-font-mono); letter-spacing: 0.18em; text-align: center;">
                </div>
                <div>
                    <label for="uc-preview-nickname" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.35rem;">Your Nickname (Max 24 chars)</label>
                    <input id="uc-preview-nickname" type="text" maxlength="24" placeholder="Enter your nickname" disabled class="uc-input">
                </div>
            </div>

            <div style="margin-top: 1rem;">
                <button type="button" class="uc-btn uc-btn--primary" disabled aria-disabled="true">
                    Join Room (Coming Soon)
                </button>
            </div>
        </section>
    </div>
</div>
@endsection
