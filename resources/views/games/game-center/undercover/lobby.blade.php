@extends('layouts.app')

@section('title', "Lobby {$roomCode} — UNDERCOVER")

@section('content')
<div class="uc-page uc-theme" style="max-width: 980px; margin: 0 auto; padding: 18px 0 40px;">
    <div style="display: flex; flex-direction: column; gap: 20px;">
        {{-- Hero Header --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.25rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER LOBBY</span>
                    <h1 class="uc-display-title" style="margin-top: 0.25rem;">
                        Room <span class="uc-room-code" id="uc-lobby-room-code">{{ $roomCode }}</span>
                    </h1>
                    <p class="uc-body-text" style="margin-top: 0.45rem;">
                        A Social Deduction Game by BYC GROWTH • Menunggu Host memulai permainan.
                    </p>
                </div>
                <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
                    <button type="button" id="btn-uc-copy-code" class="uc-btn uc-btn--amber">Copy Code</button>
                    <button type="button" id="btn-uc-leave-room" class="uc-btn uc-btn--secondary">Leave Room</button>
                </div>
            </div>
        </section>

        {{-- Auth Error / Reconnect Prompt --}}
        <div id="uc-lobby-error" hidden class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;">
            <strong id="uc-lobby-error-text">Sesi perangkat tidak ditemukan.</strong>
            <div style="margin-top: 0.75rem;">
                <a href="{{ route('undercover.member.index') }}" class="uc-btn uc-btn--primary">Buka Halaman Join</a>
            </div>
        </div>

        {{-- Player Status & Roster --}}
        <section id="uc-lobby-content" class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">PLAYER STATUS</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;">
                        Selamat datang, <span id="uc-me-nickname">...</span>
                    </h2>
                </div>
                <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                    <span id="uc-lobby-capacity-badge" class="uc-badge uc-badge--teal">0 / 0 Pemain</span>
                    <span id="uc-lobby-status-badge" class="uc-badge uc-badge--amber">Waiting</span>
                </div>
            </div>

            <div id="uc-player-list" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 0.75rem;"></div>
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roomCode = @json($roomCode);
    const tokenKey = 'uc_device_token_' + roomCode;
    const token = localStorage.getItem(tokenKey);

    const errorBox = document.getElementById('uc-lobby-error');
    const errorText = document.getElementById('uc-lobby-error-text');
    const contentBox = document.getElementById('uc-lobby-content');
    const meNickEl = document.getElementById('uc-me-nickname');
    const capBadge = document.getElementById('uc-lobby-capacity-badge');
    const statusBadge = document.getElementById('uc-lobby-status-badge');
    const listEl = document.getElementById('uc-player-list');

    if (!token) {
        contentBox.hidden = true;
        errorBox.hidden = false;
        errorText.textContent = 'Token perangkat untuk Room ' + roomCode + ' tidak ditemukan. Silakan join kembali.';
        return;
    }

    let pollTimer = null;
    let hbTimer = null;

    function revokeAndStop(message) {
        localStorage.removeItem(tokenKey);
        if (pollTimer) clearInterval(pollTimer);
        if (hbTimer) clearInterval(hbTimer);
        contentBox.hidden = true;
        errorBox.hidden = false;
        errorText.textContent = message || 'Akses Anda ke Room ini sudah berakhir.';
    }

    async function fetchLobbyState() {
        try {
            const res = await fetch("{{ route('undercover.member.lobby-state', ['roomCode' => $roomCode]) }}", {
                headers: { 'Accept': 'application/json', 'X-Undercover-Token': token }
            });
            const data = await res.json();
            if (res.status === 401 || res.status === 403) {
                revokeAndStop(data.message);
                return;
            }
            if (!res.ok || !data.success) {
                return;
            }

            if (data.game_status === 'active' && data.card_url) {
                if (pollTimer) clearInterval(pollTimer);
                if (hbTimer) clearInterval(hbTimer);
                window.location.href = data.card_url;
                return;
            }

            meNickEl.textContent = data.me.nickname;
            capBadge.textContent = `${data.joined_count} / ${data.max_players} Pemain`;
            statusBadge.textContent = data.room_status === 'waiting' ? 'Menunggu Pemain' : data.room_status;

            listEl.innerHTML = '';
            data.players.forEach(p => {
                const card = document.createElement('div');
                card.className = 'uc-vote-card ' + (p.is_me ? 'uc-vote-card--submitted' : '');
                card.innerHTML = `
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem;">
                        <strong>${p.nickname}${p.is_me ? ' (Kamu)' : ''}</strong>
                        <span class="uc-badge ${p.is_online ? 'uc-badge--teal' : 'uc-badge--slate'}">${p.is_online ? 'Online' : 'Offline'}</span>
                    </div>
                `;
                listEl.appendChild(card);
            });
        } catch (e) {
            // Transient network error: keep valid token and retry on next poll
        }
    }

    async function sendHeartbeat() {
        if (document.hidden) return;
        try {
            const res = await fetch("{{ route('undercover.member.heartbeat', ['roomCode' => $roomCode]) }}", {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Undercover-Token': token
                }
            });
            if (res.status === 401 || res.status === 403) {
                revokeAndStop('Sesi perangkat Anda telah berakhir.');
            }
        } catch (e) {}
    }

    document.getElementById('btn-uc-copy-code').addEventListener('click', async function () {
        await navigator.clipboard.writeText(roomCode);
        this.textContent = 'Copied!';
        setTimeout(() => { this.textContent = 'Copy Code'; }, 1600);
    });

    document.getElementById('btn-uc-leave-room').addEventListener('click', async function () {
        const res = await fetch("{{ route('undercover.member.leave', ['roomCode' => $roomCode]) }}", {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Undercover-Token': token
            }
        });
        const data = await res.json();
        if (res.ok && data.success) {
            if (pollTimer) clearInterval(pollTimer);
            if (hbTimer) clearInterval(hbTimer);
            localStorage.removeItem(tokenKey);
            window.location.href = data.redirect_url;
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            fetchLobbyState();
            sendHeartbeat();
        }
    });

    fetchLobbyState();
    sendHeartbeat();
    pollTimer = setInterval(() => { if (!document.hidden) fetchLobbyState(); }, {{ $pollIntervalSeconds * 1000 }});
    hbTimer = setInterval(sendHeartbeat, {{ $heartbeatIntervalSeconds * 1000 }});
});
</script>
@endsection
