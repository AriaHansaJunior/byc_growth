const GUEST_STORAGE_KEY = 'byc_werewolf_guest';

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

function loadGuestIdentity() {
    try {
        const raw = window.localStorage.getItem(GUEST_STORAGE_KEY);
        if (!raw) {
            return { device_token: '', nickname: '' };
        }
        const parsed = JSON.parse(raw);
        return {
            device_token: typeof parsed.device_token === 'string' ? parsed.device_token : '',
            nickname: typeof parsed.nickname === 'string' ? parsed.nickname : '',
        };
    } catch {
        return { device_token: '', nickname: '' };
    }
}

function saveGuestIdentity(deviceToken, nickname) {
    try {
        window.localStorage.setItem(
            GUEST_STORAGE_KEY,
            JSON.stringify({
                device_token: deviceToken || '',
                nickname: nickname || '',
            })
        );
    } catch {
        // Ignore storage quota errors cleanly
    }
}

function escapeHtml(text) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function initJoinRoomForm() {
    const form = document.getElementById('ww-join-room-form');
    if (!form) {
        return;
    }

    const codeInput = document.getElementById('ww-join-room-code');
    const nicknameInput = document.getElementById('ww-join-nickname');
    const errorBox = document.getElementById('ww-join-error');
    const submitBtn = document.getElementById('btn-ww-join-room');

    if (codeInput) {
        codeInput.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }
            const allowedKeys = ['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'ArrowLeft', 'ArrowRight', 'Home', 'End'];
            if (allowedKeys.includes(event.key)) {
                return;
            }
            if (!/^\d$/.test(event.key)) {
                event.preventDefault();
            }
        });
        codeInput.addEventListener('input', () => {
            const cleaned = codeInput.value.replace(/\D+/g, '').slice(0, 6);
            if (codeInput.value !== cleaned) {
                codeInput.value = cleaned;
            }
        });
    }

    const saved = loadGuestIdentity();
    if (saved.nickname && !nicknameInput.value) {
        nicknameInput.value = saved.nickname;
    }

    codeInput.addEventListener('input', () => {
        codeInput.value = codeInput.value.replace(/\D+/g, '').slice(0, 6);
    });

    let submitting = false;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (submitting) {
            return;
        }

        const roomCode = codeInput.value.trim();
        const nickname = nicknameInput.value.trim();

        if (!/^\d{6}$/.test(roomCode)) {
            errorBox.hidden = false;
            errorBox.textContent = 'Room code must be exactly 6 digits.';
            return;
        }

        if (!nickname || nickname.length > 24) {
            errorBox.hidden = false;
            errorBox.textContent = 'Nickname is required and must be 24 characters or fewer.';
            return;
        }

        submitting = true;
        submitBtn.disabled = true;
        errorBox.hidden = true;
        errorBox.textContent = '';

        const currentIdentity = loadGuestIdentity();
        const headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': getCsrfToken(),
        };
        if (currentIdentity.device_token) {
            headers['X-Werewolf-Device-Token'] = currentIdentity.device_token;
        }

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers,
                body: JSON.stringify({
                    room_code: roomCode,
                    nickname,
                }),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok || !data.success) {
                let message = data.message || 'Unable to join room.';
                if (data.errors) {
                    const firstKey = Object.keys(data.errors)[0];
                    if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey][0]) {
                        message = data.errors[firstKey][0];
                    }
                }
                errorBox.hidden = false;
                errorBox.textContent = message;
                submitting = false;
                submitBtn.disabled = false;
                return;
            }

            saveGuestIdentity(data.device_token, data.self?.nickname || nickname);
            window.location.assign(data.redirect_url);
        } catch {
            errorBox.hidden = false;
            errorBox.textContent = 'Network error while joining room. Please try again.';
            submitting = false;
            submitBtn.disabled = false;
        }
    });
}

