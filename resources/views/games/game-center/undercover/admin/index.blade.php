@extends('layouts.admin')

@section('title', 'UNDERCOVER Host — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Interactive Gaming Arena</span>
        <h1>UNDERCOVER Host</h1>
        <p>Manage word pairs, create multi-game rooms, and host live sessions.</p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        @if (session('success'))
            <div class="uc-panel" style="border-color: var(--uc-teal); background: var(--uc-teal-soft); color: var(--uc-navy-midnight);">
                <strong>Success:</strong> {{ session('success') }}
            </div>
        @endif

        {{-- Host Overview Banner --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER</span>
                    <h2 class="uc-section-title" style="margin-top: 0.35rem;">Host Control Hub</h2>
                    <p class="uc-body-text" style="margin-top: 0.45rem;">
                        Configure Indonesian word pairs, set up multi-game rooms with custom roles, and moderate each round live.
                    </p>
                </div>
                <button type="button" id="btn-uc-open-active-rooms" class="uc-btn uc-btn--amber">
                    Active Rooms ({{ $activeRooms->count() }})
                </button>
            </div>
        </section>

        {{-- Host Actions --}}
        <section style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.25rem;">
            <article class="uc-panel">
                <h3 class="uc-card-title">Create Room &amp; Setup</h3>
                <p class="uc-body-text" style="margin: 0.4rem 0 1.1rem;">
                    Create a room with a 6-digit code, role distribution, special modifiers, and a word pair snapshot.
                </p>
                <a href="{{ route('undercover.admin.rooms.create') }}" class="uc-btn uc-btn--primary" id="btn-uc-admin-create-room">
                    Create Room
                </a>
            </article>

            <article class="uc-panel">
                <h3 class="uc-card-title">Word Pair Management</h3>
                <p class="uc-body-text" style="margin: 0.4rem 0 1.1rem;">
                    Browse built-in Indonesian word pairs by difficulty or create and manage custom pairs.
                </p>
                <a href="{{ route('undercover.admin.word-pairs.index') }}" class="uc-btn uc-btn--teal" id="btn-uc-admin-word-pairs">
                    Manage Word Pairs
                </a>
            </article>
        </section>
    </div>

    {{-- Active Rooms Modal --}}
    <div id="uc-active-rooms-modal" hidden role="dialog" aria-modal="true" aria-labelledby="uc-active-rooms-title"
        style="position: fixed; inset: 0; z-index: 9950; display: flex; align-items: center; justify-content: center; padding: 18px; background: rgba(16, 26, 43, 0.72); backdrop-filter: blur(4px);">
        <div class="uc-panel" style="max-width: 680px; width: 100%; max-height: 85vh; display: flex; flex-direction: column; gap: 1rem; overflow: hidden;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem;">
                <div>
                    <span class="uc-eyebrow">HOST SESSIONS</span>
                    <h3 id="uc-active-rooms-title" class="uc-section-title" style="margin-top: 0.15rem;">Active Undercover Rooms</h3>
                </div>
                <button type="button" id="btn-uc-close-active-rooms" class="uc-btn uc-btn--secondary" style="min-height: 38px; padding: 0.35rem 0.85rem;">
                    Close
                </button>
            </div>

            <div style="overflow-y: auto; display: flex; flex-direction: column; gap: 0.75rem; padding-right: 2px;">
                @forelse ($activeRooms as $activeRoom)
                    @php
                        $latestGame = $activeRoom->games->first();
                        $joinedCount = $activeRoom->players->count();
                        $capacity = $latestGame?->total_players ?? 0;
                        $phaseLabel = $latestGame ? ucwords(str_replace('_', ' ', $latestGame->current_phase)) : 'Setup';
                    @endphp
                    <div class="uc-panel uc-panel--ivory" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.85rem; padding: 0.95rem 1.1rem;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                                <span class="uc-room-code" style="font-size: 1.1rem;">{{ $activeRoom->room_code }}</span>
                                <span class="uc-badge {{ $activeRoom->status === 'active' ? 'uc-badge--teal' : 'uc-badge--amber' }}">
                                    {{ ucfirst($activeRoom->status) }}
                                </span>
                                @if ($latestGame)
                                    <span class="uc-badge uc-badge--indigo">Game #{{ $latestGame->game_number }} • {{ $phaseLabel }}</span>
                                @endif
                            </div>
                            <p class="uc-caption" style="margin: 0.35rem 0 0;">
                                Players: {{ $joinedCount }} / {{ $capacity }} &bull; Last activity: {{ ($activeRoom->last_activity_at ?? $activeRoom->created_at)?->diffForHumans() }}
                            </p>
                        </div>
                        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center;">
                            <a href="{{ route('undercover.admin.rooms.lobby', $activeRoom) }}" class="uc-btn uc-btn--teal" style="min-height: 40px;">
                                Open Lobby
                            </a>
                            <form action="{{ route('undercover.admin.rooms.close', $activeRoom) }}" method="POST" style="display: inline;">
                                @csrf
                                <input type="hidden" name="redirect_to" value="hub">
                                <button type="button"
                                    class="uc-btn uc-btn--secondary js-uc-delete-room"
                                    data-room-code="{{ $activeRoom->room_code }}"
                                    style="min-height: 40px; border-color: var(--uc-rose); color: #8B2635;">
                                    Delete
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="uc-panel uc-panel--ivory" style="text-align: center; padding: 1.5rem;">
                        <p class="uc-body-text" style="margin: 0;">You have no active or waiting Undercover rooms right now.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('uc-active-rooms-modal');
    const openBtn = document.getElementById('btn-uc-open-active-rooms');
    const closeBtn = document.getElementById('btn-uc-close-active-rooms');
    if (!modal || !openBtn || !closeBtn) return;

    openBtn.addEventListener('click', () => { modal.hidden = false; });
    closeBtn.addEventListener('click', () => { modal.hidden = true; });
    modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.hidden = true;
    });

    modal.querySelectorAll('.js-uc-delete-room').forEach((btn) => {
        btn.addEventListener('click', () => {
            const form = btn.closest('form');
            const code = btn.dataset.roomCode || '';
            if (typeof window.openAdminConfirm === 'function') {
                window.openAdminConfirm({
                    title: 'Delete Undercover Room',
                    message: `Delete/close room ${code}? Players will no longer be able to join or play.`,
                    confirmText: 'Delete Room',
                    onConfirm: () => { if (form) form.submit(); },
                });
            } else if (form) {
                form.submit();
            }
        });
    });
});
</script>
@endsection
