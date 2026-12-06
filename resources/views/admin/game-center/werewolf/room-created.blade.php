@extends('layouts.admin')

@section('title', 'Room Created — Werewolf — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Werewolf Moderator &bull; Step 2 of 2</span>
        <h1>Room Created</h1>
        <p>Share the 6-digit room access code with participants so they can join on their devices.</p>
    </div>
    <div class="admin-header-actions">
        <a href="{{ route('werewolf.admin.index') }}" class="button button-ghost" style="border: 1px solid var(--line);">
            &larr; Back to Werewolf
        </a>
    </div>
</div>
@endsection

@section('content')
<div class="ww-page ww-theme" style="padding: 0; max-width: 100%;">
    <section class="ww-hero-card ww-hero-card--compact">
        <div class="ww-hero-badge-row">
            <span class="ww-badge">Room Status: {{ ucfirst($room->status) }}</span>
            <span class="ww-badge ww-badge--maroon">{{ $room->player_capacity }} Players Capacity</span>
        </div>

        <div class="ww-room-code-box">
            <span class="ww-code-caption">6-Digit Room Access Code</span>
            <div class="ww-code-display-row">
                <strong class="ww-room-code" id="ww-created-room-code">{{ $room->room_code }}</strong>
                <button
                    type="button"
                    class="button button-primary ww-action-btn"
                    id="btn-ww-copy-room-code"
                    data-copy-code="{{ $room->room_code }}"
                >
                    Copy Code
                </button>
            </div>
        </div>

        <div class="ww-created-factions">
            <span class="ww-faction-pill is-good">Good Faction: {{ $goodCount }}</span>
            <span class="ww-faction-pill is-evil">Evil Faction: {{ $evilCount }}</span>
        </div>
    </section>

    <div class="ww-created-grid">
        <section class="ww-config-panel">
            <div class="ww-config-panel-head">
                <div>
                    <span class="ww-badge">Configured Roles</span>
                    <h2>Role Distribution ({{ $room->player_capacity }} Total)</h2>
                </div>
            </div>

            <div class="ww-summary-list">
                @foreach (($room->role_distribution ?? []) as $roleKey => $count)
                    @if ((int) $count > 0)
                        @php
                            $roleMeta = $roleLabels[$roleKey] ?? null;
                            $label = $roleMeta['name'] ?? ucwords(str_replace('_', ' ', $roleKey));
                            $faction = $roleMeta['faction'] ?? 'Good';
                            $isEvil = $faction === 'Evil';
                        @endphp
                        <div class="ww-summary-item">
                            <div class="ww-summary-left">
                                <span class="ww-faction-pill {{ $isEvil ? 'is-evil' : 'is-good' }}">{{ $faction }}</span>
                                <strong>{{ $label }}</strong>
                            </div>
                            <span class="ww-summary-count">&times; {{ $count }}</span>
                        </div>
                    @endif
                @endforeach
            </div>
        </section>

        <section class="ww-config-panel">
            <div class="ww-config-panel-head">
                <div>
                    <span class="ww-badge">Phase Timings</span>
                    <h2>Configured Durations</h2>
                </div>
            </div>

            @php
                $durationNames = [
                    'role_turn' => 'Night Role Decision',
                    'alpha_wolf' => 'Alpha Wolf Decision',
                    'cupid' => 'Cupid Selection',
                    'discussion' => 'Day Discussion',
                ];
            @endphp
            <div class="ww-summary-list">
                @foreach (($room->phase_durations ?? []) as $key => $seconds)
                    @php $secs = (int) $seconds; @endphp
                    <div class="ww-summary-item">
                        <strong>{{ $durationNames[$key] ?? ucwords(str_replace('_', ' ', $key)) }}</strong>
                        <span class="ww-summary-count">{{ $secs }}s ({{ intdiv($secs, 60) }}m {{ $secs % 60 }}s)</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <div class="ww-form-footer" style="margin-top: 22px;">
        <a href="{{ route('werewolf.admin.index') }}" class="button button-ghost ww-action-btn ww-action-btn--outline" id="btn-ww-back-to-werewolf">
            Back to Werewolf
        </a>
        <a href="{{ route('werewolf.admin.rooms.lobby', $room) }}" class="button button-primary ww-action-btn" id="btn-ww-open-room-lobby">
            Open Room Lobby &rarr;
        </a>
    </div>
</div>
@endsection
