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

function formatClock(totalSeconds) {
    const clamped = Math.max(0, Math.floor(totalSeconds));
    const mins = Math.floor(clamped / 60);
    const secs = clamped % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

export function initWerewolfPlayStage() {
    const shell = document.getElementById('ww-play-stage-shell');
    if (!shell) {
        return;
    }

    const stateUrl = shell.dataset.playStateUrl;
    const heartbeatUrl = shell.dataset.heartbeatUrl;
    const werewolfActionUrl = shell.dataset.werewolfActionUrl;
    const alphaActionUrl = shell.dataset.alphaActionUrl;
    const heartbeatMs = Math.max(3, Number.parseInt(shell.dataset.heartbeatSeconds || '10', 10)) * 1000;

    const roundBadge = document.getElementById('ww-play-round-badge');
    const connBadge = document.getElementById('ww-play-conn-badge');
    const timerLabel = document.getElementById('ww-play-timer-label');
    const countdownEl = document.getElementById('ww-play-countdown');
    const pausedBanner = document.getElementById('ww-play-paused-banner');
    const publicTitle = document.getElementById('ww-play-public-title');
    const publicDesc = document.getElementById('ww-play-public-desc');
    const conversionBox = document.getElementById('ww-play-conversion-notice');
    const conversionTitle = document.getElementById('ww-play-conversion-title');
    const conversionMsg = document.getElementById('ww-play-conversion-msg');
    const privateBox = document.getElementById('ww-play-private-box');
    const privatePrompt = document.getElementById('ww-play-private-prompt');
    const actionControls = document.getElementById('ww-play-action-controls');
    const errorBox = document.getElementById('ww-play-error');

    const deviceToken = getDeviceToken();
    if (!deviceToken) {
        connBadge.className = 'ww-conn-pill is-disconnected';
        connBadge.textContent = 'No Session';
        errorBox.hidden = false;
        errorBox.textContent = 'Device session not found. Please return to the Werewolf page and join with your room code.';
        return;
    }

    let currentPollMs = 4000;
    let pollTimer = null;
    let heartbeatTimer = null;
    let clockTimer = null;
    let inFlightState = false;
    let inFlightHeartbeat = false;

    let serverDeadlineMs = null;
    let isPaused = false;
    let pausedRemainingSeconds = 0;

    function updateCountdownDisplay() {
        if (isPaused) {
            timerLabel.textContent = 'Paused';
            countdownEl.textContent = formatClock(pausedRemainingSeconds);
            return;
        }
        timerLabel.textContent = 'Time Remaining';
        if (serverDeadlineMs === null) {
            countdownEl.textContent = '--:--';
            return;
        }
        const diffSecs = Math.max(0, Math.ceil((serverDeadlineMs - Date.now()) / 1000));
        countdownEl.textContent = formatClock(diffSecs);

        // When client reaches 0s, trigger an immediate sync so the server advances & returns the next phase
        if (diffSecs === 0 && !inFlightState && !document.hidden) {
            fetchState();
        }
    }

    function renderActionControls(privateTurn) {
        if (!actionControls) return;
        const mode = privateTurn.action_mode;
        const payload = privateTurn.action_payload || {};

        if (!mode) {
            actionControls.hidden = true;
            actionControls.innerHTML = '';
            return;
        }

        actionControls.hidden = false;

        if (mode === 'werewolf_vote') {
            if (payload.has_voted) {
                actionControls.innerHTML = `<div class="ww-action-submitted">Your vote for Attempt #${payload.attempt || 1} has been submitted. Waiting for the rest of the pack...</div>`;
                return;
            }

            const targets = Array.isArray(payload.eligible_targets) ? payload.eligible_targets : [];
            if (targets.length === 0) {
                actionControls.innerHTML = `<div class="ww-action-submitted">No eligible targets remain.</div>`;
                return;
            }

            const optionsHtml = targets
                .map(
                    (t) => `
                    <label class="ww-target-option">
                        <input type="radio" name="ww_werewolf_target" value="${t.id}">
                        <span>${t.nickname.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</span>
                    </label>`
                )
                .join('');

            actionControls.innerHTML = `
                <div class="ww-target-grid">${optionsHtml}</div>
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-submit-wolf-vote" style="margin-top: 12px;">
                    Submit Target Vote (Attempt #${payload.attempt || 1})
                </button>
            `;

            const submitBtn = document.getElementById('btn-ww-submit-wolf-vote');
            submitBtn.addEventListener('click', async () => {
                const selected = actionControls.querySelector('input[name="ww_werewolf_target"]:checked');
                if (!selected) {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Please select a target first.';
                    return;
                }
                submitBtn.disabled = true;
                errorBox.hidden = true;
                try {
                    const res = await fetch(werewolfActionUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'X-Werewolf-Device-Token': deviceToken,
                        },
                        body: JSON.stringify({ target_participant_id: Number.parseInt(selected.value, 10) }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        errorBox.hidden = false;
                        errorBox.textContent = data.message || 'Unable to submit target.';
                        submitBtn.disabled = false;
                        return;
                    }
                    applyState(data);
                } catch {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Network error while submitting vote.';
                    submitBtn.disabled = false;
                }
            });
            return;
        }

        if (mode === 'alpha_decision') {
            const victim = payload.pending_victim;
            const victimName = victim ? victim.nickname.replace(/</g, '&lt;').replace(/>/g, '&gt;') : 'Unknown';
            actionControls.innerHTML = `
                <div class="ww-alpha-victim-banner">Selected Victim: <strong>${victimName}</strong></div>
                <div class="ww-alpha-btn-row">
                    <button type="button" class="button button-primary ww-action-btn" id="btn-ww-alpha-convert">Use Conversion</button>
                    <button type="button" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-alpha-skip">Do Not Use</button>
                </div>
            `;

            const sendAlpha = async (useConversion) => {
                const cBtn = document.getElementById('btn-ww-alpha-convert');
                const sBtn = document.getElementById('btn-ww-alpha-skip');
                if (cBtn) cBtn.disabled = true;
                if (sBtn) sBtn.disabled = true;
                errorBox.hidden = true;
                try {
                    const res = await fetch(alphaActionUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'X-Werewolf-Device-Token': deviceToken,
                        },
                        body: JSON.stringify({ use_conversion: useConversion }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        errorBox.hidden = false;
                        errorBox.textContent = data.message || 'Unable to submit Alpha decision.';
                        if (cBtn) cBtn.disabled = false;
                        if (sBtn) sBtn.disabled = false;
                        return;
                    }
                    applyState(data);
                } catch {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Network error while submitting decision.';
                    if (cBtn) cBtn.disabled = false;
                    if (sBtn) sBtn.disabled = false;
                }
            };

            document.getElementById('btn-ww-alpha-convert').addEventListener('click', () => sendAlpha(true));
            document.getElementById('btn-ww-alpha-skip').addEventListener('click', () => sendAlpha(false));
        }
    }

    function applyState(data) {
        const room = data.room || {};
        const narration = data.narration || {};
        const privateTurn = data.private_turn || {};
        const convNotice = data.conversion_notice || null;

        connBadge.className = 'ww-conn-pill is-connected';
        connBadge.textContent = 'Connected';
        errorBox.hidden = true;

        if (convNotice && conversionBox) {
            conversionBox.hidden = false;
            conversionTitle.textContent = convNotice.title || '';
            conversionMsg.textContent = convNotice.message || '';
        } else if (conversionBox) {
            conversionBox.hidden = true;
        }

        const roundNum = Number.parseInt(room.current_round || '0', 10);
        roundBadge.textContent = roundNum > 0 ? `Round ${roundNum}` : 'Pre-Night 1';

        isPaused = Boolean(room.is_paused);
        pausedBanner.hidden = !isPaused;
        pausedRemainingSeconds = Number.parseInt(room.remaining_seconds || '0', 10);

        if (room.phase_deadline_at && !isPaused) {
            serverDeadlineMs = Date.parse(room.phase_deadline_at);
        } else if (isPaused) {
            serverDeadlineMs = null;
        }

        publicTitle.textContent = narration.title || 'Werewolf Match';
        publicDesc.textContent = narration.description || '';

        if (privateTurn.is_active_for_me && privateTurn.prompt) {
            privateBox.hidden = false;
            privatePrompt.textContent = privateTurn.prompt;
            renderActionControls(privateTurn);
        } else {
            privateBox.hidden = true;
            privatePrompt.textContent = '';
            if (actionControls) {
                actionControls.hidden = true;
                actionControls.innerHTML = '';
            }
        }

        const nextPollMs = Math.max(2, Number.parseInt(room.poll_seconds || '4', 10)) * 1000;
        if (nextPollMs !== currentPollMs) {
            currentPollMs = nextPollMs;
            restartPollTimer();
        }

        updateCountdownDisplay();
    }

    async function fetchState() {
        if (document.hidden || inFlightState) {
            return;
        }
        inFlightState = true;
        try {
            const res = await fetch(stateUrl, {
                headers: {
                    'Accept': 'application/json',
                    'X-Werewolf-Device-Token': deviceToken,
                },
            });
            if (!res.ok) {
                throw new Error('State fetch failed');
            }
            const data = await res.json();
            if (data.success) {
                applyState(data);
            }
        } catch {
            connBadge.className = 'ww-conn-pill is-connecting';
            connBadge.textContent = 'Reconnecting...';
        } finally {
            inFlightState = false;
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
            // Retry next cycle
        } finally {
            inFlightHeartbeat = false;
        }
    }

    function restartPollTimer() {
        if (pollTimer !== null) {
            window.clearInterval(pollTimer);
        }
        pollTimer = window.setInterval(fetchState, currentPollMs);
    }

    function startTimers() {
        stopTimers();
        restartPollTimer();
        heartbeatTimer = window.setInterval(sendHeartbeat, heartbeatMs);
        clockTimer = window.setInterval(updateCountdownDisplay, 500);
    }

    function stopTimers() {
        if (pollTimer !== null) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
        if (heartbeatTimer !== null) {
            window.clearInterval(heartbeatTimer);
            heartbeatTimer = null;
        }
        if (clockTimer !== null) {
            window.clearInterval(clockTimer);
            clockTimer = null;
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopTimers();
        } else {
            sendHeartbeat();
            fetchState();
            startTimers();
        }
    });

    window.addEventListener('pagehide', stopTimers);

    fetchState();
    sendHeartbeat();
    startTimers();
}
