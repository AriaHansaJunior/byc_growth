function parsePositiveInt(value) {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return null;
    }
    const trimmed = String(value).trim();
    if (!/^\d+$/.test(trimmed)) {
        return null;
    }
    const parsed = Number.parseInt(trimmed, 10);
    return parsed > 0 ? parsed : null;
}

function parseNonNegativeInt(value) {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return null;
    }
    const trimmed = String(value).trim();
    if (!/^\d+$/.test(trimmed)) {
        return null;
    }
    return Number.parseInt(trimmed, 10);
}

function calculateRecommendedTemplate(playerCount) {
    let werewolf = Math.floor(playerCount / 4);
    const doctor = Math.max(1, Math.floor(playerCount / 12));
    let seer = Math.ceil(doctor * 1.5);

    if (werewolf < 1) {
        werewolf = 1;
    }
    if (seer <= doctor) {
        seer = doctor + 1;
    }
    let villager = playerCount - werewolf - doctor - seer;
    if (villager < 1) {
        const deficit = 1 - villager;
        const reduceWerewolf = Math.min(deficit, Math.max(0, werewolf - 1));
        werewolf -= reduceWerewolf;
        villager = playerCount - werewolf - doctor - seer;
    }

    return {
        werewolf,
        villager,
        seer,
        doctor,
    };
}

function initCopyRoomCode() {
    const copyBtn = document.getElementById('btn-ww-copy-room-code');
    if (!copyBtn) {
        return;
    }

    copyBtn.addEventListener('click', async () => {
        const code = copyBtn.getAttribute('data-copy-code') || '';
        if (!code) {
            return;
        }

        const originalText = copyBtn.textContent;
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(code);
            } else {
                const temp = document.createElement('textarea');
                temp.value = code;
                temp.setAttribute('readonly', '');
                temp.style.position = 'absolute';
                temp.style.left = '-9999px';
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                document.body.removeChild(temp);
            }
            copyBtn.textContent = 'Copied!';
            window.setTimeout(() => {
                copyBtn.textContent = originalText;
            }, 1800);
        } catch {
            copyBtn.textContent = 'Copy Failed';
            window.setTimeout(() => {
                copyBtn.textContent = originalText;
            }, 1800);
        }
    });
}

