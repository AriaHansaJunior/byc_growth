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
    const cupidActionUrl = shell.dataset.cupidActionUrl;
    const doctorActionUrl = shell.dataset.doctorActionUrl;
    const seerActionUrl = shell.dataset.seerActionUrl;
    const witchActionUrl = shell.dataset.witchActionUrl;
    const sorcererActionUrl = shell.dataset.sorcererActionUrl;
    const dayVoteUrl = shell.dataset.dayVoteUrl;
    const mayorClaimUrl = shell.dataset.mayorClaimUrl;
    const hunterActionUrl = shell.dataset.hunterActionUrl;
    const witchDayPoisonUrl = shell.dataset.witchDayPoisonUrl;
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
            return;
        }

        if (mode === 'cupid_pair') {
            const targets = Array.isArray(payload.eligible_targets) ? payload.eligible_targets : [];
            const optionsHtml = targets
                .map(
                    (t) => `
                    <label class="ww-target-option">
                        <input type="checkbox" name="ww_cupid_lover" value="${t.id}">
                        <span>${t.nickname.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</span>
                    </label>`
                )
                .join('');
            actionControls.innerHTML = `
                <div class="ww-target-grid">${optionsHtml}</div>
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-submit-cupid" style="margin-top: 12px;">
                    Bind Two Lovers
                </button>
            `;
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
                actionControls.innerHTML = `<div class="ww-action-submitted">Your vote for Attempt #${payload.attempt || 1} has been submitted.</div>`;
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
                        <span>${t.nickname.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</span>
                    </label>`
                )
                .join('');
            actionControls.innerHTML = `
                <div class="ww-target-grid">${optionsHtml}</div>
                <button type="button" class="button button-primary ww-action-btn" id="btn-ww-submit-role-target" style="margin-top: 12px;">
                    Submit Selection (Attempt #${payload.attempt || 1})
                </button>
            `;
            const btn = document.getElementById('btn-ww-submit-role-target');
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
            const poisonOptions = poisonTargets
                .map((t) => `<option value="${t.id}">${t.nickname.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</option>`)
                .join('');

            actionControls.innerHTML = `
                <div class="ww-alpha-victim-banner">
                    Heal Potion: <strong>${healStatus}</strong> &bull; Death Potion: <strong>${poisonStatus}</strong>
                    ${victim ? `<br>Tonight's victim: <strong>${victim.nickname.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</strong>` : ''}
                </div>
                <div class="ww-alpha-btn-row">
                    ${victim && !payload.heal_potion_used ? '<button type="button" class="button button-primary ww-action-btn" id="btn-ww-witch-heal">Use Heal Potion</button>' : ''}
                    ${!payload.poison_potion_used && poisonTargets.length > 0 ? `<select id="ww-witch-poison-target" class="ww-number-input" style="max-width: 200px;"><option value="">Select target to poison</option>${poisonOptions}</select><button type="button" class="button button-primary ww-action-btn" id="btn-ww-witch-poison">Use Death Potion</button>` : ''}
                    <button type="button" class="button button-secondary ww-action-btn ww-action-btn--outline" id="btn-ww-witch-skip">Skip Tonight</button>
                </div>
            `;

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
                        <span>${t.nickname.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</span>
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

        if (data.lover_notice && loverBox && loverMsg) {
            loverBox.hidden = false;
            loverMsg.textContent = data.lover_notice.message || '';
        } else if (loverBox) {
            loverBox.hidden = true;
        }

        const inspectResult = data.seer_result || data.sorcerer_result || null;
        if (inspectResult && inspectionBox && inspectionTitle && inspectionMsg) {
            inspectionBox.hidden = false;
            inspectionTitle.textContent = data.seer_result ? 'Seer Inspection Result' : 'Sorcerer Inspection Result';
            inspectionMsg.textContent = `${inspectResult.target_nickname}: ${inspectResult.label}`;
        } else if (inspectionBox) {
            inspectionBox.hidden = true;
        }

        if (announcementsBox && Array.isArray(data.public_announcements) && data.public_announcements.length > 0) {
            announcementsBox.hidden = false;
            announcementsBox.innerHTML = data.public_announcements
                .map((a) => `<p>${String(a.message || '').replace(/</g, '&lt;').replace(/>/g, '&gt;')}</p>`)
                .join('');
        } else if (announcementsBox) {
            announcementsBox.hidden = true;
            announcementsBox.innerHTML = '';
        }

        if (mayorBox) {
            mayorBox.hidden = !data.can_claim_mayor;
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

            victoryBox.hidden = false;
            if (victoryBadge) victoryBadge.textContent = `Match Completed • Round ${gr.final_round || 1}`;
            if (victoryTitle) victoryTitle.textContent = factionLabel;
            if (victoryDesc) victoryDesc.textContent = gr.victory_narration || '';
            if (victoryMeta && gr.counts) {
                victoryMeta.textContent = `Final Living — Good: ${gr.counts.living_good_count ?? 0} | Evil: ${gr.counts.living_evil_count ?? 0} | Lovers: ${gr.counts.living_lovers_count ?? 0}`;
            }
            if (victoryParticipants && Array.isArray(gr.participants)) {
                victoryParticipants.innerHTML = gr.participants
                    .map((p) => {
                        const safeName = String(p.nickname || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        const statusLabel = p.participation_status === 'alive' ? 'Alive' : 'Eliminated';
                        return `<li>${safeName} — ${statusLabel}</li>`;
                    })
                    .join('');
            }
            if (timerLabel) timerLabel.textContent = 'Match Completed';
            if (countdownEl) countdownEl.textContent = '00:00';
        } else if (victoryBox) {
            victoryBox.hidden = true;
        }

        if (dayResultsBox && data.day_results) {
            dayResultsBox.hidden = false;
            const dr = data.day_results;
            dayResultsSummary.textContent = dr.selected_candidate_nickname
                ? `Selected for elimination (pending S11 resolution): ${dr.selected_candidate_nickname}`
                : 'No candidate selected (abstention).';
            dayResultsList.innerHTML = (dr.vote_totals || [])
                .map((row) => `<li>${String(row.nickname || '').replace(/</g, '&lt;').replace(/>/g, '&gt;')}: ${row.votes} vote(s)</li>`)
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

    fetchState();
            startTimers();
        }
    });

    window.addEventListener('pagehide', stopTimers);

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

    fetchState();
    sendHeartbeat();
    startTimers();
}
