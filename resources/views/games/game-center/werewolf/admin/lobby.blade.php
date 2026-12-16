@extends('layouts.admin')

@section('title', 'Room Lobby ' . $room->room_code . ' — Werewolf — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Werewolf Moderator &bull; Live Lobby</span>
        <h1>Room Lobby: {{ $room->room_code }}</h1>
        <p>Monitor connected players, spectators, and room capacity before starting the game.</p>
    </div>
</div>
@endsection

@section('content')
@php
    $roomInfo = $snapshot['room'];
    $roleMonitoring = $snapshot['role_monitoring'];
    $moderator = $snapshot['moderator'] ?? null;
    $participants = $snapshot['participants'];
    $notices = $snapshot['notices'];
    $isWaiting = $roomInfo['status'] === 'waiting';
@endphp

<div
    class="ww-page ww-theme"
    style="padding: 0; max-width: 100%;"
    id="ww-admin-lobby-root"
    data-room-code="{{ $room->room_code }}"
    data-lobby-status-url="{{ route('werewolf.admin.rooms.lobby-status', $room) }}"
    data-poll-seconds="{{ $snapshot['poll_seconds'] }}"
    data-kick-url-template="{{ route('werewolf.admin.rooms.kick', ['room' => $room->id, 'participant' => '__PID__']) }}"
    data-add-bots-url="{{ route('werewolf.admin.rooms.add-bots', $room) }}"
    data-pause-url="{{ route('werewolf.admin.rooms.pause', $room) }}"
    data-resume-url="{{ route('werewolf.admin.rooms.resume', $room) }}"
    data-skip-url="{{ route('werewolf.admin.rooms.skip', $room) }}"
    data-proceed-voting-url="{{ route('werewolf.admin.rooms.proceed-voting', $room) }}"
>
    @if (session('status'))
        <div class="ww-lobby-flash" role="status">{{ session('status') }}</div>
    @endif

    <section class="ww-hero-card ww-hero-card--compact">
        <div class="ww-lobby-top-grid">
            <div>
                <div class="ww-hero-badge-row">
                    <span class="ww-badge" id="ww-lobby-status-badge">Status: {{ ucfirst($roomInfo['status']) }}</span>
                    <span class="ww-badge ww-badge--muted" id="ww-lobby-phase-badge">Phase: {{ ucwords(str_replace('_', ' ', $roomInfo['current_phase'] ?? 'lobby')) }}</span>
                    <span class="ww-badge ww-badge--maroon" id="ww-lobby-capacity-badge">
                        Players: {{ $roomInfo['joined_players_count'] }} / {{ $roomInfo['player_capacity'] }}
                    </span>
                    <span class="ww-badge ww-badge--muted" id="ww-lobby-spectators-badge">
                        Spectators: {{ $roomInfo['spectators_count'] }}
                    </span>
                </div>

                <div class="ww-code-display-row" style="margin-top: 12px;">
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

            <div class="ww-lobby-slots-box">
                <div class="ww-lobby-slot-metric">
                    <span>Available Slots</span>
                    <strong id="ww-lobby-available-slots">{{ $roomInfo['available_slots'] }}</strong>
                </div>
                <div class="ww-lobby-slot-metric">
                    <span>Good / Evil</span>
                    <strong>{{ $goodCount }} / {{ $evilCount }}</strong>
                </div>
            </div>
        </div>

        @if ($roomInfo['status'] === 'completed')
            <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.16); display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px;">
                <div>
                    <strong style="display: block; color: #FAF8F1; font-size: 1rem;">Match Completed</strong>
                    <span style="color: rgba(250,248,241,0.82); font-size: 0.88rem;">Play another round with the same Room Code, or close this match and create a new room.</span>
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                    <form method="POST" action="{{ route('werewolf.admin.rooms.rematch', $room) }}" style="display: inline;">
                        @csrf
                        <button type="submit" id="btn-ww-admin-rematch" class="button button-primary ww-action-btn">
                            Rematch (Same Code)
                        </button>
                    </form>
                    <form method="POST" action="{{ route('werewolf.admin.rooms.destroy', $room) }}" style="display: inline;">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="redirect_to" value="game_center">
                        <button type="submit" id="btn-ww-admin-close-new" class="button button-secondary ww-action-btn" style="border: 1.5px solid rgba(255,255,255,0.35); background: rgba(255,255,255,0.12); color: #FAF8F1;">
                            Close Game
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </section>

    {{-- Live Connection Alerts --}}
    <section class="ww-config-panel" style="margin-bottom: 18px;">
        <div class="ww-config-panel-head" style="margin-bottom: 10px;">
            <div>
                <span class="ww-badge">Connection Feed</span>
                <h2>Live Lobby Activity</h2>
            </div>
            <span class="ww-panel-note">Auto-refreshes every {{ $snapshot['poll_seconds'] }}s</span>
        </div>
        <div id="ww-lobby-notices" class="ww-lobby-notices">
            @forelse ($notices as $notice)
                <div class="ww-notice-item ww-notice-item--{{ $notice['event_type'] }}">
                    <span>{{ $notice['message'] }}</span>
                    <small>{{ $notice['occurred_at'] }}</small>
                </div>
            @empty
                <p class="ww-field-help" style="margin: 0;">Waiting for participants to join room {{ $room->room_code }}...</p>
            @endforelse
        </div>
    </section>

    {{-- Participant Roster --}}
    <section class="ww-config-panel" style="margin-bottom: 18px;">
        @php
            $hasAssignedRoles = collect($participants)->contains(fn ($r) => !empty($r['assigned_role']));
        @endphp
        <div class="ww-config-panel-head ww-roster-head">
            <div>
                <span class="ww-badge">Participants</span>
                <h2>Lobby Roster</h2>
            </div>
            <div class="ww-roster-head-actions">
                <span class="ww-panel-note" id="ww-lobby-roster-count">
                    Players: {{ $roomInfo['joined_players_count'] }} / {{ $roomInfo['player_capacity'] }} &bull; Spectators: {{ $roomInfo['spectators_count'] }}
                </span>
                <button
                    type="button"
                    class="button button-secondary ww-roster-toggle-all-btn"
                    id="btn-ww-toggle-all-roles"
                    {{ $hasAssignedRoles ? '' : 'hidden' }}
                >
                    Show All Faction &amp; Role
                </button>
            </div>
        </div>

        <div class="ww-table-wrap">
            <table class="ww-lobby-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Nickname</th>
                        <th>Connection</th>
                        <th>Joined</th>
                        <th>Type</th>
                        <th>Role</th>
                        <th>Faction</th>
                        <th>Confirmation</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="ww-lobby-participants-body">
                    @forelse ($participants as $row)
                        <tr>
                            <td data-label="#">{{ $row['number'] }}</td>
                            <td data-label="Nickname">
                                <strong>{{ $row['nickname'] }}</strong>
                                @if (!empty($row['is_bot']))
                                    <span class="ww-mini-tag" style="background: rgba(56, 189, 248, 0.16); color: #0369a1; border: 1px solid rgba(56, 189, 248, 0.4);">BOT</span>
                                @endif
                                @if ($row['participation_status'] === 'eliminated')
                                    <span class="ww-mini-tag is-eliminated">Eliminated</span>
                                @endif
                            </td>
                            <td data-label="Connection">
                                <span class="ww-conn-pill {{ $row['connection_status'] === 'connected' ? 'is-connected' : 'is-disconnected' }}">
                                    {{ ucfirst($row['connection_status']) }}
                                </span>
                            </td>
                            <td data-label="Joined">{{ $row['joined_display'] }}</td>
                            <td data-label="Type">
                                <span class="ww-type-pill {{ $row['participant_type'] === 'spectator' ? 'is-spectator' : 'is-player' }}">
                                    {{ ucfirst($row['participant_type']) }}
                                </span>
                            </td>
                            <td data-label="Role">
                                @if ($row['role_name'])
                                    <span class="ww-secret-pill">Hidden</span>
                                @else
                                    &mdash;
                                @endif
                            </td>
                            <td data-label="Faction">
                                @if ($row['original_faction'])
                                    <span class="ww-secret-pill">Hidden</span>
                                @else
                                    &mdash;
                                @endif
                            </td>
                            <td data-label="Confirmation">
                                @if ($row['assigned_role'])
                                    <span class="ww-conn-pill {{ $row['role_confirmed'] ? 'is-connected' : 'is-connecting' }}">
                                        {{ $row['role_confirmed'] ? 'Confirmed' : 'Waiting' }}
                                    </span>
                                @else
                                    &mdash;
                                @endif
                            </td>
                            <td data-label="Action">
                                <div class="ww-row-actions">
                                    @if ($row['assigned_role'])
                                        <button
                                            type="button"
                                            class="ww-reveal-btn"
                                            data-toggle-player-secret="{{ $row['id'] }}"
                                        >
                                            Show
                                        </button>
                                    @endif
                                    @if ($row['participation_status'] !== 'eliminated')
                                        <button
                                            type="button"
                                            class="ww-kick-btn"
                                            data-kick-participant="{{ $row['id'] }}"
                                            data-kick-nickname="{{ $row['nickname'] }}"
                                        >
                                            Kick
                                        </button>
                                    @else
                                        <span class="ww-field-help">Eliminated</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="ww-empty-row">No participants have joined yet. Share code {{ $room->room_code }} to invite players.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Room Configuration Reference & S6 Hook --}}
    <div class="ww-created-grid">
        <section class="ww-config-panel">
            <div class="ww-config-panel-head">
                <div>
                    <span class="ww-badge">Role Distribution</span>
                    <h2>Configured Roles</h2>
                </div>
            </div>
            <div class="ww-summary-list">
                @foreach (($room->role_distribution ?? []) as $roleKey => $count)
                    @if ((int) $count > 0)
                        @php
                            $roleMeta = $roleLabels[$roleKey] ?? null;
                            $label = $roleMeta['name'] ?? ucwords(str_replace('_', ' ', $roleKey));
                            $faction = $roleMeta['faction'] ?? 'Good';
                        @endphp
                        <div class="ww-summary-item">
                            <div class="ww-summary-left">
                                <span class="ww-faction-pill {{ $faction === 'Evil' ? 'is-evil' : 'is-good' }}">{{ $faction }}</span>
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
                    <span class="ww-badge">Moderator Controls</span>
                    <h2 id="ww-moderator-panel-title">{{ $isWaiting ? 'Start Game' : 'Role Reveal Progress' }}</h2>
                </div>
            </div>

            <div id="ww-start-game-box" @if(!$isWaiting) hidden @endif>
                <p class="ww-field-help" id="ww-start-game-hint" style="margin-bottom: 14px;">
                    @if ($roomInfo['can_start'])
                        All {{ $roomInfo['player_capacity'] }} players have joined. Ready to shuffle and assign secret roles.
                    @else
                        Waiting for all players to join before starting the game.
                    @endif
                </p>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                    <form method="POST" action="{{ route('werewolf.admin.rooms.start', $room) }}" id="ww-start-game-form">
                        @csrf
                        <button
                            type="submit"
                            class="button button-primary ww-action-btn"
                            id="btn-ww-start-game"
                            {{ $roomInfo['can_start'] ? '' : 'disabled' }}
                        >
                            Start Game
                        </button>
                    </form>

                    <form
                        method="POST"
                        action="{{ route('werewolf.admin.rooms.destroy', $room) }}"
                        id="ww-delete-lobby-form"
                    >
                        @csrf
                        @method('DELETE')
                        <button type="button" class="ww-danger-btn" id="btn-ww-delete-lobby">
                            Delete Lobby
                        </button>
                    </form>
                </div>

                <div
                    id="ww-start-game-error"
                    class="ww-config-errors"
                    hidden
                    role="alert"
                    style="margin-top: 12px;"
                ></div>

                <div class="ww-bot-controls-box" style="margin-top: 14px; padding-top: 14px; border-top: 1px dashed rgba(25, 43, 26, 0.16);">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                        <label for="ww-add-bot-count" style="font-size: 13px; font-weight: 700; color: #192b1a;">Add Bot Players:</label>
                        <input
                            type="number"
                            id="ww-add-bot-count"
                            min="1"
                            max="15"
                            value="1"
                            class="ww-number-input"
                            style="width: 72px; padding: 7px 10px;"
                        >
                        <button type="button" class="button button-secondary ww-mod-btn" id="btn-ww-add-bots">
                            + Add Bot
                        </button>
                    </div>
                    <p class="ww-field-help" id="ww-add-bot-feedback" style="margin: 6px 0 0; font-size: 12.5px;">
                        Bot melengkapi slot kosong atau otomatis menambah kapasitas (+Villager). Role spesial tetap diprioritaskan untuk manusia (manusia &gt; bot).
                    </p>
                </div>
            </div>

            <div id="ww-role-monitoring-box" @if($isWaiting) hidden @endif>
                <div class="ww-stat-pill is-valid" style="margin-bottom: 14px;">
                    <span class="ww-stat-label">Confirmations</span>
                    <strong id="ww-role-confirmation-progress">
                        Role Confirmation: {{ $roleMonitoring['confirmed_count'] }} / {{ $roleMonitoring['total_players'] }}
                    </strong>
                    <small id="ww-role-waiting-list">
                        @if (count($roleMonitoring['waiting_nicknames']) > 0)
                            Waiting for: {{ implode(', ', $roleMonitoring['waiting_nicknames']) }}
                        @else
                            All eligible players have confirmed their roles.
                        @endif
                    </small>
                </div>

                <div class="ww-mod-engine-box" id="ww-mod-engine-box">
                    <div class="ww-mod-metrics">
                        <div class="ww-stat-pill">
                            <span class="ww-stat-label">Active Scene</span>
                            <strong id="ww-mod-phase-label">{{ $moderator['admin_label'] ?? 'Role Reveal' }}</strong>
                            <small id="ww-mod-active-roles">
                                Active Role: {{ !empty($moderator['active_roles']) ? implode(', ', array_map(fn($r) => ucwords(str_replace('_', ' ', $r)), $moderator['active_roles'])) : 'General Narration (All Players)' }}
                            </small>
                        </div>
                        <div class="ww-stat-pill">
                            <span class="ww-stat-label">Server Countdown</span>
                            <strong id="ww-mod-countdown">{{ $moderator ? ($moderator['is_paused'] ? 'PAUSED (' . $moderator['remaining_seconds'] . 's)' : $moderator['remaining_seconds'] . 's') : '--' }}</strong>
                            <small id="ww-mod-player-health">
                                Living: {{ $moderator['living_players_count'] ?? $roomInfo['joined_players_count'] }} &bull;
                                Connected: {{ $moderator['connected_count'] ?? 0 }} &bull;
                                Disconnected: {{ $moderator['disconnected_count'] ?? 0 }}
                            </small>
                        </div>
                    </div>

                    <div class="ww-mod-narration-preview">
                        <span class="ww-stat-label">Public Narration On Player Screens</span>
                        <strong id="ww-mod-public-title">{{ $moderator['public_title'] ?? '' }}</strong>
                        <p id="ww-mod-public-desc">{{ $moderator['public_description'] ?? '' }}</p>
                    </div>

                    <div class="ww-mod-actions-row">
                        <button
                            type="button"
                            class="button button-secondary ww-mod-btn"
                            id="btn-ww-mod-pause"
                            {{ ($roomInfo['status'] !== 'completed' && $moderator && !$moderator['is_paused'] && $moderator['current_phase'] !== 'role_reveal') ? '' : 'hidden' }}
                            {{ $roomInfo['status'] === 'completed' ? 'disabled' : '' }}
                        >
                            Pause Game
                        </button>
                        <button
                            type="button"
                            class="button button-primary ww-mod-btn"
                            id="btn-ww-mod-resume"
                            {{ ($roomInfo['status'] !== 'completed' && $moderator && $moderator['is_paused']) ? '' : 'hidden' }}
                            {{ $roomInfo['status'] === 'completed' ? 'disabled' : '' }}
                        >
                            Resume Game
                        </button>
                        <button
                            type="button"
                            class="button button-ghost ww-mod-btn ww-mod-btn--warn"
                            id="btn-ww-mod-skip"
                            {{ ($moderator && $moderator['can_skip']) ? '' : 'disabled' }}
                        >
                            Skip Current Phase
                        </button>
                        <button
                            type="button"
                            class="button button-primary ww-mod-btn"
                            id="btn-ww-mod-proceed-voting"
                            {{ ($moderator && $moderator['can_proceed_to_voting']) ? '' : 'hidden' }}
                        >
                            Proceed to Voting
                        </button>
                    </div>

                    <div class="ww-mod-narration-preview" id="ww-mod-werewolf-ops">
                        <span class="ww-stat-label">Werewolf Pack &amp; Alpha Operations</span>
                        <strong id="ww-mod-pack-summary">
                            @php $wOps = $moderator['werewolf_ops'] ?? null; @endphp
                            @if ($wOps)
                                Pack ({{ implode(', ', $wOps['pack_nicknames']) }}) &bull;
                                Good: {{ $wOps['current_good_count'] }} / Evil: {{ $wOps['current_evil_count'] }}
                            @else
                                —
                            @endif
                        </strong>
                        <p id="ww-mod-pack-details">
                            @if ($wOps)
                                Attempt #{{ $wOps['attempt'] }} ({{ ucfirst($wOps['status']) }})
                                @if ($wOps['selected_victim_nickname'])
                                    &bull; Target: {{ $wOps['selected_victim_nickname'] }}
                                @endif
                                @if ($wOps['alpha_decision'])
                                    &bull; Alpha: {{ ucwords(str_replace('_', ' ', $wOps['alpha_decision'])) }}
                                @endif
                            @endif
                        </p>
                    </div>

                    <div class="ww-mod-timeline-wrap">
                        <span class="ww-stat-label">Moderator &amp; Phase Timeline</span>
                        <div class="ww-lobby-notices" id="ww-mod-timeline" style="margin-top: 8px;">
                            @foreach (($moderator['timeline'] ?? []) as $event)
                                <div class="ww-notice-item">
                                    <span>{{ ucwords(str_replace('_', ' ', $event['event_type'])) }} ({{ $event['phase'] }})</span>
                                    <small>{{ $event['occurred_at'] }}</small>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

