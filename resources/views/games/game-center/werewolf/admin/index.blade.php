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
    @if (session('success'))
        <div class="ww-flash ww-flash--success" style="margin-bottom: 14px;" role="status">
            <strong>Success:</strong> {{ session('success') }}
        </div>
    @endif
    <section class="ww-hero-card ww-hero-card--admin ww-admin-hub-hero">
        <div class="ww-admin-hub-hero__text">
            <span class="ww-badge">HOST CONTROL HUB</span>
            <h2 class="ww-subtitle" style="margin-top: 10px;">Werewolf Host &amp; Room Hub</h2>
            <p class="ww-lead" style="margin-bottom: 0;">
                Create a room with automatic or custom role distributions, phase timers, and a unique 6-digit code.
            </p>
        </div>

        <div class="ww-admin-hub-hero__cta" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <a href="{{ route('werewolf.admin.rooms.create') }}" class="button button-primary ww-action-btn ww-admin-hub-cta-btn" id="btn-ww-admin-create-room">
                Create Room
            </a>
            <button type="button" class="button button-secondary ww-action-btn" id="btn-ww-open-active-rooms" style="border: 1.5px solid rgba(186, 210, 89, 0.55); background: rgba(255, 255, 255, 0.12); color: #FAF8F1;">
                Active Rooms ({{ $activeRooms->count() }})
            </button>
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

    {{-- Active Rooms Modal --}}
    <div id="ww-active-rooms-modal" class="ww-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="ww-active-rooms-title"
        style="position: fixed; inset: 0; z-index: 9950; display: flex; align-items: center; justify-content: center; padding: 18px; background: rgba(12, 20, 14, 0.72); backdrop-filter: blur(4px);">
        <div style="background: #FAF8F1; color: #162619; border: 1.5px solid rgba(22, 38, 25, 0.16); border-radius: 20px; padding: 22px; max-width: 680px; width: 100%; max-height: 85vh; display: flex; flex-direction: column; gap: 14px; box-shadow: 0 24px 60px rgba(0,0,0,0.35);">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                <div>
                    <span class="ww-badge" style="background: rgba(22,38,25,0.08); color: #162619;">HOST SESSIONS</span>
                    <h3 id="ww-active-rooms-title" style="margin: 6px 0 0; font-size: 1.25rem;">Active Werewolf Rooms</h3>
                </div>
                <button type="button" id="btn-ww-close-active-rooms" class="button button-secondary" style="min-height: 38px; padding: 6px 14px;">
                    Close
                </button>
            </div>

            <div style="overflow-y: auto; display: flex; flex-direction: column; gap: 10px; padding-right: 2px;">
                @forelse ($activeRooms as $activeRoom)
                    @php
                        $phaseLabel = ucwords(str_replace('_', ' ', $activeRoom->current_phase ?? 'lobby'));
                    @endphp
                    <div style="background: #FFFFFF; border: 1px solid rgba(22,38,25,0.14); border-radius: 14px; padding: 14px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <strong style="font-size: 1.1rem; letter-spacing: 0.08em;">{{ $activeRoom->room_code }}</strong>
                                <span class="ww-badge {{ $activeRoom->status === 'active' ? 'ww-badge--maroon' : '' }}">
                                    {{ ucfirst($activeRoom->status) }}
                                </span>
                                <span class="ww-badge" style="background: rgba(22,38,25,0.08); color: #162619;">
                                    Round {{ (int) $activeRoom->current_round }} • {{ $phaseLabel }}
                                </span>
                            </div>
                            <p style="margin: 5px 0 0; font-size: 0.85rem; color: #4A5A4D;">
                                Players: {{ (int) $activeRoom->joined_players_count }} / {{ (int) $activeRoom->player_capacity }} &bull; Updated: {{ $activeRoom->updated_at?->diffForHumans() }}
                            </p>
                        </div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                            <a href="{{ route('werewolf.admin.rooms.lobby', $activeRoom) }}" class="button button-primary ww-action-btn" style="width: auto; min-height: 40px; padding: 8px 16px;">
                                Open Lobby
                            </a>
                            <form action="{{ route('werewolf.admin.rooms.destroy', $activeRoom) }}" method="POST" style="display: inline;">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="button button-secondary"
                                    style="min-height: 40px; padding: 8px 14px; border: 1px solid #d96b6b; color: #991b1b; background: #fff5f5;"
                                    data-admin-confirm="Delete/close room {{ $activeRoom->room_code }}? Players will no longer be able to access this lobby."
                                    data-confirm-title="Delete Werewolf Room"
                                    data-confirm-text="Delete Room"
                                    data-method="DELETE">
                                    Delete
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div style="background: #FFFFFF; border: 1px solid rgba(22,38,25,0.14); border-radius: 14px; padding: 20px; text-align: center;">
                        <p style="margin: 0; color: #4A5A4D;">You have no active or waiting Werewolf rooms right now.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('ww-active-rooms-modal');
    const openBtn = document.getElementById('btn-ww-open-active-rooms');
    const closeBtn = document.getElementById('btn-ww-close-active-rooms');
    if (!modal || !openBtn || !closeBtn) return;

    openBtn.addEventListener('click', () => { modal.hidden = false; });
    closeBtn.addEventListener('click', () => { modal.hidden = true; });
    modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.hidden = true;
    });
});
</script>
@endsection
