@extends('layouts.app')

@section('title', 'UNDERCOVER — BYC Growth Game Center')

@section('content')
<div class="uc-page uc-theme" style="max-width: 980px; margin: 0 auto; padding: 18px 16px 40px;">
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

        {{-- Room Join Entry Point --}}
        <section class="uc-panel" aria-label="Join Undercover Room">
            <div style="margin-bottom: 1.15rem;">
                <span class="uc-eyebrow">ENTER ROOM</span>
                <h2 class="uc-section-title" style="margin-top: 0.25rem;">Join an Undercover Room</h2>
                <p class="uc-body-text" style="margin-top: 0.25rem;">
                    Enter the 6-digit code shared by your Host and choose your room nickname.
                </p>
            </div>

            <form id="uc-join-room-form" action="{{ route('undercover.member.join') }}" method="POST" novalidate>
                @csrf
                <div class="uc-join-grid">
                    <div>
                        <label for="uc-join-room-code" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.35rem;">6-Digit Room Code</label>
                        <input id="uc-join-room-code" name="room_code" type="text" inputmode="numeric" autocomplete="off" maxlength="6" pattern="\d{6}" placeholder="000000" required class="uc-input" style="font-family: var(--uc-font-mono); letter-spacing: 0.18em; text-align: center;">
                    </div>
                    <div>
                        <label for="uc-join-nickname" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.35rem;">Your Nickname (Max 24 chars)</label>
                        <input id="uc-join-nickname" name="nickname" type="text" maxlength="24" autocomplete="nickname" placeholder="Enter your nickname" required class="uc-input">
                    </div>
                </div>

                <div id="uc-join-error" hidden role="alert" style="margin-top: 0.9rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-rose-soft); border: 1px solid var(--uc-rose-border); color: #6E232B; font-size: 0.88rem;"></div>

                <div style="margin-top: 1rem;">
                    <button type="submit" id="btn-uc-join-room" class="uc-btn uc-btn--teal">
                        Join Room
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('uc-join-room-form');
    const codeInput = document.getElementById('uc-join-room-code');
    const nickInput = document.getElementById('uc-join-nickname');
    const errorBox = document.getElementById('uc-join-error');
    const submitBtn = document.getElementById('btn-uc-join-room');

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        errorBox.hidden = true;
        errorBox.textContent = '';

        const roomCode = codeInput.value.trim();
        const nickname = nickInput.value.trim();
        const existingToken = roomCode ? localStorage.getItem('uc_device_token_' + roomCode) : null;

        submitBtn.disabled = true;
        submitBtn.textContent = 'Joining...';

        try {
            const headers = {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            };
            if (existingToken) {
                headers['X-Undercover-Token'] = existingToken;
            }

            const res = await fetch(form.action, {
                method: 'POST',
                headers: headers,
                body: JSON.stringify({ room_code: roomCode, nickname: nickname })
            });

            const data = await res.json();
            if (!res.ok || !data.success) {
                const firstErr = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Gagal bergabung ke Room.');
                errorBox.textContent = firstErr;
                errorBox.hidden = false;
                submitBtn.disabled = false;
                submitBtn.textContent = 'Join Room';
                return;
            }

            localStorage.setItem('uc_device_token_' + data.room_code, data.device_token);
            window.location.href = data.redirect_url;
        } catch (err) {
            errorBox.textContent = 'Terjadi gangguan koneksi. Silakan coba lagi.';
            errorBox.hidden = false;
            submitBtn.disabled = false;
            submitBtn.textContent = 'Join Room';
        }
    });
});
</script>
@endsection
