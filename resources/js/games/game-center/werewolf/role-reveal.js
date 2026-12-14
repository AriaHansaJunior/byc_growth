const GUEST_STORAGE_KEY = 'byc_werewolf_guest';

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

function getDeviceToken() {
    try {
        const raw = window.localStorage.getItem(GUEST_STORAGE_KEY);
        if (!raw) {
            return '';
        }
        const parsed = JSON.parse(raw);
        return typeof parsed.device_token === 'string' ? parsed.device_token : '';
    } catch {
        return '';
    }
}

export function initWerewolfRoleReveal() {
    const shell = document.getElementById('ww-role-reveal-shell');
    if (!shell) {
        return;
    }

    const myRoleUrl = shell.dataset.myRoleUrl;
    const confirmUrl = shell.dataset.confirmUrl;
    const statusUrl = shell.dataset.statusUrl;
    const heartbeatUrl = shell.dataset.heartbeatUrl;
    const heartbeatMs = Math.max(3, Number.parseInt(shell.dataset.heartbeatSeconds || '10', 10)) * 1000;
    const pollMs = Math.max(2, Number.parseInt(shell.dataset.pollSeconds || '5', 10)) * 1000;

    const connBadge = document.getElementById('ww-reveal-conn-badge');
    const phaseBadge = document.getElementById('ww-reveal-phase-badge');
    const closedCard = document.getElementById('ww-role-closed-card');
    const openCard = document.getElementById('ww-role-open-card');
    const revealBtn = document.getElementById('btn-ww-reveal-role');
    const hideBtn = document.getElementById('btn-ww-hide-role');
    const confirmBtn = document.getElementById('btn-ww-confirm-role');
    const confirmedBadge = document.getElementById('ww-confirmed-badge');
    const phaseNotice = document.getElementById('ww-reveal-phase-notice');
    const errorBox = document.getElementById('ww-reveal-error');
    const peekBackBar = document.getElementById('ww-peek-back-bar');
    const isPeekMode = new URLSearchParams(window.location.search).get('peek') === '1';

    if (isPeekMode && peekBackBar) {
        peekBackBar.hidden = false;
    }

    const factionPill = document.getElementById('ww-open-role-faction');
    const artEl = document.getElementById('ww-open-role-art');
    const nameEl = document.getElementById('ww-open-role-name');
    const descEl = document.getElementById('ww-open-role-desc');
    const abilitiesEl = document.getElementById('ww-open-role-abilities');
    const limitationsEl = document.getElementById('ww-open-role-limitations');
    const minionBox = document.getElementById('ww-minion-wolves-box');
    const minionHeading = document.getElementById('ww-minion-wolves-heading');
    const minionList = document.getElementById('ww-minion-wolves-list');

    const deviceToken = getDeviceToken();
    if (!deviceToken) {
        connBadge.className = 'ww-conn-pill is-disconnected';
        connBadge.textContent = 'No Session';
        errorBox.hidden = false;
        errorBox.textContent = 'Device session not found. Please return to the Werewolf page and join with your room code.';
        revealBtn.disabled = true;
        return;
    }

    let cachedRolePayload = null;
    let inFlightRole = false;
    let inFlightConfirm = false;
    let inFlightStatus = false;
    let inFlightHeartbeat = false;
    let statusTimer = null;
    let heartbeatTimer = null;

    function updatePhaseDisplay(currentPhase) {
        if (!currentPhase) {
            return;
        }
        const label = currentPhase.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
        phaseBadge.textContent = `Phase: ${label}`;

        // When player opened Role Card mid-game (?peek=1) to review abilities, never force-redirect them back!
        if (isPeekMode) {
            if (peekBackBar) {
                peekBackBar.hidden = false;
            }
            return;
        }

        if (currentPhase === 'cupid') {
            phaseNotice.hidden = false;
            phaseNotice.textContent = 'All players confirmed! Entering Cupid Phase...';
            if (shell.dataset.playUrl) {
                window.location.assign(shell.dataset.playUrl);
            }
        } else if (currentPhase === 'night_1' || currentPhase.startsWith('night_') || currentPhase.startsWith('day')) {
            phaseNotice.hidden = false;
            phaseNotice.textContent = 'All players confirmed! Entering Game Stage...';
            if (shell.dataset.playUrl) {
                window.location.assign(shell.dataset.playUrl);
            }
        }
    }

    function renderRoleCard(data) {
        cachedRolePayload = data;
        const role = data.role || {};
        const isEvil = role.original_faction === 'evil';

        factionPill.textContent = role.faction_label || 'Faction';
        factionPill.className = `ww-faction-pill ${isEvil ? 'is-evil' : 'is-good'}`;
        artEl.innerHTML = role.artwork_svg || '';
        nameEl.textContent = role.role_name || 'Unknown Role';
        descEl.textContent = role.description || '';

        abilitiesEl.innerHTML = '';
        (role.abilities || []).forEach((item) => {
            const li = document.createElement('li');
            li.textContent = item;
            abilitiesEl.appendChild(li);
        });

        limitationsEl.innerHTML = '';
        (role.limitations || []).forEach((item) => {
            const li = document.createElement('li');
            li.textContent = item;
            limitationsEl.appendChild(li);
        });

        if (Array.isArray(role.minion_wolves)) {
            minionBox.hidden = false;
            if (minionHeading) {
                minionHeading.textContent = 'You recognize the following members of the Werewolf faction:';
            }
            minionList.innerHTML = '';
            if (role.minion_wolves.length === 0) {
                const li = document.createElement('li');
                li.textContent = 'No Werewolves found.';
                minionList.appendChild(li);
            } else {
                role.minion_wolves.forEach((nick) => {
                    const li = document.createElement('li');
                    li.textContent = nick;
                    minionList.appendChild(li);
                });
            }
        } else {
            minionBox.hidden = true;
            minionList.innerHTML = '';
        }

        if (role.confirmed) {
            confirmBtn.hidden = true;
            confirmedBadge.hidden = false;
        } else {
            confirmBtn.hidden = false;
            confirmBtn.disabled = false;
            confirmedBadge.hidden = true;
        }

        if (data.room && data.room.current_phase) {
            updatePhaseDisplay(data.room.current_phase);
        }

        closedCard.hidden = true;
        openCard.hidden = false;
        openCard.classList.add('is-revealed');
    }

    revealBtn.addEventListener('click', async () => {
        if (cachedRolePayload) {
            renderRoleCard(cachedRolePayload);
            return;
        }
        if (inFlightRole) {
            return;
        }
        inFlightRole = true;
        revealBtn.disabled = true;
        errorBox.hidden = true;

        try {
            const res = await fetch(myRoleUrl, {
                headers: {
                    'Accept': 'application/json',
                    'X-Werewolf-Device-Token': deviceToken,
                },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                errorBox.hidden = false;
                errorBox.textContent = data.error || 'Unable to retrieve your private role.';
                return;
            }
            renderRoleCard(data);
        } catch {
            errorBox.hidden = false;
            errorBox.textContent = 'Network error while retrieving your role. Please try again.';
        } finally {
            inFlightRole = false;
            revealBtn.disabled = false;
        }
    });

    hideBtn.addEventListener('click', () => {
        openCard.hidden = true;
        openCard.classList.remove('is-revealed');
        closedCard.hidden = false;
    });

    confirmBtn.addEventListener('click', async () => {
        if (inFlightConfirm) {
            return;
        }
        inFlightConfirm = true;
        confirmBtn.disabled = true;
        errorBox.hidden = true;

        try {
            const res = await fetch(confirmUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Werewolf-Device-Token': deviceToken,
                },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                errorBox.hidden = false;
                errorBox.textContent = data.error || 'Unable to confirm role.';
                confirmBtn.disabled = false;
                return;
            }
            renderRoleCard(data);
        } catch {
            errorBox.hidden = false;
            errorBox.textContent = 'Network error while confirming. Please try again.';
            confirmBtn.disabled = false;
        } finally {
            inFlightConfirm = false;
        }
    });

    async function fetchStatus() {
        if (document.hidden || inFlightStatus) {
            return;
        }
        inFlightStatus = true;
        try {
            const res = await fetch(statusUrl, {
                headers: {
                    'Accept': 'application/json',
                    'X-Werewolf-Device-Token': deviceToken,
                },
            });
            if (res.ok) {
                const data = await res.json();
                if (data.success && data.room) {
                    connBadge.className = 'ww-conn-pill is-connected';
                    connBadge.textContent = 'Connected';
                    updatePhaseDisplay(data.room.current_phase);
                }
            }
        } catch {
            connBadge.className = 'ww-conn-pill is-connecting';
            connBadge.textContent = 'Reconnecting...';
        } finally {
            inFlightStatus = false;
        }
    }

    async function sendHeartbeat() {
        if (document.hidden || inFlightHeartbeat) {
            return;
        }
        inFlightHeartbeat = true;
        try {
            await fetch(heartbeatUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Werewolf-Device-Token': deviceToken,
                },
            });
        } catch {
            // Retry on next heartbeat
        } finally {
            inFlightHeartbeat = false;
        }
    }

    function startTimers() {
        stopTimers();
        statusTimer = window.setInterval(fetchStatus, pollMs);
        heartbeatTimer = window.setInterval(sendHeartbeat, heartbeatMs);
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
        } else {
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