{{-- Kick Confirmation Modal --}}
<div class="ww-modal-backdrop" id="ww-kick-confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="ww-kick-modal-title">
    <div class="ww-modal-card">
        <h3 id="ww-kick-modal-title">Kick Participant?</h3>
        <p id="ww-kick-modal-body">Are you sure you want to remove this participant?</p>
        <div class="ww-modal-actions">
            <button type="button" class="button button-ghost" id="btn-ww-kick-cancel">Cancel</button>
            <button type="button" class="button button-primary ww-kick-confirm-btn" id="btn-ww-kick-confirm">Confirm Kick</button>
        </div>
    </div>
</div>

{{-- Skip Phase Confirmation Modal --}}
<div class="ww-modal-backdrop" id="ww-skip-confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="ww-skip-modal-title">
    <div class="ww-modal-card">
        <h3 id="ww-skip-modal-title">Skip Current Phase?</h3>
        <p id="ww-skip-modal-body">
            Skipping this phase will immediately advance the game and may remove the opportunity for an active role action. This action is recorded in the moderator log.
        </p>
        <div class="ww-modal-actions">
            <button type="button" class="button ww-modal-cancel-btn" id="btn-ww-skip-cancel">Cancel</button>
            <button type="button" class="button ww-kick-confirm-btn" id="btn-ww-skip-confirm">Confirm Skip</button>
        </div>
    </div>
</div>

{{-- Delete Lobby Confirmation Modal --}}
<div class="ww-modal-backdrop" id="ww-delete-lobby-modal" hidden role="dialog" aria-modal="true" aria-labelledby="ww-delete-lobby-title">
    <div class="ww-modal-card">
        <h3 id="ww-delete-lobby-title">Delete Waiting Lobby?</h3>
        <p id="ww-delete-lobby-body">
            Are you sure you want to delete lobby <strong>{{ $roomInfo['room_code'] }}</strong>? Any joined players will be disconnected and this room code will stop working.
        </p>
        <div class="ww-modal-actions">
            <button type="button" class="button ww-modal-cancel-btn" id="btn-ww-delete-lobby-cancel">Cancel</button>
            <button type="button" class="button ww-kick-confirm-btn" id="btn-ww-delete-lobby-confirm">Confirm Delete Lobby</button>
        </div>
    </div>
</div>
@endsection
