@extends('layouts.app')

@section('title', "Kartu Rahasia {$roomCode} — UNDERCOVER")

@section('content')
<div class="uc-page uc-theme" style="max-width: 640px; margin: 0 auto; padding: 24px 0 48px;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem; align-items: center;">
        <section class="uc-hero-banner" style="width: 100%; box-sizing: border-box;">
            <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER</span>
            <h1 class="uc-section-title" style="margin-top: 0.25rem;">
                Kartu Rahasia • Room <span class="uc-room-code" style="font-size: 1.25rem;">{{ $roomCode }}</span>
            </h1>
            <p class="uc-body-text" style="margin-top: 0.35rem;">
                A Social Deduction Game by BYC GROWTH • Pastikan layar perangkat hanya terlihat oleh Anda.
            </p>
        </section>

        <div id="uc-card-error" hidden class="uc-panel" style="width: 100%; box-sizing: border-box; border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;">
            <strong id="uc-card-error-text">Gagal memuat kartu rahasia.</strong>
            <div style="margin-top: 0.75rem;">
                <a href="{{ route('undercover.member.index') }}" class="uc-btn uc-btn--primary">Buka Halaman Join</a>
            </div>
        </div>

        {{-- Sealed Card State --}}
        <div id="uc-card-sealed" class="uc-secret-card uc-secret-card--hidden">
            <div class="uc-secret-card__pattern" style="background-image: url('{{ asset('assets/images/undercover/brand/card-back-pattern.svg') }}');"></div>
            <div style="position: relative; z-index: 1;">
                <img src="{{ asset('assets/images/undercover/brand/mystery-emblem.svg') }}" alt="Undercover" width="52" height="52">
                <h2 class="uc-card-title" style="color: #FAF9F5; margin-top: 0.75rem;" id="uc-sealed-nickname">Memuat...</h2>
                <p class="uc-caption" style="color: var(--uc-text-on-dark-muted); margin: 0.4rem 0 1.25rem;">
                    Ketuk tombol di bawah untuk membuka kata rahasia Anda.
                </p>
                <button type="button" id="btn-uc-reveal-card" class="uc-btn uc-btn--amber">
                    Buka Kartu Rahasia
                </button>
            </div>
        </div>

        {{-- Revealed Card State --}}
        <div id="uc-card-revealed" hidden class="uc-secret-card uc-secret-card--word">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;">
                <span class="uc-eyebrow" id="uc-card-eyebrow">KATA RAHASIA ANDA</span>
                <span class="uc-badge uc-badge--teal" id="uc-card-status-badge">Aktif</span>
            </div>

            <div id="uc-word-box" class="uc-word-box">
                <span class="uc-caption" style="display: block; margin-bottom: 0.35rem;">Ingat kata ini dan beri petunjuk secara lisan</span>
                <div class="uc-secret-word-text" id="uc-secret-word">-</div>
            </div>

            <div id="uc-mrwhite-box" hidden class="uc-mrwhite-box">
                <img src="{{ asset('assets/images/undercover/roles/mr-white.svg') }}" alt="Mr. White" width="48" height="48">
                <div class="uc-section-title" style="margin-top: 0.5rem;">Kamu adalah Mr. White</div>
                <p class="uc-body-text" style="margin-top: 0.35rem;" id="uc-mrwhite-notice">
                    Kamu tidak mendapatkan kata rahasia. Dengarkan petunjuk pemain lain dengan cermat!
                </p>
            </div>

            <div id="uc-modifier-box" hidden style="margin-top: 0.75rem; padding: 0.85rem 1rem; border-radius: 12px; background: var(--uc-indigo-soft); border: 1px solid var(--uc-indigo-border);">
                <span class="uc-eyebrow" style="color: var(--uc-indigo);">SPECIAL MODIFIER</span>
                <div class="uc-card-title" style="margin-top: 0.2rem;" id="uc-modifier-title">-</div>
                <p class="uc-caption" style="margin: 0.25rem 0 0;" id="uc-modifier-desc">-</p>
            </div>

            <div id="uc-lovers-box" hidden class="uc-lovers-notice">
                <img src="{{ asset('assets/images/undercover/modifiers/lovers.svg') }}" alt="Lovers" width="30" height="30">
                <span><strong>Lovers Partner:</strong> Pasangan rahasia Anda adalah <strong id="uc-lovers-partner-name">-</strong>.</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 0.6rem; margin-top: 1.25rem;">
                <button type="button" id="btn-uc-confirm-card" class="uc-btn uc-btn--teal" style="width: 100%;">
                    Saya Sudah Membaca Kartu
                </button>
                <button type="button" id="btn-uc-hide-card" class="uc-btn uc-btn--secondary" style="width: 100%;">
                    Sembunyikan Kembali
                </button>
                <a href="{{ route('undercover.member.play', ['roomCode' => $roomCode]) }}" id="btn-uc-go-play" class="uc-btn uc-btn--primary" style="width: 100%; box-sizing: border-box;">
                    Ke Halaman Round &amp; Giliran
                </a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roomCode = @json($roomCode);
    const tokenKey = 'uc_device_token_' + roomCode;
    const token = localStorage.getItem(tokenKey);

    const errorBox = document.getElementById('uc-card-error');
    const errorText = document.getElementById('uc-card-error-text');
    const sealedBox = document.getElementById('uc-card-sealed');
    const revealedBox = document.getElementById('uc-card-revealed');
    const confirmBtn = document.getElementById('btn-uc-confirm-card');

    const modifierDescriptions = {
        joy_fool: 'Kamu tetap di tim Civilian dan mendapat bonus +4 poin jika tereliminasi langsung oleh voting pada Round 1.',
        revenger: 'Jika kamu tereliminasi karena sebab apa pun, kamu mendapat 1 kesempatan (30 detik) untuk mengeliminasi 1 pemain hidup.',
        lovers: 'Kamu terhubung dengan pasangan Lovers. Jika salah satu tereliminasi, pasangannya ikut tereliminasi.',
        ghost: 'Jika tereliminasi, kamu tetap memiliki hak voting pada ronde-ronde berikutnya.',
        mr_meme: 'Saat giliran memberi petunjuk, kamu tidak boleh berbicara dan hanya boleh menggunakan gestur/ekspresi.'
    };

    if (!token) {
        sealedBox.hidden = true;
        errorBox.hidden = false;
        errorText.textContent = 'Token perangkat tidak ditemukan. Silakan join kembali dari perangkat Anda.';
        return;
    }

    async function loadCard() {
        const res = await fetch("{{ route('undercover.member.my-card', ['roomCode' => $roomCode]) }}", {
            headers: { 'Accept': 'application/json', 'X-Undercover-Token': token }
        });
        const data = await res.json();
        if (res.status === 401 || res.status === 403) {
            sealedBox.hidden = true;
            revealedBox.hidden = true;
            errorBox.hidden = false;
            errorText.textContent = data.message || 'Kartu belum tersedia atau akses Anda tidak valid.';
            return;
        }
        if (!res.ok || !data.success) return;

        document.getElementById('uc-sealed-nickname').textContent = 'Pemain: ' + data.nickname;

        if (data.card_type === 'mr_white') {
            revealedBox.className = 'uc-secret-card uc-secret-card--mrwhite';
            document.getElementById('uc-card-eyebrow').textContent = 'IDENTITAS KHUSUS';
            document.getElementById('uc-word-box').hidden = true;
            document.getElementById('uc-mrwhite-box').hidden = false;
            document.getElementById('uc-mrwhite-notice').textContent = data.identity_notice;
        } else {
            revealedBox.className = 'uc-secret-card uc-secret-card--word';
            document.getElementById('uc-card-eyebrow').textContent = 'KATA RAHASIA ANDA';
            document.getElementById('uc-word-box').hidden = false;
            document.getElementById('uc-mrwhite-box').hidden = true;
            document.getElementById('uc-secret-word').textContent = data.word;
        }

        if (data.special_role) {
            document.getElementById('uc-modifier-box').hidden = false;
            document.getElementById('uc-modifier-title').textContent = data.special_role_label;
            document.getElementById('uc-modifier-desc').textContent = modifierDescriptions[data.special_role] || '';
        }

        if (data.lovers_partner) {
            document.getElementById('uc-lovers-box').hidden = false;
            document.getElementById('uc-lovers-partner-name').textContent = data.lovers_partner;
        }

        if (data.is_confirmed) {
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Sudah Dikonfirmasi ✓';
            document.getElementById('uc-card-status-badge').textContent = 'Terkonfirmasi';
        }
    }

    document.getElementById('btn-uc-reveal-card').addEventListener('click', function () {
        sealedBox.hidden = true;
        revealedBox.hidden = false;
    });

    document.getElementById('btn-uc-hide-card').addEventListener('click', function () {
        revealedBox.hidden = true;
        sealedBox.hidden = false;
    });

    confirmBtn.addEventListener('click', async function () {
        confirmBtn.disabled = true;
        const res = await fetch("{{ route('undercover.member.my-card.confirm', ['roomCode' => $roomCode]) }}", {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Undercover-Token': token
            }
        });
        const data = await res.json();
        if (res.ok && data.success) {
            confirmBtn.textContent = 'Sudah Dikonfirmasi ✓';
            document.getElementById('uc-card-status-badge').textContent = 'Terkonfirmasi';
        } else {
            confirmBtn.disabled = false;
        }
    });

    loadCard();
});
</script>
@endsection