function initWaitingRoom() {
    const shell = document.getElementById('ww-waiting-room-shell');
    if (!shell) {
        return;
    }

    const statusUrl = shell.dataset.statusUrl;
    const heartbeatUrl = shell.dataset.heartbeatUrl;
    const heartbeatMs = Math.max(3, Number.parseInt(shell.dataset.heartbeatSeconds || '10', 10)) * 1000;
    const pollMs = Math.max(2, Number.parseInt(shell.dataset.pollSeconds || '5', 10)) * 1000;

    const connBadge = document.getElementById('ww-waiting-conn-badge');
    const heading = document.getElementById('ww-waiting-heading');
    const messageEl = document.getElementById('ww-waiting-message');
    const metaBox = document.getElementById('ww-waiting-meta');
    const roleTypeBadge = document.getElementById('ww-waiting-role-type');
    const roomStatusBadge = document.getElementById('ww-waiting-room-status');
    const alertBox = document.getElementById('ww-waiting-alert');
    const exitBox = document.getElementById('ww-waiting-exit');
    const pulseAnim = document.getElementById('ww-waiting-animation');

    const identity = loadGuestIdentity();
    if (!identity.device_token) {
        connBadge.className = 'ww-conn-pill is-disconnected';
        connBadge.textContent = 'No Session';
        heading.textContent = 'Room session not found';
        messageEl.textContent = 'Please enter the 6-digit room code and your nickname to join.';
        pulseAnim.hidden = true;
        exitBox.hidden = false;
        return;
    }

    let stopped = false;
    let inFlightStatus = false;
    let inFlightHeartbeat = false;
    let statusTimer = null;
    let heartbeatTimer = null;

    function applyStatusPayload(data) {
        const self = data.self || {};
        const room = data.room || {};
        const nickname = self.nickname || identity.nickname || 'Player';

        connBadge.className = 'ww-conn-pill is-connected';
        connBadge.textContent = 'Connected';
        alertBox.hidden = true;
        metaBox.hidden = false;

        roleTypeBadge.textContent = self.participant_type === 'spectator' ? 'Spectator' : 'Player';
        const statusLabel = room.status ? room.status.charAt(0).toUpperCase() + room.status.slice(1) : 'Waiting';
        roomStatusBadge.textContent = `Status: ${statusLabel}`;

        if (
            room.status === 'active' &&
            room.current_phase &&
            room.current_phase !== 'role_reveal' &&
            shell.dataset.playUrl
        ) {
            stopped = true;
            stopTimers();
            window.location.assign(shell.dataset.playUrl);
            return;
        }

        if (
            room.status === 'active' &&
            self.participant_type === 'player' &&
            self.participation_status === 'alive' &&
            shell.dataset.roleRevealUrl
        ) {
            stopped = true;
            stopTimers();
            window.location.assign(shell.dataset.roleRevealUrl);
            return;
        }

        if (self.participation_status === 'eliminated') {
            heading.textContent = `You have been removed from active play, ${nickname}.`;
            messageEl.textContent = 'You remain in read-only spectator mode.';
            pulseAnim.hidden = true;
        } else if (self.participant_type === 'spectator') {
            heading.textContent = `You're watching as a spectator, ${nickname}.`;
            messageEl.textContent = 'The match is already underway. You have spectator access.';
        } else {
            heading.textContent = `You're in the room, ${nickname}.`;
            messageEl.textContent = room.status === 'active'
                ? 'The game has started. Follow the host instructions on screen.'
                : 'Waiting for the host to start the game...';
        }
    }

    function handleSessionExpired() {
        stopped = true;
        stopTimers();
        connBadge.className = 'ww-conn-pill is-disconnected';
        connBadge.textContent = 'Session Ended';
        heading.textContent = 'You are no longer in this room.';
        messageEl.textContent = 'You may have been removed from the waiting lobby or your session expired.';
        pulseAnim.hidden = true;
        exitBox.hidden = false;
    }

    async function fetchStatus() {
        if (stopped || document.hidden || inFlightStatus) {
            return;
        }
        inFlightStatus = true;
        try {
            const res = await fetch(statusUrl, {
                headers: {
                    'Accept': 'application/json',
                    'X-Werewolf-Device-Token': identity.device_token,
                },
            });

            if (res.status === 401) {
                handleSessionExpired();
                return;
            }
            if (!res.ok) {
                throw new Error('Status error');
            }
            const data = await res.json();
            if (data.success) {
                applyStatusPayload(data);
            }
        } catch {
            connBadge.className = 'ww-conn-pill is-connecting';
            connBadge.textContent = 'Reconnecting...';
            alertBox.hidden = false;
            alertBox.textContent = 'Connection interrupted. Retrying automatically...';
        } finally {
            inFlightStatus = false;
        }
    }

    async function sendHeartbeat() {
        if (stopped || document.hidden || inFlightHeartbeat) {
            return;
        }
        inFlightHeartbeat = true;
        try {
            const res = await fetch(heartbeatUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Werewolf-Device-Token': identity.device_token,
                },
            });
            if (res.status === 401) {
                handleSessionExpired();
                return;
            }
            if (res.ok) {
                const data = await res.json();
                if (data.success) {
                    applyStatusPayload(data);
                }
            }
        } catch {
            // Handled gracefully by next heartbeat/poll cycle
        } finally {
            inFlightHeartbeat = false;
        }
    }

    function startTimers() {
        stopTimers();
        if (stopped) {
            return;
        }
        const staggeredPollMs = Math.max(pollMs, 4000) + Math.floor(Math.random() * 1600);
        const staggeredHeartbeatMs = Math.max(heartbeatMs, 25000) + Math.floor(Math.random() * 3000);
        statusTimer = window.setInterval(fetchStatus, staggeredPollMs);
        heartbeatTimer = window.setInterval(sendHeartbeat, staggeredHeartbeatMs);
    }

    function stopTimers() {
        if (statusTimer !== null) {
            window.clearInterval(statusTimer);
            statusTimer = null;
        }
        if (heartbeatTimer !== null) {
            window.clearInterval(heartbeatTimer);
            heartbeatTimer = null;
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopTimers();
        } else if (!stopped) {
            sendHeartbeat();
            fetchStatus();
            startTimers();
        }
    });

    window.addEventListener('pagehide', stopTimers);

    fetchStatus();
    sendHeartbeat();
    startTimers();
}

