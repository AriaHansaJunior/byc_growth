import { launchConfetti, showScreenCrack, showEliminationBanner, showFullScreenRoleEffect } from '../../game-effects';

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

function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formatClock(totalSeconds) {
    const clamped = Math.max(0, Math.floor(totalSeconds));
    const mins = Math.floor(clamped / 60);
    const secs = clamped % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

const ACTION_THEME_CONFIG = {
    werewolf_vote: {
        theme: 'werewolf',
        kicker: 'WEREWOLF HUNT • YOUR TURN',
        headline: 'Choose a Victim to Devour',
        submitLabel: (attempt) => `Confirm Hunt Target (Attempt #${attempt})`,
    },
    alpha_decision: {
        theme: 'alpha',
        kicker: 'ALPHA WOLF • SPECIAL POWER',
        headline: 'Convert the Victim into a Werewolf?',
    },
    cupid_pair: {
        theme: 'cupid',
        kicker: 'CUPID • YOUR TURN',
        headline: 'Bind Two Lovers Together',
    },
    doctor_protect: {
        theme: 'doctor',
        kicker: 'DOCTOR DUTY • YOUR TURN',
        headline: 'Choose a Player to Protect',
        submitLabel: (attempt) => `Confirm Protection (Attempt #${attempt})`,
    },
    seer_inspect: {
        theme: 'seer',
        kicker: 'SEER VISION • YOUR TURN',
        headline: 'Inspect a Player’s True Nature',
        submitLabel: (attempt) => `Reveal Identity (Attempt #${attempt})`,
    },
    sorcerer_inspect: {
        theme: 'sorcerer',
        kicker: 'SORCERER • YOUR TURN',
        headline: 'Search for the Seer',
        submitLabel: (attempt) => `Cast Divination (Attempt #${attempt})`,
    },
    witch_potions: {
        theme: 'witch',
        kicker: 'WITCH BREW • YOUR TURN',
        headline: 'Use a Potion or Skip Tonight',
    },
    witch_day_poison: {
        theme: 'witch',
        kicker: 'WITCH LAST BREW • URGENT',
        headline: 'Use Your Remaining Death Potion?',
    },
    hunter_retaliation: {
        theme: 'hunter',
        kicker: 'HUNTER LAST SHOT • URGENT',
        headline: 'Take One Player Down With You',
        submitLabel: () => 'Fire Final Shot',
    },
    day_vote: {
        theme: 'day_vote',
        kicker: 'DAY VOTING • YOUR TURN',
        headline: 'Cast Your Elimination Vote',
        submitLabel: (attempt) => `Submit Vote (Attempt #${attempt})`,
    },
};

function getPhaseMood(phase) {
    if (!phase) return 'neutral';
    if (phase.startsWith('night') || phase === 'cupid') return 'night';
    if (phase.startsWith('day')) return 'day';
    return 'neutral';
}

function getPhaseEyebrow(phase, status) {
    if (status === 'completed') return 'MATCH COMPLETED';
    const map = {
        role_reveal: 'ROLE REVEAL',
        cupid: 'NIGHT • CUPID PHASE',
        night_intro: 'NIGHT PHASE • CLOSE YOUR EYES',
        night_werewolf: 'NIGHT PHASE • WEREWOLF TURN',
        night_alpha_wolf: 'NIGHT PHASE • ALPHA WOLF',
        night_witch: 'NIGHT PHASE • WITCH TURN',
        night_doctor: 'NIGHT PHASE • DOCTOR TURN',
        night_seer: 'NIGHT PHASE • SEER TURN',
        night_sorcerer: 'NIGHT PHASE • SORCERER TURN',
        night_resolution: 'NIGHT RESOLUTION',
        daybreak: 'DAYBREAK • MORNING NEWS',
        day_discussion: 'DAY PHASE • OPEN DISCUSSION',
        day_voting: 'DAY PHASE • VOTING TIME',
        day_resolution: 'DAY VOTING RESULT',
    };
    return map[phase] || 'LIVE MATCH';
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
    const cupidActionUrl = shell.dataset.cupidActionUrl;
    const doctorActionUrl = shell.dataset.doctorActionUrl;
    const seerActionUrl = shell.dataset.seerActionUrl;
    const witchActionUrl = shell.dataset.witchActionUrl;
    const sorcererActionUrl = shell.dataset.sorcererActionUrl;
    const dayVoteUrl = shell.dataset.dayVoteUrl;
    const mayorClaimUrl = shell.dataset.mayorClaimUrl;
    const hunterActionUrl = shell.dataset.hunterActionUrl;
    const witchDayPoisonUrl = shell.dataset.witchDayPoisonUrl;
    const heartbeatMs = Math.max(5, Number.parseInt(shell.dataset.heartbeatSeconds || '12', 10)) * 1000;

    const roundBadge = document.getElementById('ww-play-round-badge');
    const connBadge = document.getElementById('ww-play-conn-badge');
    const rolePeekBtn = document.getElementById('btn-ww-role-peek');
    const rolePeekLabel = document.getElementById('ww-role-peek-label');
    const phaseEyebrow = document.getElementById('ww-play-phase-eyebrow');
    const countdownPill = document.getElementById('ww-play-countdown-pill');
    const timerLabel = document.getElementById('ww-play-timer-label');
    const countdownEl = document.getElementById('ww-play-countdown');
    const pausedBanner = document.getElementById('ww-play-paused-banner');
    const deadBanner = document.getElementById('ww-play-dead-banner');
    const deadScreenFrame = document.getElementById('ww-dead-screen-frame');
    const publicTitle = document.getElementById('ww-play-public-title');
    const publicDesc = document.getElementById('ww-play-public-desc');
    const conversionBox = document.getElementById('ww-play-conversion-notice');
    const conversionTitle = document.getElementById('ww-play-conversion-title');
    const conversionMsg = document.getElementById('ww-play-conversion-msg');
    const loverBox = document.getElementById('ww-play-lover-notice');
    const loverMsg = document.getElementById('ww-play-lover-msg');
    const inspectionBox = document.getElementById('ww-play-inspection-notice');
    const inspectionTitle = document.getElementById('ww-play-inspection-title');
    const inspectionMsg = document.getElementById('ww-play-inspection-msg');
    const announcementsBox = document.getElementById('ww-play-announcements');
    const mayorBox = document.getElementById('ww-play-mayor-box');
    const mayorClaimBtn = document.getElementById('btn-ww-mayor-claim');
    const dayResultsBox = document.getElementById('ww-play-day-results');
    const dayResultsSummary = document.getElementById('ww-play-day-results-summary');
    const dayResultsList = document.getElementById('ww-play-day-results-list');
    const victoryBox = document.getElementById('ww-play-victory-box');
    const victoryBadge = document.getElementById('ww-play-victory-badge');
    const victoryTitle = document.getElementById('ww-play-victory-title');
    const victoryDesc = document.getElementById('ww-play-victory-desc');
    const victoryMeta = document.getElementById('ww-play-victory-meta');
    const victoryParticipants = document.getElementById('ww-play-victory-participants');
    const rejoinRematchBtn = document.getElementById('btn-ww-rejoin-rematch');
    const leaveMatchBtn = document.getElementById('btn-ww-leave-match');
    const waitingUrl = shell.dataset.waitingUrl || '';
    const joinUrl = shell.dataset.joinUrl || '/games/werewolf';
    const privateBox = document.getElementById('ww-play-private-box');
    const turnKicker = document.getElementById('ww-play-turn-kicker');
    const turnHeadline = document.getElementById('ww-play-turn-headline');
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

    let currentPollMs = 5000;
    let pollTimer = null;
    let heartbeatTimer = null;
    let clockTimer = null;
    let zeroSyncTimer = null;
    let inFlightState = false;
    let inFlightHeartbeat = false;
    let consecutivePollErrors = 0;
    let lastSuccessfulStateAt = 0;
    const clientJitterMs = Math.floor(Math.random() * 1800) + 250;

    let serverDeadlineMs = null;
    let isPaused = false;
    let pausedRemainingSeconds = 0;
    let lastZeroSyncAt = 0;
    let lastActionRenderKey = null;
    let isRolePeeked = false;
    let cachedSelfRole = null;
    let isAwaitingEliminationBeforeOutcome = false;
    let latestHasGameResult = false;
    let queuedOutcomeFx = null;
    const fxQueue = [];
    let fxQueueRunning = false;

    function runNextFx() {
        if (fxQueue.length === 0) {
            fxQueueRunning = false;
            if (isAwaitingEliminationBeforeOutcome) {
                isAwaitingEliminationBeforeOutcome = false;
                if (victoryBox && latestHasGameResult) {
                    victoryBox.hidden = false;
                }
                if (queuedOutcomeFx) {
                    const fn = queuedOutcomeFx;
                    queuedOutcomeFx = null;
                    fn();
                }
            }
            return;
        }
        fxQueueRunning = true;
        const step = fxQueue.shift();
        step(() => {
            runNextFx();
        });
    }

    function enqueueFx(stepFn) {
        fxQueue.push(stepFn);
        if (!fxQueueRunning) {
            runNextFx();
        }
    }

    if (rolePeekBtn) {
        rolePeekBtn.addEventListener('click', () => {
            isRolePeeked = !isRolePeeked;
            updateRolePeekDisplay();
        });
    }

    function updateRolePeekDisplay() {
        if (!rolePeekBtn || !rolePeekLabel || !cachedSelfRole || !cachedSelfRole.role_name) {
            return;
        }
        rolePeekBtn.hidden = false;
        rolePeekBtn.setAttribute('aria-pressed', isRolePeeked ? 'true' : 'false');
        const isEvil = cachedSelfRole.faction === 'Evil' || cachedSelfRole.is_alpha_converted;
        rolePeekBtn.classList.toggle('is-revealed', isRolePeeked);
        rolePeekBtn.classList.toggle('is-evil', isEvil);
        if (isRolePeeked) {
            const statusSuffix = cachedSelfRole.participation_status === 'eliminated' ? ' • Eliminated' : '';
            rolePeekLabel.textContent = `${cachedSelfRole.role_name} (${isEvil ? 'Evil' : cachedSelfRole.faction || 'Good'})${statusSuffix}`;
        } else {
            rolePeekLabel.textContent = 'Tap to Peek Role';
        }
    }

    if (rejoinRematchBtn && waitingUrl) {
        rejoinRematchBtn.addEventListener('click', () => {
            window.location.assign(waitingUrl);
        });
    }

    if (leaveMatchBtn) {
        leaveMatchBtn.addEventListener('click', () => {
            try {
                const raw = window.localStorage.getItem(GUEST_STORAGE_KEY);
                const parsed = raw ? JSON.parse(raw) : {};
                window.localStorage.setItem(GUEST_STORAGE_KEY, JSON.stringify({
                    device_token: '',
                    nickname: parsed.nickname || '',
                }));
            } catch {
                // ignore storage errors
            }
            window.location.assign(joinUrl);
        });
    }

    if (mayorClaimBtn) {
        mayorClaimBtn.addEventListener('click', async () => {
            mayorClaimBtn.disabled = true;
            errorBox.hidden = true;
            try {
                const res = await fetch(mayorClaimUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'X-Werewolf-Device-Token': deviceToken,
                    },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) {
                    errorBox.hidden = false;
                    errorBox.textContent = data.message || 'Unable to claim Mayor identity.';
                    mayorClaimBtn.disabled = false;
                    return;
                }
                applyState(data);
            } catch {
                errorBox.hidden = false;
                errorBox.textContent = 'Network error while claiming Mayor identity.';
                mayorClaimBtn.disabled = false;
            }
        });
    }

    function updateCountdownDisplay() {
        if (isPaused) {
            timerLabel.textContent = 'Paused';
            countdownEl.textContent = formatClock(pausedRemainingSeconds);
            if (countdownPill) countdownPill.classList.remove('is-urgent');
            return;
        }
        timerLabel.textContent = 'Time';
        if (serverDeadlineMs === null) {
            countdownEl.textContent = '--:--';
            if (countdownPill) countdownPill.classList.remove('is-urgent');
            return;
        }
        const diffSecs = Math.max(0, Math.ceil((serverDeadlineMs - Date.now()) / 1000));
        countdownEl.textContent = formatClock(diffSecs);
        if (countdownPill) {
            countdownPill.classList.toggle('is-urgent', diffSecs > 0 && diffSecs <= 10);
        }

        // Trigger staggered sync at 0s with per-client jitter so 20+ players don't slam the server simultaneously
        const nowMs = Date.now();
        if (diffSecs === 0 && !inFlightState && !document.hidden && zeroSyncTimer === null && nowMs - lastZeroSyncAt >= 4500) {
            lastZeroSyncAt = nowMs;
            const staggerDelay = 450 + Math.floor(Math.random() * 2200);
            zeroSyncTimer = window.setTimeout(() => {
                zeroSyncTimer = null;
                fetchState();
            }, staggerDelay);
        }
    }

    function syncSelectedOptionClasses() {
        if (!actionControls) return;
        actionControls.querySelectorAll('.ww-target-option').forEach((label) => {
            const input = label.querySelector('input');
            label.classList.toggle('is-selected', Boolean(input && input.checked));
        });
    }

    function buildActionRenderKey(room, privateTurn) {
        const mode = privateTurn.action_mode || '';
        const payload = privateTurn.action_payload || {};
        const targets = Array.isArray(payload.eligible_targets)
            ? payload.eligible_targets.map((t) => `${t.id}:${t.nickname}`).join(',')
            : '';
        const poisonTargets = Array.isArray(payload.poison_targets)
            ? payload.poison_targets.map((t) => `${t.id}:${t.nickname}`).join(',')
            : '';
        const victimId = payload.pending_victim ? payload.pending_victim.id : '';
        return [
            room.current_phase || '',
            room.current_round || 0,
            mode,
            payload.attempt || 1,
            payload.has_voted ? '1' : '0',
            payload.heal_potion_used ? '1' : '0',
            payload.poison_potion_used ? '1' : '0',
            victimId,
            targets,
            poisonTargets,
        ].join('|');
    }

    function captureCurrentSelection() {
        if (!actionControls) return null;
        const checkedRadios = Array.from(actionControls.querySelectorAll('input[type="radio"]:checked')).map((el) => ({
            name: el.name,
            value: el.value,
        }));
        const checkedBoxes = Array.from(actionControls.querySelectorAll('input[type="checkbox"]:checked')).map((el) => ({
            name: el.name,
            value: el.value,
        }));
        const selectEl = actionControls.querySelector('#ww-witch-poison-target');
        return {
            radios: checkedRadios,
            boxes: checkedBoxes,
            witchPoisonValue: selectEl ? selectEl.value : '',
        };
    }

    function restoreSelection(saved) {
        if (!actionControls || !saved) return;
        saved.radios.forEach(({ name, value }) => {
            const el = actionControls.querySelector(`input[type="radio"][name="${name}"][value="${value}"]`);
            if (el) el.checked = true;
        });
        saved.boxes.forEach(({ name, value }) => {
            const el = actionControls.querySelector(`input[type="checkbox"][name="${name}"][value="${value}"]`);
            if (el) el.checked = true;
        });
        if (saved.witchPoisonValue) {
            const hiddenEl = actionControls.querySelector('#ww-witch-poison-target');
            if (hiddenEl) hiddenEl.value = saved.witchPoisonValue;
            const dropdown = actionControls.querySelector('.ww-spooky-dropdown');
            if (dropdown) {
                const matchItem = dropdown.querySelector(`.ww-spooky-dropdown-item[data-value="${CSS.escape(saved.witchPoisonValue)}"]`);
                const labelEl = dropdown.querySelector('.ww-spooky-dropdown-label');
                dropdown.querySelectorAll('.ww-spooky-dropdown-item').forEach((btn) => btn.classList.remove('is-selected'));
                if (matchItem && labelEl) {
                    matchItem.classList.add('is-selected');
                    labelEl.textContent = matchItem.dataset.label || matchItem.textContent.trim();
                    labelEl.classList.remove('is-placeholder');
                }
            }
        }
        syncSelectedOptionClasses();
    }

    function renderActionControls(room, privateTurn) {
        if (!actionControls) return;
        const mode = privateTurn.action_mode;
        const payload = privateTurn.action_payload || {};

        if (!mode) {
            actionControls.hidden = true;
            actionControls.innerHTML = '';
            lastActionRenderKey = null;
            return;
        }

        const renderKey = buildActionRenderKey(room, privateTurn);
        if (renderKey === lastActionRenderKey) {
            // Identical phase/targets/attempt — DO NOT wipe DOM so user's radio selection stays intact!
            actionControls.hidden = false;
            return;
        }

        const previousSelection = captureCurrentSelection();
        lastActionRenderKey = renderKey;
        actionControls.hidden = false;

        const themeCfg = ACTION_THEME_CONFIG[mode] || {};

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
                        <span>${escapeHtml(t.nickname)}</span>
                    </label>`
                )
                .join('');

            const btnText = themeCfg.submitLabel ? themeCfg.submitLabel(payload.attempt || 1) : `Submit Target Vote (Attempt #${payload.attempt || 1})`;

            actionControls.innerHTML = `
                <div class="ww-target-grid">${optionsHtml}</div>
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-submit-wolf-vote" style="margin-top: 12px;">
                    ${escapeHtml(btnText)}
                </button>
            `;

            actionControls.querySelectorAll('input[name="ww_werewolf_target"]').forEach((input) => {
                input.addEventListener('change', syncSelectedOptionClasses);
            });
            restoreSelection(previousSelection);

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
            const victimName = victim ? escapeHtml(victim.nickname) : 'Unknown';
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
            return;
        }

        if (mode === 'cupid_pair') {
            const targets = Array.isArray(payload.eligible_targets) ? payload.eligible_targets : [];
            const optionsHtml = targets
                .map(
                    (t) => `
                    <label class="ww-target-option">
                        <input type="checkbox" name="ww_cupid_lover" value="${t.id}">
                        <span>${escapeHtml(t.nickname)}</span>
                    </label>`
                )
                .join('');
            actionControls.innerHTML = `
                <div class="ww-target-grid">${optionsHtml}</div>
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-submit-cupid" style="margin-top: 12px;">
                    Bind Two Lovers
                </button>
            `;
            actionControls.querySelectorAll('input[name="ww_cupid_lover"]').forEach((input) => {
                input.addEventListener('change', syncSelectedOptionClasses);
            });
            restoreSelection(previousSelection);

            const btn = document.getElementById('btn-ww-submit-cupid');
            btn.addEventListener('click', async () => {
                const checked = Array.from(actionControls.querySelectorAll('input[name="ww_cupid_lover"]:checked'));
                if (checked.length !== 2) {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Select exactly two different players.';
                    return;
                }
                btn.disabled = true;
                errorBox.hidden = true;
                try {
                    const res = await fetch(cupidActionUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'X-Werewolf-Device-Token': deviceToken,
                        },
                        body: JSON.stringify({
                            first_lover_id: Number.parseInt(checked[0].value, 10),
                            second_lover_id: Number.parseInt(checked[1].value, 10),
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        errorBox.hidden = false;
                        errorBox.textContent = data.message || 'Unable to bind Lovers.';
                        btn.disabled = false;
                        return;
                    }
                    applyState(data);
                } catch {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Network error while binding Lovers.';
                    btn.disabled = false;
                }
            });
            return;
        }

        if (mode === 'doctor_protect' || mode === 'seer_inspect' || mode === 'sorcerer_inspect' || mode === 'day_vote' || mode === 'hunter_retaliation') {
            if (payload.has_voted) {
                actionControls.innerHTML = `<div class="ww-action-submitted">Your selection for Attempt #${payload.attempt || 1} has been locked in. Waiting for other players...</div>`;
                return;
            }
            const urlMap = {
                doctor_protect: doctorActionUrl,
                seer_inspect: seerActionUrl,
                sorcerer_inspect: sorcererActionUrl,
                day_vote: dayVoteUrl,
                hunter_retaliation: hunterActionUrl,
            };
            const targets = Array.isArray(payload.eligible_targets) ? payload.eligible_targets : [];
            const optionsHtml = targets
                .map(
                    (t) => `
                    <label class="ww-target-option">
                        <input type="radio" name="ww_role_target" value="${t.id}">
                        <span>${escapeHtml(t.nickname)}</span>
                    </label>`
                )
                .join('');
            const btnText = themeCfg.submitLabel ? themeCfg.submitLabel(payload.attempt || 1) : `Submit Selection (Attempt #${payload.attempt || 1})`;
            const skipVoteBtnHtml = mode === 'day_vote'
                ? `<button type="button" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-skip-day-vote" style="margin-top: 8px; width: 100%; border-color: rgba(255,255,255,0.34); color: #f4f7ee; background: rgba(255,255,255,0.08);">
                        Skip Vote (Abstain)
                   </button>`
                : '';

            actionControls.innerHTML = `
                <div class="ww-target-grid">${optionsHtml}</div>
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-submit-role-target" style="margin-top: 12px;">
                    ${escapeHtml(btnText)}
                </button>
                ${skipVoteBtnHtml}
            `;
            actionControls.querySelectorAll('input[name="ww_role_target"]').forEach((input) => {
                input.addEventListener('change', syncSelectedOptionClasses);
            });
            restoreSelection(previousSelection);

            const btn = document.getElementById('btn-ww-submit-role-target');
            const skipVoteBtn = document.getElementById('btn-ww-skip-day-vote');

            if (skipVoteBtn) {
                skipVoteBtn.addEventListener('click', async () => {
                    skipVoteBtn.disabled = true;
                    if (btn) btn.disabled = true;
                    errorBox.hidden = true;
                    try {
                        const res = await fetch(dayVoteUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': getCsrfToken(),
                                'X-Werewolf-Device-Token': deviceToken,
                            },
                            body: JSON.stringify({ abstain: true }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.success) {
                            errorBox.hidden = false;
                            errorBox.textContent = data.message || 'Unable to skip vote.';
                            skipVoteBtn.disabled = false;
                            if (btn) btn.disabled = false;
                            return;
                        }
                        applyState(data);
                    } catch {
                        errorBox.hidden = false;
                        errorBox.textContent = 'Network error while skipping vote.';
                        skipVoteBtn.disabled = false;
                        if (btn) btn.disabled = false;
                    }
                });
            }

            btn.addEventListener('click', async () => {
                const selected = actionControls.querySelector('input[name="ww_role_target"]:checked');
                if (!selected) {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Please select a target first.';
                    return;
                }
                btn.disabled = true;
                errorBox.hidden = true;
                try {
                    const res = await fetch(urlMap[mode], {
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
                        btn.disabled = false;
                        return;
                    }
                    applyState(data);
                } catch {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Network error while submitting selection.';
                    btn.disabled = false;
                }
            });
            return;
        }

        if (mode === 'witch_potions') {
            const healStatus = payload.heal_potion_used ? 'Used' : 'Available';
            const poisonStatus = payload.poison_potion_used ? 'Used' : 'Available';
            const victim = payload.pending_victim;
            const poisonTargets = Array.isArray(payload.poison_targets) ? payload.poison_targets : [];
            const poisonItemsHtml = poisonTargets
                .map(
                    (t) => `
                    <button type="button" class="ww-spooky-dropdown-item" data-value="${t.id}" data-label="${escapeHtml(t.nickname)}" role="option">
                        <span>${escapeHtml(t.nickname)}</span>
                    </button>`
                )
                .join('');

            const poisonPickerHtml = !payload.poison_potion_used && poisonTargets.length > 0
                ? `
                    <div class="ww-spooky-dropdown" id="ww-witch-poison-dropdown">
                        <input type="hidden" id="ww-witch-poison-target" value="">
                        <button type="button" class="ww-spooky-dropdown-trigger" id="btn-ww-witch-dropdown" aria-haspopup="listbox" aria-expanded="false">
                            <span class="ww-spooky-dropdown-label is-placeholder">Select target to poison</span>
                            <svg class="ww-spooky-dropdown-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>
                        <div class="ww-spooky-dropdown-menu" role="listbox" hidden>
                            ${poisonItemsHtml}
                        </div>
                    </div>
                    <button type="button" class="button button-primary ww-action-btn" id="btn-ww-witch-poison">Use Death Potion</button>
                `
                : '';

            actionControls.innerHTML = `
                <div class="ww-alpha-victim-banner">
                    Heal Potion: <strong>${healStatus}</strong> &bull; Death Potion: <strong>${poisonStatus}</strong>
                    ${victim ? `<br>Tonight's victim: <strong>${escapeHtml(victim.nickname)}</strong>` : ''}
                </div>
                <div class="ww-alpha-btn-row">
                    ${victim && !payload.heal_potion_used ? '<button type="button" class="button button-primary ww-action-btn" id="btn-ww-witch-heal">Use Heal Potion</button>' : ''}
                    ${poisonPickerHtml}
                    <button type="button" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-witch-skip">Skip Tonight</button>
                </div>
            `;

            const dropdown = actionControls.querySelector('#ww-witch-poison-dropdown');
            if (dropdown) {
                const triggerBtn = dropdown.querySelector('#btn-ww-witch-dropdown');
                const menu = dropdown.querySelector('.ww-spooky-dropdown-menu');
                const labelEl = dropdown.querySelector('.ww-spooky-dropdown-label');
                const hiddenInput = dropdown.querySelector('#ww-witch-poison-target');

                const closeMenu = () => {
                    dropdown.classList.remove('is-open');
                    if (menu) menu.hidden = true;
                    if (triggerBtn) triggerBtn.setAttribute('aria-expanded', 'false');
                };

                if (triggerBtn && menu) {
                    triggerBtn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        const willOpen = menu.hidden;
                        dropdown.classList.toggle('is-open', willOpen);
                        menu.hidden = !willOpen;
                        triggerBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    });

                    menu.querySelectorAll('.ww-spooky-dropdown-item').forEach((item) => {
                        item.addEventListener('click', () => {
                            const val = item.getAttribute('data-value') || '';
                            const text = item.getAttribute('data-label') || item.textContent.trim();
                            if (hiddenInput) hiddenInput.value = val;
                            if (labelEl) {
                                labelEl.textContent = text;
                                labelEl.classList.remove('is-placeholder');
                            }
                            menu.querySelectorAll('.ww-spooky-dropdown-item').forEach((b) => b.classList.remove('is-selected'));
                            item.classList.add('is-selected');
                            closeMenu();
                        });
                    });

                    document.addEventListener('click', (e) => {
                        if (!dropdown.contains(e.target)) {
                            closeMenu();
                        }
                    });
                }
            }

            restoreSelection(previousSelection);

            const sendWitch = async (choice, targetId = null) => {
                errorBox.hidden = true;
                try {
                    const res = await fetch(witchActionUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'X-Werewolf-Device-Token': deviceToken,
                        },
                        body: JSON.stringify({ choice, target_participant_id: targetId }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        errorBox.hidden = false;
                        errorBox.textContent = data.message || 'Unable to submit Witch action.';
                        return;
                    }
                    applyState(data);
                } catch {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Network error while submitting Witch action.';
                }
            };

            const healBtn = document.getElementById('btn-ww-witch-heal');
            if (healBtn) healBtn.addEventListener('click', () => sendWitch('heal'));
            const poisonBtn = document.getElementById('btn-ww-witch-poison');
            if (poisonBtn) {
                poisonBtn.addEventListener('click', () => {
                    const sel = document.getElementById('ww-witch-poison-target');
                    const tid = sel && sel.value ? Number.parseInt(sel.value, 10) : 0;
                    if (!tid) {
                        errorBox.hidden = false;
                        errorBox.textContent = 'Select a player to poison.';
                        return;
                    }
                    sendWitch('poison', tid);
                });
            }
            const skipBtn = document.getElementById('btn-ww-witch-skip');
            if (skipBtn) skipBtn.addEventListener('click', () => sendWitch('skip'));
            return;
        }

        if (mode === 'witch_day_poison') {
            const targets = Array.isArray(payload.eligible_targets) ? payload.eligible_targets : [];
            const optionsHtml = targets
                .map(
                    (t) => `
                    <label class="ww-target-option">
                        <input type="radio" name="ww_witch_day_target" value="${t.id}">
                        <span>${escapeHtml(t.nickname)}</span>
                    </label>`
                )
                .join('');
            actionControls.innerHTML = `
                <div class="ww-target-grid">${optionsHtml}</div>
                <div class="ww-alpha-btn-row">
                    <button type="button" class="button button-primary ww-action-btn" id="btn-ww-witch-day-poison">Use Death Potion</button>
                    <button type="button" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-witch-day-skip">Skip</button>
                </div>
            `;
            actionControls.querySelectorAll('input[name="ww_witch_day_target"]').forEach((input) => {
                input.addEventListener('change', syncSelectedOptionClasses);
            });
            restoreSelection(previousSelection);

            const sendDayWitch = async (skip, targetId = null) => {
                errorBox.hidden = true;
                try {
                    const res = await fetch(witchDayPoisonUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'X-Werewolf-Device-Token': deviceToken,
                        },
                        body: JSON.stringify({ skip, target_participant_id: targetId }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        errorBox.hidden = false;
                        errorBox.textContent = data.message || 'Unable to submit Witch action.';
                        return;
                    }
                    applyState(data);
                } catch {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Network error while submitting Witch action.';
                }
            };

            document.getElementById('btn-ww-witch-day-poison').addEventListener('click', () => {
                const selected = actionControls.querySelector('input[name="ww_witch_day_target"]:checked');
                if (!selected) {
                    errorBox.hidden = false;
                    errorBox.textContent = 'Please select a player to poison, or click Skip.';
                    return;
                }
                sendDayWitch(false, Number.parseInt(selected.value, 10));
            });
            document.getElementById('btn-ww-witch-day-skip').addEventListener('click', () => sendDayWitch(true));
        }
    }

    function applyState(data) {
        const room = data.room || {};
        const narration = data.narration || {};
        const privateTurn = data.private_turn || {};
        const convNotice = data.conversion_notice || null;

        // If Host clicked Rematch, room returns to waiting -> redirect member seamlessly back to Waiting Lobby
        if (room.status === 'waiting' && waitingUrl) {
            if (rejoinRematchBtn) {
                rejoinRematchBtn.disabled = false;
                rejoinRematchBtn.textContent = 'Rejoin Lobby Now';
            }
            window.location.assign(waitingUrl);
            return;
        }

        // Keep polling at 4s while completed so member detects Host Rematch promptly
        if (room.status === 'completed' && rejoinRematchBtn) {
            rejoinRematchBtn.disabled = true;
            rejoinRematchBtn.textContent = 'Rejoin (Waiting for Host Rematch...)';
        }

        connBadge.className = 'ww-conn-pill is-connected';
        connBadge.textContent = 'Connected';
        errorBox.hidden = true;

        if (data.self) {
            cachedSelfRole = data.self;
            updateRolePeekDisplay();
            const isEliminated = cachedSelfRole.participant_type === 'player' && cachedSelfRole.participation_status === 'eliminated';
            shell.dataset.playerStatus = isEliminated ? 'eliminated' : 'alive';
            if (deadBanner) {
                deadBanner.hidden = !isEliminated || room.status === 'completed';
            }
            if (deadScreenFrame) {
                deadScreenFrame.hidden = !isEliminated || room.status === 'completed';
            }
        }

        // Phase mood & role-specific spotlight theme
        shell.dataset.phaseMood = getPhaseMood(room.current_phase);
        if (phaseEyebrow) {
            phaseEyebrow.textContent = getPhaseEyebrow(room.current_phase, room.status);
        }

        const roomCodeForFx = room.room_code || shell.dataset.roomCode || '';
        const hasSeenFx = (key) => {
            try {
                return Boolean(window.sessionStorage.getItem(key));
            } catch {
                return false;
            }
        };
        const markFxOnce = (key) => {
            try {
                if (window.sessionStorage.getItem(key)) return false;
                window.sessionStorage.setItem(key, '1');
                return true;
            } catch {
                return true;
            }
        };

        latestHasGameResult = Boolean(data.game_result);
        let pendingOutcomeFx = null;
        if (data.game_result) {
            const gr = data.game_result;
            const factionLabel = gr.winning_faction === 'good'
                ? 'Good Faction Wins'
                : gr.winning_faction === 'evil'
                    ? 'Evil Faction Wins'
                    : gr.winning_faction === 'lovers'
                        ? 'Lovers (Third Faction) Win'
                        : 'Match Completed';
            const resFxKey = `ww_fx_result_${roomCodeForFx}_${gr.final_round || 1}_${gr.winning_faction || ''}`;
            if (typeof gr.did_i_win === 'boolean' && markFxOnce(resFxKey)) {
                pendingOutcomeFx = () => {
                    if (gr.did_i_win) {
                        launchConfetti('werewolf', factionLabel, 'Your faction claimed victory!');
                    } else {
                        showScreenCrack('werewolf', 'You Were Defeated', `${factionLabel}. Better luck in the next match!`);
                    }
                };
            }
        }

        let enqueuedBlockingFx = false;

        if (convNotice && conversionBox) {
            conversionBox.hidden = false;
            conversionTitle.textContent = convNotice.title || '';
            conversionMsg.textContent = convNotice.message || '';

            if (!data.game_result && convNotice.type === 'self_converted') {
                if (markFxOnce(`ww_fx_alpha_converted_${roomCodeForFx}`)) {
                    enqueueFx((done) => {
                        showFullScreenRoleEffect({
                            kind: 'alpha_convert',
                            eyebrow: 'ALPHA WOLF TRANSFORMATION',
                            headline: 'You Have Become a Werewolf',
                            caption: convNotice.message || 'The Alpha Wolf has claimed you. You now hunt with the Werewolf pack while preserving your original role card.',
                            onClose: done,
                        });
                    });
                }
            }
        } else if (conversionBox) {
            conversionBox.hidden = true;
        }

        if (data.lover_notice && loverBox && loverMsg) {
            loverBox.hidden = false;
            loverMsg.textContent = data.lover_notice.message || '';

            if (!data.game_result && data.lover_notice.partner_nickname) {
                if (markFxOnce(`ww_fx_cupid_lover_${roomCodeForFx}_${data.lover_notice.partner_nickname}`)) {
                    enqueueFx((done) => {
                        showFullScreenRoleEffect({
                            kind: 'cupid_lovers',
                            eyebrow: 'CUPID\'S BOND',
                            headline: 'You Are Bound as Lovers',
                            caption: `Cupid linked your fate with ${data.lover_notice.partner_nickname}. Protect each other — if one falls, the other follows.`,
                            onClose: done,
                        });
                    });
                }
            }
        } else if (loverBox) {
            loverBox.hidden = true;
        }

        const witchHealedRound = data.personal_effects ? Number(data.personal_effects.witch_healed_round || 0) : 0;
        let showedWitchHealNow = false;
        if (witchHealedRound > 0) {
            if (markFxOnce(`ww_fx_witch_heal_${roomCodeForFx}_${witchHealedRound}`)) {
                showedWitchHealNow = true;
                enqueuedBlockingFx = true;
                enqueueFx((done) => {
                    showFullScreenRoleEffect({
                        kind: 'witch_heal',
                        eyebrow: `ROUND ${witchHealedRound} • WITCH'S HEAL POTION`,
                        headline: 'Saved by a Healing Potion',
                        caption: 'You were attacked in the night, but the Witch\'s healing elixir brought you back from the brink of death.',
                        duration: 10000,
                        onClose: done,
                    });
                });
            }
        }

        const inspectResult = data.seer_result || data.sorcerer_result || null;
        if (inspectResult && inspectionBox && inspectionTitle && inspectionMsg) {
            inspectionBox.hidden = false;
            inspectionTitle.textContent = data.seer_result ? 'Seer Inspection Result' : 'Sorcerer Inspection Result';
            const targetName = String(inspectResult.target_nickname || '').trim();
            const rawLabel = String(inspectResult.label || '').trim();
            const cleanLabel = targetName && rawLabel.toLowerCase().startsWith(`${targetName.toLowerCase()} `)
                ? rawLabel.slice(targetName.length).trim()
                : rawLabel;
            inspectionMsg.textContent = targetName ? `${targetName}: ${cleanLabel}` : cleanLabel;
        } else if (inspectionBox) {
            inspectionBox.hidden = true;
        }

        if (announcementsBox && Array.isArray(data.public_announcements) && data.public_announcements.length > 0) {
            announcementsBox.hidden = false;
            announcementsBox.innerHTML = data.public_announcements
                .map((a) => `<p>${escapeHtml(a.message || '')}</p>`)
                .join('');

            // Trigger Mayor Reveal 3D proclamation for ALL players (including Werewolves)
            data.public_announcements.forEach((ann) => {
                if (ann.type !== 'mayor_revealed') {
                    return;
                }
                const rawMsg = String(ann.message || '').trim();
                if (!rawMsg) return;
                const fxKey = `ww_fx_mayor_${roomCodeForFx}_${ann.round || 0}_${rawMsg}`;
                if (!markFxOnce(fxKey)) return;

                const mayorName = ann.mayor_nickname || rawMsg.split(' has ')[0] || 'A player';
                enqueueFx((done) => {
                    showFullScreenRoleEffect({
                        kind: 'mayor_reveal',
                        eyebrow: `ROUND ${ann.round || 1} • MAYOR PROCLAMATION`,
                        headline: `${mayorName} Is the Mayor!`,
                        caption: `${mayorName} has publicly revealed themselves as Mayor. Their daytime vote now counts as 4!`,
                        duration: 9000,
                        onClose: done,
                    });
                });
            });

            // Trigger personal 3D full-screen effects for affected players (held for N * 10s),
            // and 1-by-1 sequential pop-up cards (10s each or Continue) for unaffected players.
            const myParticipantId = cachedSelfRole ? Number(cachedSelfRole.participant_id || 0) : 0;
            const myElimReason = cachedSelfRole ? String(cachedSelfRole.elimination_reason || '') : '';

            const unseenElimAnns = data.public_announcements.filter((ann) => {
                if (ann.type !== 'night_deaths' && ann.type !== 'day_elimination') {
                    return false;
                }
                const rawMsg = String(ann.message || '').trim();
                if (!rawMsg) return false;
                const fxKey = `ww_fx_seen_${roomCodeForFx}_${ann.round || 0}_${ann.type}_${rawMsg}`;
                return !hasSeenFx(fxKey);
            });

            const buildPersonalElimConfig = (cause, fallbackKind, roundLabel) => {
                if (cause === 'hunter_retaliation') {
                    return {
                        kind: 'hunter_shot',
                        eyebrow: `ROUND ${roundLabel} • HUNTER'S FINAL SHOT`,
                        headline: 'Taken Down by the Hunter',
                        caption: 'With their final breath, the Hunter took aim and eliminated you. You can still follow the match as a fallen player.',
                    };
                }
                if (cause === 'witch_poison') {
                    return {
                        kind: 'witch_poison',
                        eyebrow: `ROUND ${roundLabel} • WITCH'S DEATH POTION`,
                        headline: 'Poisoned by the Witch',
                        caption: 'A lethal potion from the Witch has claimed you. You can still follow the match as a fallen player.',
                    };
                }
                if (cause === 'lovers_chain') {
                    return {
                        kind: 'lovers_chain',
                        eyebrow: `ROUND ${roundLabel} • LOVERS BOND`,
                        headline: 'Heartbroken Until the End',
                        caption: 'Your Lover was eliminated, and your bound fate claimed you as well.',
                    };
                }
                if (fallbackKind === 'day_vote' || cause === 'day_vote') {
                    return {
                        kind: 'day_vote',
                        eyebrow: `ROUND ${roundLabel} • VILLAGE VERDICT`,
                        headline: 'You Were Eliminated by Vote',
                        caption: 'The village voted to exile you. You can still follow the match as a fallen player.',
                    };
                }
                return {
                    kind: 'werewolf_kill',
                    eyebrow: `ROUND ${roundLabel} • NIGHT ATTACK`,
                    headline: 'You Were Killed by the Werewolves',
                    caption: 'The Werewolves claimed you during the night. You can continue watching the match as a fallen villager.',
                };
            };

            const buildPublicCardConfig = (ev, annRound, defaultType) => {
                const name = ev.nickname || 'A player';
                const cause = ev.cause || (defaultType === 'day_elimination' ? 'day_vote' : 'werewolf_attack');
                if (cause === 'hunter_retaliation') {
                    return {
                        game: 'werewolf',
                        kind: 'werewolf_hunter',
                        badge: `Round ${annRound} • Hunter's Final Shot`,
                        headline: 'Taken Down by the Hunter',
                        caption: `${name} was eliminated by the Hunter's final shot.`,
                    };
                }
                if (cause === 'witch_poison') {
                    return {
                        game: 'werewolf',
                        kind: 'werewolf_poison',
                        badge: `Round ${annRound} • Witch's Death Potion`,
                        headline: 'Poisoned by the Witch',
                        caption: `${name} was eliminated by the Witch's Death Potion.`,
                    };
                }
                if (cause === 'lovers_chain') {
                    return {
                        game: 'werewolf',
                        kind: 'werewolf_lovers',
                        badge: `Round ${annRound} • Lovers Bond`,
                        headline: 'Fallen for Love',
                        caption: `${name} fell alongside their Lover.`,
                    };
                }
                if (cause === 'day_vote') {
                    return {
                        game: 'werewolf',
                        kind: 'werewolf_vote',
                        badge: `Round ${annRound} • Village Vote`,
                        headline: 'Eliminated by Vote',
                        caption: `${name} was eliminated by the village vote.`,
                    };
                }
                return {
                    game: 'werewolf',
                    kind: 'werewolf_kill',
                    badge: `Round ${annRound} • Night Attack`,
                    headline: 'Killed by the Werewolves',
                    caption: `${name} was killed by the Werewolves during the night.`,
                };
            };

            unseenElimAnns.forEach((ann) => {
                const rawMsg = String(ann.message || '').trim();
                const fxKey = `ww_fx_seen_${roomCodeForFx}_${ann.round || 0}_${ann.type}_${rawMsg}`;
                if (!markFxOnce(fxKey)) return;

                const eliminatedIds = Array.isArray(ann.eliminated_ids) ? ann.eliminated_ids.map(Number) : [];
                const eliminatedEvents = Array.isArray(ann.eliminated_events) ? ann.eliminated_events : [];
                const iWasEliminatedHere = myParticipantId > 0 && eliminatedIds.includes(myParticipantId);
                const annRound = ann.round || 1;

                if (/^no one/i.test(rawMsg)) {
                    if (ann.type === 'night_deaths') {
                        if (!showedWitchHealNow) {
                            enqueuedBlockingFx = true;
                            enqueueFx((done) => {
                                showEliminationBanner({
                                    game: 'werewolf',
                                    kind: 'werewolf_safe',
                                    badge: `Round ${annRound} • Dawn Report`,
                                    headline: 'Peaceful Dawn',
                                    caption: 'No one was killed last night — the village survived.',
                                    duration: 10000,
                                    onClose: done,
                                });
                            });
                        }
                    } else {
                        enqueuedBlockingFx = true;
                        enqueueFx((done) => {
                            showEliminationBanner({
                                game: 'werewolf',
                                kind: 'werewolf_safe',
                                badge: `Round ${annRound} • Village Vote`,
                                headline: 'No Elimination',
                                caption: 'The village spared everyone — no one was eliminated by today\'s vote.',
                                duration: 10000,
                                onClose: done,
                            });
                        });
                    }
                    return;
                }

                if (iWasEliminatedHere) {
                    const myEvent = eliminatedEvents.find((e) => Number(e.participant_id) === myParticipantId);
                    const effectiveCause = (myEvent && myEvent.cause) ? myEvent.cause : myElimReason;
                    const fallbackKind = ann.type === 'day_elimination' ? 'day_vote' : 'werewolf_kill';
                    const totalCount = Math.max(1, eliminatedEvents.length || eliminatedIds.length || 1);
                    const holdDurationMs = totalCount * 10000;
                    const cfg = buildPersonalElimConfig(effectiveCause, fallbackKind, annRound);

                    enqueuedBlockingFx = true;
                    enqueueFx((done) => {
                        showFullScreenRoleEffect({
                            ...cfg,
                            duration: holdDurationMs,
                            onClose: done,
                        });
                    });
                } else if (eliminatedEvents.length > 0) {
                    // Show 1-by-1 pop-up cards sequentially (10s auto-next or click Continue)
                    eliminatedEvents.forEach((ev) => {
                        const cardCfg = buildPublicCardConfig(ev, annRound, ann.type);
                        enqueuedBlockingFx = true;
                        enqueueFx((done) => {
                            showEliminationBanner({
                                ...cardCfg,
                                duration: 10000,
                                onClose: done,
                            });
                        });
                    });
                } else {
                    const names = rawMsg
                        .replace(/^Eliminated (last night|today):\s*/i, '')
                        .replace(/\.$/, '');
                    enqueuedBlockingFx = true;
                    enqueueFx((done) => {
                        showEliminationBanner({
                            game: 'werewolf',
                            kind: ann.type === 'day_elimination' ? 'werewolf_vote' : 'werewolf_kill',
                            badge: ann.type === 'day_elimination'
                                ? `Round ${annRound} • Village Vote`
                                : `Round ${annRound} • Night Attack`,
                            headline: ann.type === 'day_elimination' ? 'Eliminated by Vote' : 'Killed in the Night',
                            caption: ann.type === 'day_elimination'
                                ? `${names} was eliminated by the village vote.`
                                : `${names} was eliminated during the night.`,
                            duration: 10000,
                            onClose: done,
                        });
                    });
                }
            });
        } else if (announcementsBox) {
            announcementsBox.hidden = true;
            announcementsBox.innerHTML = '';
        }

        if (mayorBox) {
            mayorBox.hidden = Boolean(room.is_paused) || !Boolean(data.can_claim_mayor);
        }

        if (victoryBox && data.game_result) {
            const gr = data.game_result;
            const factionLabel = gr.winning_faction === 'good'
                ? 'Good Faction Wins'
                : gr.winning_faction === 'evil'
                    ? 'Evil Faction Wins'
                    : gr.winning_faction === 'lovers'
                        ? 'Lovers (Third Faction) Win'
                        : 'Match Completed';

            if (enqueuedBlockingFx || fxQueueRunning) {
                isAwaitingEliminationBeforeOutcome = true;
                if (pendingOutcomeFx) {
                    queuedOutcomeFx = pendingOutcomeFx;
                    pendingOutcomeFx = null;
                }
            }

            victoryBox.hidden = Boolean(isAwaitingEliminationBeforeOutcome);
            if (victoryBadge) victoryBadge.textContent = `Match Completed • Round ${gr.final_round || 1}`;
            if (victoryTitle) victoryTitle.textContent = factionLabel;
            if (victoryDesc) victoryDesc.textContent = gr.victory_narration || '';
            if (victoryMeta && gr.counts) {
                victoryMeta.textContent = `Final Living — Good: ${gr.counts.living_good_count ?? 0} | Evil: ${gr.counts.living_evil_count ?? 0} | Lovers: ${gr.counts.living_lovers_count ?? 0}`;
            }
            if (victoryParticipants && Array.isArray(gr.participants)) {
                victoryParticipants.innerHTML = gr.participants
                    .map((p) => {
                        const statusLabel = p.participation_status === 'alive' ? 'Alive' : 'Eliminated';
                        return `<li>${escapeHtml(p.nickname || '')} — ${statusLabel}</li>`;
                    })
                    .join('');
            }
            if (timerLabel) timerLabel.textContent = 'Done';
            if (countdownEl) countdownEl.textContent = '00:00';

            if (!isAwaitingEliminationBeforeOutcome && pendingOutcomeFx) {
                pendingOutcomeFx();
                pendingOutcomeFx = null;
            }
        } else if (victoryBox) {
            isAwaitingEliminationBeforeOutcome = false;
            victoryBox.hidden = true;
        }

        if (dayResultsBox && data.day_results) {
            dayResultsBox.hidden = false;
            const dr = data.day_results;
            dayResultsSummary.textContent = dr.selected_candidate_nickname
                ? `Selected for elimination: ${dr.selected_candidate_nickname}`
                : 'No candidate selected (abstention).';
            dayResultsList.innerHTML = (dr.vote_totals || [])
                .map((row) => `<li>${escapeHtml(row.nickname || '')}: ${row.votes} vote(s)</li>`)
                .join('');
        } else if (dayResultsBox) {
            dayResultsBox.hidden = true;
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

        if (!isPaused && privateTurn.is_active_for_me && privateTurn.prompt) {
            const themeCfg = ACTION_THEME_CONFIG[privateTurn.action_mode] || {};
            shell.dataset.activeTheme = themeCfg.theme || 'day_vote';
            privateBox.hidden = false;
            if (turnKicker) turnKicker.textContent = themeCfg.kicker || 'YOUR TURN';
            if (turnHeadline) turnHeadline.textContent = themeCfg.headline || 'Take Action';
            privatePrompt.textContent = privateTurn.prompt;
            renderActionControls(room, privateTurn);
        } else {
            delete shell.dataset.activeTheme;
            privateBox.hidden = true;
            privatePrompt.textContent = '';
            lastActionRenderKey = null;
            if (actionControls) {
                actionControls.hidden = true;
                actionControls.innerHTML = '';
            }
        }

        const nextPollMs = room.status === 'completed'
            ? 8000
            : Math.max(4, Number.parseInt(room.poll_seconds || '5', 10)) * 1000;
        if (nextPollMs !== currentPollMs) {
            currentPollMs = nextPollMs;
        }

        updateCountdownDisplay();
    }

    function scheduleNextPoll(overrideMs = null) {
        if (pollTimer !== null) {
            window.clearTimeout(pollTimer);
            pollTimer = null;
        }
        if (document.hidden) {
            return;
        }
        const base = overrideMs !== null ? overrideMs : currentPollMs;
        const jitter = Math.floor(Math.random() * 1400);
        const backoff = consecutivePollErrors > 0 ? Math.min(20000, consecutivePollErrors * 4500) : 0;
        pollTimer = window.setTimeout(() => {
            pollTimer = null;
            fetchState();
        }, base + jitter + backoff);
    }

    async function fetchState() {
        if (document.hidden || inFlightState) {
            return;
        }
        inFlightState = true;
        try {
            const res = await fetch(stateUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Werewolf-Device-Token': deviceToken,
                },
            });
            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }
            const data = await res.json();
            if (data.success) {
                consecutivePollErrors = 0;
                lastSuccessfulStateAt = Date.now();
                applyState(data);
            }
        } catch {
            consecutivePollErrors = Math.min(5, consecutivePollErrors + 1);
            connBadge.className = 'ww-conn-pill is-connecting';
            connBadge.textContent = 'Reconnecting...';
        } finally {
            inFlightState = false;
            scheduleNextPoll();
        }
    }

    async function sendHeartbeat() {
        if (document.hidden || inFlightHeartbeat) {
            return;
        }
        // Skip redundant heartbeat if play-state already refreshed our activity within the last 22 seconds
        if (Date.now() - lastSuccessfulStateAt < 22000) {
            return;
        }
        inFlightHeartbeat = true;
        try {
            await fetch(heartbeatUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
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

    function startTimers() {
        stopTimers();
        scheduleNextPoll(clientJitterMs);
        heartbeatTimer = window.setInterval(sendHeartbeat, Math.max(heartbeatMs, 25000));
        clockTimer = window.setInterval(updateCountdownDisplay, 500);
    }

    function stopTimers() {
        if (pollTimer !== null) {
            window.clearTimeout(pollTimer);
            pollTimer = null;
        }
        if (zeroSyncTimer !== null) {
            window.clearTimeout(zeroSyncTimer);
            zeroSyncTimer = null;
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
            fetchState();
            startTimers();
        }
    });

    window.addEventListener('pagehide', stopTimers);

    fetchState();
    startTimers();
}
