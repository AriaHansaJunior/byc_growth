@extends('layouts.admin')

@section('title', 'Create Custom Room — Werewolf — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Werewolf Moderator &bull; Step 1 of 2</span>
        <h1>Custom Room Configuration</h1>
        <p style="max-width: 100%;">Configure player capacity, role distribution, and phase durations before generating the 6-digit room code.</p>
    </div>
</div>
@endsection

@section('content')
@php
    $rolesByKey = collect($rolesCatalog)->keyBy('key');
    $mandatoryKeys = ['werewolf', 'villager', 'seer', 'doctor'];
    $optionalKeys = ['witch', 'hunter', 'cupid', 'mayor', 'alpha_wolf', 'sorcerer', 'minion'];
    $initialPlayers = (int) old('player_capacity', $defaultTemplate['player_capacity']);
    $oldRoles = old('roles', $defaultTemplate['roles']);
    $oldOptional = old('enabled_optional_roles', []);
    $oldDurations = old('phase_durations', $defaultDurations);
@endphp

<div class="ww-page ww-theme" style="padding: 0; max-width: 100%;">
    <form
        method="POST"
        action="{{ route('werewolf.admin.rooms.store') }}"
        class="ww-room-form"
        id="ww-create-room-form"
        novalidate
        data-single-max='@json($singleMaxRoles)'
        data-good-roles='@json($goodFactionRoles)'
        data-evil-roles='@json($evilFactionRoles)'
    >
        @csrf

        @if ($errors->any())
            <div class="ww-server-errors" role="alert">
                <strong>Please fix the following configuration issues:</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Section 1: Player Settings --}}
        <section class="ww-config-panel">
            <div class="ww-config-panel-head">
                <div>
                    <span class="ww-badge">1. Player Settings</span>
                    <h2>Total Players</h2>
                </div>
                <button type="button" class="button button-primary ww-action-btn ww-template-btn" id="btn-ww-apply-template">
                    Apply Recommended Template
                </button>
            </div>

            <div class="ww-player-row">
                <div class="ww-field-group">
                    <label for="ww-player-capacity" class="ww-field-label">Player Capacity (Minimum 5)</label>
                    <input
                        type="number"
                        id="ww-player-capacity"
                        name="player_capacity"
                        min="7"
                        step="1"
                        required
                        value="{{ $initialPlayers }}"
                        class="ww-number-input ww-number-input--lg"
                    >
                    <p class="ww-field-help">
                        Admin acts as the non-playing Automated Moderator and is not counted. Supports 5 to 100+ players.
                    </p>
                </div>

                <div class="ww-live-stats" aria-live="polite">
                    <div class="ww-stat-pill" id="ww-allocation-pill">
                        <span class="ww-stat-label">Allocation</span>
                        <strong id="ww-allocation-indicator">Allocated: {{ $defaultTemplate['total_allocated'] }} / {{ $initialPlayers }} players</strong>
                        <small id="ww-slots-remaining">0 slots remaining</small>
                    </div>
                    <div class="ww-stat-pill ww-stat-pill--good">
                        <span class="ww-stat-label">Good Faction</span>
                        <strong id="ww-good-count">Good Faction: {{ $defaultTemplate['good_count'] }}</strong>
                        <small>Includes Villager, Seer, Doctor &amp; Good allies</small>
                    </div>
                    <div class="ww-stat-pill ww-stat-pill--evil">
                        <span class="ww-stat-label">Evil Faction</span>
                        <strong id="ww-evil-count">Evil Faction: {{ $defaultTemplate['evil_count'] }}</strong>
                        <small>Werewolf, Alpha Wolf &amp; Sorcerer</small>
                    </div>
                </div>
            </div>
        </section>

        {{-- Section 2: Role Settings --}}
        <section class="ww-config-panel">
            <div class="ww-config-panel-head">
                <div>
                    <span class="ww-badge">2. Role Settings</span>
                    <h2>Mandatory &amp; Optional Roles</h2>
                </div>
                <span class="ww-panel-note">Recommended: Seer ~1.5x Doctor &bull; Required: Good &gt; Evil</span>
            </div>

            {{-- Mandatory Roles --}}
            <div class="ww-role-group">
                <h3 class="ww-role-group-title">Mandatory Roles (4) — Always Active (Min 1 each)</h3>
                <div class="ww-config-roles-grid">
                    @foreach ($mandatoryKeys as $roleKey)
                        @php
                            $role = $rolesByKey[$roleKey];
                            $count = (int) ($oldRoles[$roleKey] ?? 1);
                            $isEvil = $role['faction'] === 'Evil';
                        @endphp
                        <div class="ww-role-config-card ww-role-config-card--mandatory {{ $isEvil ? 'is-evil' : 'is-good' }}" data-role-card="{{ $roleKey }}">
                            <div class="ww-role-config-top">
                                <div class="ww-role-mini-art">
                                    @include('games.game-center.werewolf.partials.role-illustration', ['roleKey' => $roleKey])
                                </div>
                                <div class="ww-role-config-meta">
                                    <div class="ww-role-badges-inline">
                                        <span class="ww-category-pill">Mandatory</span>
                                        <span class="ww-faction-pill {{ $isEvil ? 'is-evil' : 'is-good' }}">{{ $role['faction'] }}</span>
                                    </div>
                                    <h4>{{ $role['name'] }}</h4>
                                </div>
                            </div>
                            <div class="ww-stepper-row">
                                <button type="button" class="ww-stepper-btn" data-step="-1" data-target="{{ $roleKey }}" aria-label="Decrease {{ $role['name'] }}">&minus;</button>
                                <input
                                    type="number"
                                    name="roles[{{ $roleKey }}]"
                                    id="ww-role-input-{{ $roleKey }}"
                                    data-role-input="{{ $roleKey }}"
                                    data-mandatory="1"
                                    min="1"
                                    step="1"
                                    value="{{ $count }}"
                                    class="ww-number-input ww-stepper-input"
                                >
                                <button type="button" class="ww-stepper-btn" data-step="1" data-target="{{ $roleKey }}" aria-label="Increase {{ $role['name'] }}">+</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Optional Roles --}}
            <div class="ww-role-group">
                <h3 class="ww-role-group-title">Optional Roles (7) — Disabled by Default</h3>
                <div class="ww-config-roles-grid">
                    @foreach ($optionalKeys as $roleKey)
                        @php
                            $role = $rolesByKey[$roleKey];
                            $isEnabled = in_array($roleKey, (array) $oldOptional, true);
                            $count = $isEnabled ? max(1, (int) ($oldRoles[$roleKey] ?? 1)) : 0;
                            $isEvil = $role['faction'] === 'Evil';
                            $isSingleMax = in_array($roleKey, $singleMaxRoles, true);
                        @endphp
                        <div class="ww-role-config-card ww-role-config-card--optional {{ $isEvil ? 'is-evil' : 'is-good' }} {{ $isEnabled ? 'is-enabled' : '' }}" data-role-card="{{ $roleKey }}">
                            <div class="ww-role-config-top">
                                <div class="ww-role-mini-art">
                                    @include('games.game-center.werewolf.partials.role-illustration', ['roleKey' => $roleKey])
                                </div>
                                <div class="ww-role-config-meta">
                                    <div class="ww-role-badges-inline">
                                        <span class="ww-category-pill">{{ $isSingleMax ? 'Optional • Max 1' : 'Optional' }}</span>
                                        <span class="ww-faction-pill {{ $isEvil ? 'is-evil' : 'is-good' }}">{{ $role['faction'] }}</span>
                                    </div>
                                    <h4>{{ $role['name'] }}</h4>
                                </div>
                            </div>

                            <label class="ww-optional-toggle">
                                <input
                                    type="checkbox"
                                    name="enabled_optional_roles[]"
                                    value="{{ $roleKey }}"
                                    data-optional-toggle="{{ $roleKey }}"
                                    {{ $isEnabled ? 'checked' : '' }}
                                >
                                <span>Enable {{ $role['name'] }}</span>
                            </label>

                            <div class="ww-stepper-row">
                                <button type="button" class="ww-stepper-btn" data-step="-1" data-target="{{ $roleKey }}" {{ $isEnabled ? '' : 'disabled' }} aria-label="Decrease {{ $role['name'] }}">&minus;</button>
                                <input
                                    type="number"
                                    name="roles[{{ $roleKey }}]"
                                    id="ww-role-input-{{ $roleKey }}"
                                    data-role-input="{{ $roleKey }}"
                                    data-mandatory="0"
                                    data-single-max="{{ $isSingleMax ? '1' : '0' }}"
                                    min="{{ $isEnabled ? 1 : 0 }}"
                                    @if($isSingleMax) max="1" @endif
                                    step="1"
                                    value="{{ $count }}"
                                    {{ $isEnabled ? '' : 'readonly' }}
                                    class="ww-number-input ww-stepper-input"
                                >
                                <button type="button" class="ww-stepper-btn" data-step="1" data-target="{{ $roleKey }}" {{ $isEnabled ? '' : 'disabled' }} aria-label="Increase {{ $role['name'] }}">+</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Section 3: Phase Duration Settings --}}
        <section class="ww-config-panel">
            <div class="ww-config-panel-head">
                <div>
                    <span class="ww-badge">3. Duration Settings</span>
                    <h2>Phase Timers (Seconds)</h2>
                </div>
                <span class="ww-panel-note">Positive whole seconds</span>
            </div>

            <div class="ww-durations-grid">
                @php
                    $durationFields = [
                        'role_turn' => ['label' => 'Night Role Decision', 'hint' => 'Default general turn duration (Werewolf, Seer, Doctor, Witch, Sorcerer)'],
                        'alpha_wolf' => ['label' => 'Alpha Wolf Decision', 'hint' => 'Conversion decision window after Werewolves pick a victim'],
                        'cupid' => ['label' => 'Cupid Selection', 'hint' => 'Pre-Night 1 Lover pairing window'],
                        'discussion' => ['label' => 'Day Discussion', 'hint' => 'Daytime group discussion before voting'],
                    ];
                @endphp

                @foreach ($durationFields as $key => $meta)
                    @php $val = (int) ($oldDurations[$key] ?? $defaultDurations[$key]); @endphp
                    <div class="ww-duration-card">
                        <label for="ww-duration-{{ $key }}" class="ww-field-label">{{ $meta['label'] }}</label>
                        <div class="ww-duration-input-wrap">
                            <input
                                type="text"
                                inputmode="numeric"
                                pattern="\d+"
                                id="ww-duration-{{ $key }}"
                                name="phase_durations[{{ $key }}]"
                                data-duration-input="{{ $key }}"
                                required
                                value="{{ $val }}"
                                class="ww-number-input ww-duration-input"
                            >
                            <span class="ww-duration-unit">sec</span>
                        </div>
                        <div class="ww-duration-readable" data-duration-preview="{{ $key }}">
                            @php
                                $mins = intdiv($val, 60);
                                $secs = $val % 60;
                            @endphp
                            @if($mins > 0 && $secs > 0)
                                = {{ $mins }} min {{ $secs }} sec
                            @elseif($mins > 0)
                                = {{ $mins }} min
                            @else
                                = {{ $secs }} sec
                            @endif
                        </div>
                        <p class="ww-field-help">{{ $meta['hint'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Live Client Validation & Submit Bar --}}
        <div class="ww-config-errors" id="ww-config-errors" hidden role="status" aria-live="polite"></div>

        <div class="ww-form-footer">
            <a href="{{ route('werewolf.admin.index') }}" class="button button-ghost ww-action-btn ww-action-btn--outline">
                Cancel
            </a>
            <button type="submit" class="button button-primary ww-action-btn" id="btn-ww-create-room-next">
                Next: Create Room
            </button>
        </div>
    </form>

    {{-- Confirmation Modal Before Generating Room Code --}}
    <div class="ww-confirm-modal-backdrop" id="ww-create-confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="ww-confirm-modal-title">
        <div class="ww-confirm-modal">
            <span class="ww-badge">Final Check</span>
            <h2 id="ww-confirm-modal-title">Confirm Room Configuration?</h2>
            <p class="ww-field-help">Please double-check your player capacity, roles, and timers before creating the 6-digit room code.</p>
            <div class="ww-confirm-summary" id="ww-confirm-summary"></div>
            <div class="ww-confirm-actions">
                <button type="button" class="button button-ghost ww-action-btn ww-action-btn--outline" id="btn-ww-confirm-cancel">
                    Review Again
                </button>
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-confirm-submit">
                    Confirm &amp; Create Room
                </button>
            </div>
        </div>
    </div>
</div>
@endsection