function initAdminLobby() {
    const root = document.getElementById('ww-admin-lobby-root');
    if (!root) {
        return;
    }

    const statusUrl = root.dataset.lobbyStatusUrl;
    const pollMs = Math.max(2, Number.parseInt(root.dataset.pollSeconds || '3', 10)) * 1000;
    const kickTemplate = root.dataset.kickUrlTemplate || '';
    const addBotsUrl = root.dataset.addBotsUrl || '';

    const statusBadge = document.getElementById('ww-lobby-status-badge');
    const phaseBadge = document.getElementById('ww-lobby-phase-badge');
    const capacityBadge = document.getElementById('ww-lobby-capacity-badge');
    const spectatorsBadge = document.getElementById('ww-lobby-spectators-badge');
    const availableSlotsEl = document.getElementById('ww-lobby-available-slots');
    const rosterCountEl = document.getElementById('ww-lobby-roster-count');
    const noticesEl = document.getElementById('ww-lobby-notices');
    const tbody = document.getElementById('ww-lobby-participants-body');
    const startBox = document.getElementById('ww-start-game-box');
    const startBtn = document.getElementById('btn-ww-start-game');
    const startHint = document.getElementById('ww-start-game-hint');
    const startError = document.getElementById('ww-start-game-error');
    const startForm = document.getElementById('ww-start-game-form');
    const monitoringBox = document.getElementById('ww-role-monitoring-box');
    const modPanelTitle = document.getElementById('ww-moderator-panel-title');
    const confirmProgressEl = document.getElementById('ww-role-confirmation-progress');
    const waitingListEl = document.getElementById('ww-role-waiting-list');

    const modPhaseLabel = document.getElementById('ww-mod-phase-label');
    const modActiveRoles = document.getElementById('ww-mod-active-roles');
    const modCountdown = document.getElementById('ww-mod-countdown');
    const modPlayerHealth = document.getElementById('ww-mod-player-health');
    const modPublicTitle = document.getElementById('ww-mod-public-title');
    const modPublicDesc = document.getElementById('ww-mod-public-desc');
    const modPackSummary = document.getElementById('ww-mod-pack-summary');
    const modPackDetails = document.getElementById('ww-mod-pack-details');
    const modPauseBtn = document.getElementById('btn-ww-mod-pause');
    const modResumeBtn = document.getElementById('btn-ww-mod-resume');
    const modSkipBtn = document.getElementById('btn-ww-mod-skip');
    const modProceedBtn = document.getElementById('btn-ww-mod-proceed-voting');
    const modTimeline = document.getElementById('ww-mod-timeline');
    const toggleAllRolesBtn = document.getElementById('btn-ww-toggle-all-roles');
    const completedBar = document.getElementById('ww-admin-completed-bar');
    const skipModal = document.getElementById('ww-skip-confirm-modal');
    const skipCancelBtn = document.getElementById('btn-ww-skip-cancel');
    const skipConfirmBtn = document.getElementById('btn-ww-skip-confirm');
    const deleteLobbyForm = document.getElementById('ww-delete-lobby-form');
    const deleteLobbyBtn = document.getElementById('btn-ww-delete-lobby');
    const deleteLobbyModal = document.getElementById('ww-delete-lobby-modal');
    const deleteLobbyCancelBtn = document.getElementById('btn-ww-delete-lobby-cancel');
    const deleteLobbyConfirmBtn = document.getElementById('btn-ww-delete-lobby-confirm');

    if (deleteLobbyBtn && deleteLobbyModal && deleteLobbyForm) {
        deleteLobbyBtn.addEventListener('click', () => {
            deleteLobbyModal.hidden = false;
        });
        if (deleteLobbyCancelBtn) {
            deleteLobbyCancelBtn.addEventListener('click', () => {
                deleteLobbyModal.hidden = true;
            });
        }
        deleteLobbyModal.addEventListener('click', (e) => {
            if (e.target === deleteLobbyModal) {
                deleteLobbyModal.hidden = true;
            }
        });
        if (deleteLobbyConfirmBtn) {
            deleteLobbyConfirmBtn.addEventListener('click', () => {
                deleteLobbyConfirmBtn.disabled = true;
                deleteLobbyForm.submit();
            });
        }
    }

    const modal = document.getElementById('ww-kick-confirm-modal');
    const modalBody = document.getElementById('ww-kick-modal-body');
    const cancelBtn = document.getElementById('btn-ww-kick-cancel');
    const confirmBtn = document.getElementById('btn-ww-kick-confirm');

    let pendingKickId = null;
    let inFlight = false;
    let pollTimer = null;
    let latestSnapshot = null;
    const revealedParticipantIds = new Set();

    function getRevealableIds(participants) {
        return (participants || [])
            .filter((row) => Boolean(row.assigned_role || row.role_name || row.original_faction))
            .map((row) => String(row.id));
    }

    function updateToggleAllRolesButton(participants) {
        if (!toggleAllRolesBtn) {
            return;
        }
        const revealableIds = getRevealableIds(participants);
        if (revealableIds.length === 0) {
            toggleAllRolesBtn.hidden = true;
            return;
        }
        toggleAllRolesBtn.hidden = false;
        const allRevealed = revealableIds.every((id) => revealedParticipantIds.has(id));
        toggleAllRolesBtn.textContent = allRevealed ? 'Hide All Faction & Role' : 'Show All Faction & Role';
        toggleAllRolesBtn.classList.toggle('is-active', allRevealed);
    }

    function renderParticipantsRows(room, participants) {
        updateToggleAllRolesButton(participants);

        if (participants.length === 0) {
            tbody.innerHTML = `<tr><td colspan="9" class="ww-empty-row">No participants have joined yet. Share code ${escapeHtml(room.room_code)} to invite players.</td></tr>`;
            return;
        }

        tbody.innerHTML = participants
            .map((row) => {
                const rowId = String(row.id);
                const isConnected = row.connection_status === 'connected';
                const isSpectator = row.participant_type === 'spectator';
                const isEliminated = row.participation_status === 'eliminated';
                const hasSecret = Boolean(row.assigned_role || row.role_name || row.original_faction);
                const isRevealed = hasSecret && revealedParticipantIds.has(rowId);

                const roleHtml = !hasSecret
                    ? '&mdash;'
                    : isRevealed
                        ? (row.role_name ? escapeHtml(row.role_name) : '&mdash;')
                        : '<span class="ww-secret-pill">Hidden</span>';

                const factionPillClass = row.original_faction === 'Evil'
                    ? 'is-evil'
                    : row.original_faction === 'Lovers'
                        ? 'is-lovers'
                        : 'is-good';

                const factionHtml = !hasSecret || !row.original_faction
                    ? '&mdash;'
                    : isRevealed
                        ? `<span class="ww-faction-pill ${factionPillClass}">${escapeHtml(row.original_faction)}</span>`
                        : '<span class="ww-secret-pill">Hidden</span>';

                const confirmHtml = row.assigned_role
                    ? `<span class="ww-conn-pill ${row.role_confirmed ? 'is-connected' : 'is-connecting'}">${row.role_confirmed ? 'Confirmed' : 'Waiting'}</span>`
                    : '&mdash;';

                const toggleBtnHtml = hasSecret
                    ? `<button type="button" class="ww-reveal-btn ${isRevealed ? 'is-revealed' : ''}" data-toggle-player-secret="${escapeHtml(rowId)}">${isRevealed ? 'Hide' : 'Show'}</button>`
                    : '';

                const kickOrElimHtml = isEliminated
                    ? '<span class="ww-field-help">Eliminated</span>'
                    : `<button type="button" class="ww-kick-btn" data-kick-participant="${escapeHtml(row.id)}" data-kick-nickname="${escapeHtml(row.nickname)}">Kick</button>`;

                return `
                <tr>
                    <td data-label="#">${escapeHtml(row.number)}</td>
                    <td data-label="Nickname">
                        <strong>${escapeHtml(row.nickname)}</strong>
                        ${row.is_bot ? '<span class="ww-mini-tag" style="background: rgba(56, 189, 248, 0.16); color: #0369a1; border: 1px solid rgba(56, 189, 248, 0.4);">BOT</span>' : ''}
                        ${isEliminated ? '<span class="ww-mini-tag is-eliminated">Eliminated</span>' : ''}
                    </td>
                    <td data-label="Connection">
                        <span class="ww-conn-pill ${isConnected ? 'is-connected' : 'is-disconnected'}">
                            ${isConnected ? 'Connected' : 'Disconnected'}
                        </span>
                    </td>
                    <td data-label="Joined">${escapeHtml(row.joined_display)}</td>
                    <td data-label="Type">
                        <span class="ww-type-pill ${isSpectator ? 'is-spectator' : 'is-player'}">
                            ${isSpectator ? 'Spectator' : 'Player'}
                        </span>
                    </td>
                    <td data-label="Role">${roleHtml}</td>
                    <td data-label="Faction">${factionHtml}</td>
                    <td data-label="Confirmation">${confirmHtml}</td>
                    <td data-label="Action">
                        <div class="ww-row-actions">
                            ${toggleBtnHtml}
                            ${kickOrElimHtml}
                        </div>
                    </td>
                </tr>`;
            })
            .join('');
    }

    function renderSnapshot(snapshot) {
        if (!snapshot || !snapshot.room) {
            return;
        }
        latestSnapshot = snapshot;
        const room = snapshot.room;
        const participants = snapshot.participants || [];
        const notices = snapshot.notices || [];

        const capStatus = room.status.charAt(0).toUpperCase() + room.status.slice(1);
        statusBadge.textContent = `Status: ${capStatus}`;
        if (completedBar) {
            completedBar.hidden = room.status !== 'completed';
        }
        if (phaseBadge && room.current_phase) {
            const phaseLabel = room.current_phase.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
            phaseBadge.textContent = `Phase: ${phaseLabel}`;
        }
        capacityBadge.textContent = `Players: ${room.joined_players_count} / ${room.player_capacity}`;
        spectatorsBadge.textContent = `Spectators: ${room.spectators_count}`;
        availableSlotsEl.textContent = String(room.available_slots);
        rosterCountEl.textContent = `Players: ${room.joined_players_count} / ${room.player_capacity} • Spectators: ${room.spectators_count}`;

        const roleMonitoring = snapshot.role_monitoring || null;
        if (room.status === 'waiting') {
            if (startBox) startBox.hidden = false;
            if (monitoringBox) monitoringBox.hidden = true;
            if (modPanelTitle) modPanelTitle.textContent = 'Start Game';
            if (startBtn) startBtn.disabled = !room.can_start;
            if (startHint) {
                startHint.textContent = room.can_start
                    ? `All ${room.player_capacity} players have joined. Ready to shuffle and assign secret roles.`
                    : 'Waiting for all players to join before starting the game.';
            }
        } else {
            if (startBox) startBox.hidden = true;
            if (startError) {
                startError.hidden = true;
                startError.textContent = '';
            }
            if (monitoringBox) monitoringBox.hidden = false;
            if (modPanelTitle) modPanelTitle.textContent = 'Role Reveal Progress';
            if (roleMonitoring && confirmProgressEl && waitingListEl) {
                confirmProgressEl.textContent = `Role Confirmation: ${roleMonitoring.confirmed_count} / ${roleMonitoring.total_players}`;
                waitingListEl.textContent =
                    roleMonitoring.waiting_nicknames && roleMonitoring.waiting_nicknames.length > 0
                        ? `Waiting for: ${roleMonitoring.waiting_nicknames.join(', ')}`
                        : 'All eligible players have confirmed their roles.';
            }

            const mod = snapshot.moderator || null;
            if (mod) {
                if (modPhaseLabel) modPhaseLabel.textContent = mod.admin_label || mod.current_phase;
                if (modActiveRoles) {
                    const rolesText = mod.active_roles && mod.active_roles.length > 0
                        ? mod.active_roles.map((r) => r.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())).join(', ')
                        : 'General Narration (All Players)';
                    modActiveRoles.textContent = `Active Role: ${rolesText}`;
                }
                if (modCountdown) {
                    modCountdown.textContent = mod.is_paused
                        ? `PAUSED (${mod.remaining_seconds}s)`
                        : `${mod.remaining_seconds}s`;
                }
                if (modPlayerHealth) {
                    modPlayerHealth.textContent = `Living: ${mod.living_players_count} • Connected: ${mod.connected_count} • Disconnected: ${mod.disconnected_count}`;
                }
                if (modPublicTitle) modPublicTitle.textContent = mod.public_title || '';
                if (modPublicDesc) modPublicDesc.textContent = mod.public_description || '';
                if (mod.werewolf_ops && modPackSummary && modPackDetails) {
                    const ops = mod.werewolf_ops;
                    modPackSummary.textContent = `Pack (${(ops.pack_nicknames || []).join(', ')}) • Good: ${ops.current_good_count} / Evil: ${ops.current_evil_count}`;
                    const votesText = (ops.votes || []).map((v) => `${v.actor}→${v.target}`).join(', ');
                    modPackDetails.textContent = `Attempt #${ops.attempt} (${ops.status})${ops.selected_victim_nickname ? ` • Target: ${ops.selected_victim_nickname}` : ''}${ops.alpha_decision ? ` • Alpha: ${ops.alpha_decision}` : ''}${votesText ? ` • Votes: ${votesText}` : ''}`;
                }
                const isRoomCompleted = room.status === 'completed';
                if (modPauseBtn) {
                    modPauseBtn.hidden = Boolean(isRoomCompleted || mod.is_paused || mod.current_phase === 'role_reveal');
                    modPauseBtn.disabled = isRoomCompleted;
                }
                if (modResumeBtn) {
                    modResumeBtn.hidden = Boolean(isRoomCompleted || !mod.is_paused);
                    modResumeBtn.disabled = isRoomCompleted;
                }
                if (modSkipBtn) modSkipBtn.disabled = !mod.can_skip;
                if (modProceedBtn) modProceedBtn.hidden = !mod.can_proceed_to_voting;
                if (modTimeline && Array.isArray(mod.timeline)) {
                    modTimeline.innerHTML = mod.timeline
                        .map(
                            (ev) => `
                            <div class="ww-notice-item">
                                <span>${escapeHtml(ev.event_type.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()))} (${escapeHtml(ev.phase)})</span>
                                <small>${escapeHtml(ev.occurred_at || '')}</small>
                            </div>`
                        )
                        .join('');
                }
            }
        }

        if (notices.length === 0) {
            noticesEl.innerHTML = `<p class="ww-field-help" style="margin: 0;">Waiting for participants to join room ${escapeHtml(room.room_code)}...</p>`;
        } else {
            noticesEl.innerHTML = notices
                .map(
                    (n) => `
                <div class="ww-notice-item ww-notice-item--${escapeHtml(n.event_type)}">
                    <span>${escapeHtml(n.message)}</span>
                    <small>${escapeHtml(n.occurred_at || '')}</small>
                </div>`
                )
                .join('');
        }

        renderParticipantsRows(room, participants);
    }

    async function pollLobby() {
        if (document.hidden || inFlight) {
            return;
        }
        inFlight = true;
        try {
            const res = await fetch(statusUrl, {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) {
                const data = await res.json();
                if (data.success && data.snapshot) {
                    renderSnapshot(data.snapshot);
                }
            }
        } catch {
            // Silently retry on next interval
        } finally {
            inFlight = false;
        }
    }

    if (toggleAllRolesBtn) {
        toggleAllRolesBtn.addEventListener('click', async () => {
            if (!latestSnapshot || !latestSnapshot.room) {
                await pollLobby();
                if (!latestSnapshot || !latestSnapshot.room) {
                    return;
                }
            }
            const revealableIds = getRevealableIds(latestSnapshot.participants || []);
            const allRevealed = revealableIds.length > 0 && revealableIds.every((id) => revealedParticipantIds.has(id));
            if (allRevealed) {
                revealedParticipantIds.clear();
            } else {
                revealableIds.forEach((id) => revealedParticipantIds.add(id));
            }
            renderParticipantsRows(latestSnapshot.room, latestSnapshot.participants || []);
        });
    }

    tbody.addEventListener('click', async (e) => {
        const toggleBtn = e.target.closest('[data-toggle-player-secret]');
        if (toggleBtn) {
            const pid = String(toggleBtn.getAttribute('data-toggle-player-secret') || '');
            if (pid) {
                if (revealedParticipantIds.has(pid)) {
                    revealedParticipantIds.delete(pid);
                } else {
                    revealedParticipantIds.add(pid);
                }
                if (latestSnapshot && latestSnapshot.room) {
                    renderParticipantsRows(latestSnapshot.room, latestSnapshot.participants || []);
                } else {
                    await pollLobby();
                }
            }
            return;
        }

        const btn = e.target.closest('[data-kick-participant]');
        if (!btn) {
            return;
        }
        pendingKickId = btn.getAttribute('data-kick-participant');
        const nickname = btn.getAttribute('data-kick-nickname') || 'this participant';
        modalBody.textContent = `Are you sure you want to kick "${nickname}" from room ${root.dataset.roomCode || ''}?`;
        modal.hidden = false;
    });

    if (cancelBtn) {
        cancelBtn.addEventListener('click', () => {
            pendingKickId = null;
            modal.hidden = true;
        });
    }

    if (confirmBtn) {
        confirmBtn.addEventListener('click', async () => {
            if (!pendingKickId) {
                return;
            }
            const url = kickTemplate.replace('__PID__', encodeURIComponent(pendingKickId));
            confirmBtn.disabled = true;

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data.success && data.snapshot) {
                    renderSnapshot(data.snapshot);
                }
            } finally {
                confirmBtn.disabled = false;
                pendingKickId = null;
                modal.hidden = true;
            }
        });
    }

    if (startForm && startBtn) {
        startForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (startBtn.disabled) {
                return;
            }
            startBtn.disabled = true;
            const prevLabel = startBtn.textContent;
            startBtn.textContent = 'Starting...';
            if (startError) {
                startError.hidden = true;
                startError.textContent = '';
            }
            try {
                const res = await fetch(startForm.action, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data.success && data.snapshot) {
                    renderSnapshot(data.snapshot);
                    return;
                }
                const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                const msg = firstErr || data.message || 'Unable to start game. Please check room capacity and roles.';
                if (startError) {
                    startError.hidden = false;
                    startError.textContent = msg;
                } else if (startHint) {
                    startHint.textContent = msg;
                }
                startBtn.disabled = false;
                startBtn.textContent = prevLabel;
            } catch {
                const msg = 'Network error while starting game. Please retry.';
                if (startError) {
                    startError.hidden = false;
                    startError.textContent = msg;
                } else if (startHint) {
                    startHint.textContent = msg;
                }
                startBtn.disabled = false;
                startBtn.textContent = prevLabel;
            }
        });
    }

    async function sendModeratorAction(url, button) {
        if (!url) return;
        if (button) button.disabled = true;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success && data.snapshot) {
                renderSnapshot(data.snapshot);
            }
        } finally {
            if (button) button.disabled = false;
        }
    }

    const addBotsBtn = document.getElementById('btn-ww-add-bots');
    const addBotCountInput = document.getElementById('ww-add-bot-count');
    const addBotFeedback = document.getElementById('ww-add-bot-feedback');
    if (addBotsBtn && addBotsUrl) {
        addBotsBtn.addEventListener('click', async () => {
            const botCount = Math.max(1, Math.min(15, Number.parseInt(addBotCountInput?.value || '1', 10) || 1));
            addBotsBtn.disabled = true;
            const prevLabel = addBotsBtn.textContent;
            addBotsBtn.textContent = 'Adding...';
            try {
                const res = await fetch(addBotsUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({ bot_count: botCount }),
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data.success && data.snapshot) {
                    renderSnapshot(data.snapshot);
                    if (addBotFeedback) {
                        addBotFeedback.textContent = data.message || `Added ${botCount} bot(s).`;
                    }
                } else if (addBotFeedback) {
                    const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                    addBotFeedback.textContent = firstErr || data.message || 'Unable to add bots.';
                }
            } catch {
                if (addBotFeedback) {
                    addBotFeedback.textContent = 'Network error while adding bots.';
                }
            } finally {
                addBotsBtn.disabled = false;
                addBotsBtn.textContent = prevLabel;
            }
        });
    }

    if (modPauseBtn) {
        modPauseBtn.addEventListener('click', () => sendModeratorAction(root.dataset.pauseUrl, modPauseBtn));
    }
    if (modResumeBtn) {
        modResumeBtn.addEventListener('click', () => sendModeratorAction(root.dataset.resumeUrl, modResumeBtn));
    }
    if (modProceedBtn) {
        modProceedBtn.addEventListener('click', () => sendModeratorAction(root.dataset.proceedVotingUrl, modProceedBtn));
    }
    if (modSkipBtn && skipModal) {
        modSkipBtn.addEventListener('click', () => {
            skipModal.hidden = false;
        });
    }
    if (skipCancelBtn && skipModal) {
        skipCancelBtn.addEventListener('click', () => {
            skipModal.hidden = true;
        });
    }
    if (skipConfirmBtn && skipModal) {
        skipConfirmBtn.addEventListener('click', async () => {
            await sendModeratorAction(root.dataset.skipUrl, skipConfirmBtn);
            skipModal.hidden = true;
        });
    }

    function startPolling() {
        if (pollTimer !== null) {
            window.clearInterval(pollTimer);
        }
        pollTimer = window.setInterval(pollLobby, pollMs);
    }

    function stopPolling() {
        if (pollTimer !== null) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopPolling();
        } else {
            pollLobby();
            startPolling();
        }
    });

    window.addEventListener('pagehide', stopPolling);
    startPolling();
}

export function initWerewolfGuestLobby() {
    initJoinRoomForm();
    initWaitingRoom();
    initAdminLobby();
}