export function initWerewolfRoomConfigurator() {
    initCopyRoomCode();

    const form = document.getElementById('ww-create-room-form');
    if (!form) {
        return;
    }

    const singleMaxRoles = JSON.parse(form.dataset.singleMax || '[]');
    const goodRoles = JSON.parse(form.dataset.goodRoles || '[]');
    const evilRoles = JSON.parse(form.dataset.evilRoles || '[]');

    const capacityInput = document.getElementById('ww-player-capacity');
    const applyTemplateBtn = document.getElementById('btn-ww-apply-template');
    const allocationText = document.getElementById('ww-allocation-indicator');
    const allocationPill = document.getElementById('ww-allocation-pill');
    const slotsRemainingEl = document.getElementById('ww-slots-remaining');
    const goodCountEl = document.getElementById('ww-good-count');
    const evilCountEl = document.getElementById('ww-evil-count');
    const errorsBox = document.getElementById('ww-config-errors');
    const nextBtn = document.getElementById('btn-ww-create-room-next');

    const roleInputs = Array.from(form.querySelectorAll('[data-role-input]'));
    const optionalToggles = Array.from(form.querySelectorAll('[data-optional-toggle]'));
    const stepperButtons = Array.from(form.querySelectorAll('.ww-stepper-btn'));
    const durationInputs = Array.from(form.querySelectorAll('[data-duration-input]'));

    let autoTemplateActive = true;

    const getRoleInput = (roleKey) => form.querySelector(`[data-role-input="${roleKey}"]`);
    const getOptionalToggle = (roleKey) => form.querySelector(`[data-optional-toggle="${roleKey}"]`);

    function setCardSteppersDisabled(roleKey, disabled) {
        const card = form.querySelector(`[data-role-card="${roleKey}"]`);
        if (!card) {
            return;
        }
        card.classList.toggle('is-enabled', !disabled);
        card.querySelectorAll('.ww-stepper-btn').forEach((btn) => {
            btn.disabled = disabled;
        });
    }

    function applyTemplate(playerCount) {
        if (playerCount === null || playerCount < 7) {
            return;
        }
        const tpl = calculateRecommendedTemplate(playerCount);

        Object.entries(tpl).forEach(([roleKey, qty]) => {
            const input = getRoleInput(roleKey);
            if (input) {
                input.value = String(qty);
            }
        });

        optionalToggles.forEach((toggle) => {
            const roleKey = toggle.getAttribute('data-optional-toggle');
            toggle.checked = false;
            const input = getRoleInput(roleKey);
            if (input) {
                input.value = '0';
                input.min = '0';
                input.readOnly = true;
            }
            setCardSteppersDisabled(roleKey, true);
        });
    }

    function updateDurationPreviews() {
        durationInputs.forEach((input) => {
            const key = input.getAttribute('data-duration-input');
            const preview = form.querySelector(`[data-duration-preview="${key}"]`);
            if (!preview) {
                return;
            }
            const seconds = parsePositiveInt(input.value);
            if (seconds === null) {
                preview.textContent = 'Invalid';
                return;
            }
            const mins = Math.floor(seconds / 60);
            const secs = seconds % 60;
            preview.textContent = `${mins}m ${secs}s`;
        });
    }

    function evaluateAndRender() {
        const errors = [];
        const playerCapacity = parsePositiveInt(capacityInput.value);

        if (playerCapacity === null || playerCapacity < 7) {
            errors.push('Total players must be a whole number of at least 7.');
        }

        const roleCounts = {};
        let totalAllocated = 0;

        roleInputs.forEach((input) => {
            const roleKey = input.getAttribute('data-role-input');
            const isMandatory = input.getAttribute('data-mandatory') === '1';
            const toggle = isMandatory ? null : getOptionalToggle(roleKey);
            const isEnabled = isMandatory || (toggle && toggle.checked);
            const parsed = parseNonNegativeInt(input.value);
            const label = roleKey.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

            if (parsed === null) {
                errors.push(`${label} must be a whole non-negative number.`);
                roleCounts[roleKey] = 0;
                return;
            }

            if (isMandatory && parsed < 1) {
                errors.push(`${label} is mandatory and must have at least 1 player.`);
            }

            if (!isMandatory && isEnabled && parsed < 1) {
                errors.push(`${label} is enabled and must have at least 1 player.`);
            }

            if (isEnabled && singleMaxRoles.includes(roleKey) && parsed > 1) {
                errors.push(`${label} is limited to at most 1 player per game.`);
            }

            const effectiveCount = isEnabled ? parsed : 0;
            roleCounts[roleKey] = effectiveCount;
            totalAllocated += effectiveCount;
        });

        const seerCount = roleCounts.seer || 0;
        const doctorCount = roleCounts.doctor || 0;
        if (seerCount <= doctorCount) {
            errors.push(`Seer (${seerCount}) must be strictly greater than Doctor (${doctorCount}).`);
        }

        let goodCount = 0;
        goodRoles.forEach((roleKey) => {
            goodCount += roleCounts[roleKey] || 0;
        });

        let evilCount = 0;
        evilRoles.forEach((roleKey) => {
            evilCount += roleCounts[roleKey] || 0;
        });

        if (goodCount <= evilCount) {
            errors.push(`Good faction (${goodCount}) must be greater than Evil faction (${evilCount}).`);
        }

        const displayCapacity = playerCapacity ?? 0;
        if (playerCapacity !== null && playerCapacity >= 7 && totalAllocated !== playerCapacity) {
            const diff = playerCapacity - totalAllocated;
            if (diff > 0) {
                errors.push(`Allocate ${diff} more player(s) to match capacity (${totalAllocated} / ${playerCapacity}).`);
            } else {
                errors.push(`Remove ${Math.abs(diff)} player(s) to match capacity (${totalAllocated} / ${playerCapacity}).`);
            }
        }

        durationInputs.forEach((input) => {
            const secs = parsePositiveInt(input.value);
            if (secs === null) {
                const key = input.getAttribute('data-duration-input');
                errors.push(`${key.replace(/_/g, ' ')} duration must be a positive whole number of seconds.`);
            }
        });

        allocationText.textContent = `Allocated: ${totalAllocated} / ${displayCapacity} players`;
        if (playerCapacity !== null && playerCapacity >= 7) {
            const remaining = playerCapacity - totalAllocated;
            if (remaining === 0) {
                slotsRemainingEl.textContent = 'Exact match — ready';
                allocationPill.classList.remove('is-invalid');
                allocationPill.classList.add('is-valid');
            } else if (remaining > 0) {
                slotsRemainingEl.textContent = `${remaining} slot(s) remaining`;
                allocationPill.classList.add('is-invalid');
                allocationPill.classList.remove('is-valid');
            } else {
                slotsRemainingEl.textContent = `${Math.abs(remaining)} slot(s) over capacity`;
                allocationPill.classList.add('is-invalid');
                allocationPill.classList.remove('is-valid');
            }
        } else {
            slotsRemainingEl.textContent = 'Enter at least 7 players';
            allocationPill.classList.add('is-invalid');
            allocationPill.classList.remove('is-valid');
        }

        goodCountEl.textContent = `Good Faction: ${goodCount}`;
        evilCountEl.textContent = `Evil Faction: ${evilCount}`;

        updateDurationPreviews();

        if (errors.length > 0) {
            errorsBox.hidden = false;
            errorsBox.innerHTML = `<strong>Configuration Check:</strong><ul>${errors.map((e) => `<li>${e}</li>`).join('')}</ul>`;
            nextBtn.disabled = true;
        } else {
            errorsBox.hidden = true;
            errorsBox.innerHTML = '';
            nextBtn.disabled = false;
        }
    }

    capacityInput.addEventListener('input', () => {
        const count = parsePositiveInt(capacityInput.value);
        if (autoTemplateActive && count !== null && count >= 7) {
            applyTemplate(count);
        }
        evaluateAndRender();
    });

    if (applyTemplateBtn) {
        applyTemplateBtn.addEventListener('click', () => {
            autoTemplateActive = true;
            const count = parsePositiveInt(capacityInput.value);
            if (count !== null && count >= 7) {
                applyTemplate(count);
            }
            evaluateAndRender();
        });
    }

    optionalToggles.forEach((toggle) => {
        toggle.addEventListener('change', () => {
            autoTemplateActive = false;
            const roleKey = toggle.getAttribute('data-optional-toggle');
            const input = getRoleInput(roleKey);
            if (!input) {
                return;
            }
            if (toggle.checked) {
                input.readOnly = false;
                input.min = '1';
                if ((parseNonNegativeInt(input.value) || 0) < 1) {
                    input.value = '1';
                }
                setCardSteppersDisabled(roleKey, false);
            } else {
                input.value = '0';
                input.min = '0';
                input.readOnly = true;
                setCardSteppersDisabled(roleKey, true);
            }
            evaluateAndRender();
        });
    });

    roleInputs.forEach((input) => {
        input.addEventListener('input', () => {
            autoTemplateActive = false;
            evaluateAndRender();
        });
    });

    stepperButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const roleKey = btn.getAttribute('data-target');
            const delta = Number.parseInt(btn.getAttribute('data-step') || '0', 10);
            const input = getRoleInput(roleKey);
            if (!input || input.readOnly) {
                return;
            }
            autoTemplateActive = false;
            const current = parseNonNegativeInt(input.value) ?? 0;
            const min = Number.parseInt(input.min || '0', 10);
            const max = input.max ? Number.parseInt(input.max, 10) : Number.POSITIVE_INFINITY;
            const next = Math.min(max, Math.max(min, current + delta));
            input.value = String(next);
            evaluateAndRender();
        });
    });

    durationInputs.forEach((input) => {
        input.addEventListener('input', evaluateAndRender);
    });

    // If old() values came back from server validation with optional roles checked, keep manual mode
    if (optionalToggles.some((t) => t.checked)) {
        autoTemplateActive = false;
    }

    evaluateAndRender();
}
