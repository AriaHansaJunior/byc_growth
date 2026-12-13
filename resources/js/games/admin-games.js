/**
 * BYC GROWTH 2.0 — Admin Games Management Component
 * Controls tabs, Guess Me & Growth 100 round modals, live validation, crop studio, and team config.
 */

import { compressCanvasToBlob } from '../components/image-compress';

export function initAdminGames() {
    // ------------------------------------------------------------------
    // TAB SWITCHING
    // ------------------------------------------------------------------
    const tabBtns = document.querySelectorAll('.admin-tab-btn');
    const tabPanes = document.querySelectorAll('.admin-tab-pane');

    function activateTab(targetId) {
        tabPanes.forEach(pane => {
            pane.style.display = (pane.id === targetId) ? 'block' : 'none';
        });
        tabBtns.forEach(b => {
            if (b.getAttribute('data-target') === targetId) {
                b.classList.remove('button-ghost');
                b.classList.add('button-primary');
            } else {
                b.classList.remove('button-primary');
                b.classList.add('button-ghost');
            }
        });
    }

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-target');
            activateTab(targetId);

            const tabCode = targetId.replace('tab-', '');
            const url = new URL(window.location);
            url.searchParams.set('tab', tabCode);
            window.history.replaceState({}, '', url);
        });
    });

    // ------------------------------------------------------------------
    // GUESS ME MODAL HANDLING (WITH 4:3 CROP STUDIO)
    // ------------------------------------------------------------------
    const guessModal = document.getElementById('modal-admin-guess-round');
    const btnAddGuess = document.getElementById('btn-admin-add-guess-round');
    const btnCloseGuess = document.getElementById('btn-close-guess-modal');
    const btnCancelGuess = document.getElementById('btn-cancel-guess-modal');
    const formGuess = document.getElementById('form-admin-guess-round');
    const btnSubmitGuess = document.getElementById('btn-submit-guess-modal');
    const guessFormId = document.getElementById('guess-form-id');
    const guessInputAnswer = document.getElementById('guess-input-answer');
    const guessInputClue = document.getElementById('guess-input-clue');
    const guessInputScore = document.getElementById('guess-input-score');
    const guessTitle = document.getElementById('guess-modal-title');
    const guessFeedback = document.getElementById('guess-clue-validation-feedback');

    const guessDropzone = document.getElementById('guess-dropzone');
    const guessDropzoneTitle = document.getElementById('guess-dropzone-title');
    const guessImgInput = document.getElementById('guess-image-input');
    const guessFileInfo = document.getElementById('guess-crop-file-info');
    const guessFileNameEl = document.getElementById('guess-crop-file-name');
    const guessFileSizeEl = document.getElementById('guess-crop-file-size');
    const btnGuessChangePhoto = document.getElementById('btn-guess-change-photo');
    const guessStudio = document.getElementById('guess-crop-studio');
    const guessViewport = document.getElementById('guess-crop-viewport');
    const guessCropImg = document.getElementById('guess-crop-image-element');
    const guessZoomRange = document.getElementById('guess-crop-zoom-range');
    const guessZoomLabel = document.getElementById('guess-crop-zoom-label');
    const btnGuessResetCrop = document.getElementById('btn-guess-reset-crop');
    const guessExistingWrap = document.getElementById('guess-existing-preview-wrap');
    const guessExistingImg = document.getElementById('guess-existing-img');

    let guessOriginalFile = null;
    let guessImgNaturalW = 0;
    let guessImgNaturalH = 0;
    let guessCurrentZoom = 1.0;
    let guessCurrentOffsetX = 0;
    let guessCurrentOffsetY = 0;
    const guessViewportW = 320;
    const guessViewportH = 240;
    let guessIsDragging = false;
    let guessStartX = 0;
    let guessStartY = 0;
    let guessStartOffsetX = 0;
    let guessStartOffsetY = 0;

    function resetGuessCropper() {
        guessOriginalFile = null;
        if (guessImgInput) guessImgInput.value = '';
        if (guessDropzone) guessDropzone.style.display = 'block';
        if (guessFileInfo) guessFileInfo.style.display = 'none';
        if (guessStudio) guessStudio.style.display = 'none';
        if (guessCropImg) guessCropImg.src = '';
        guessCurrentZoom = 1.0;
        if (guessZoomRange) guessZoomRange.value = '1';
        if (guessZoomLabel) guessZoomLabel.textContent = 'Zoom: 1.0x';
        if (btnSubmitGuess) {
            btnSubmitGuess.disabled = false;
            btnSubmitGuess.textContent = 'Save Round';
        }
    }

    function openGuessModal(isEdit = false, data = {}) {
        if (!guessModal) return;
        resetGuessCropper();

        if (guessTitle) guessTitle.textContent = isEdit ? 'Edit Guess Me Round' : 'Add Guess Me Round';
        if (guessFormId) guessFormId.value = isEdit ? (data.id || '') : '';
        if (guessInputAnswer) guessInputAnswer.value = isEdit ? (data.answer || '') : '';
        if (guessInputClue) guessInputClue.value = isEdit ? (data.clue || '') : '';
        if (guessInputScore) guessInputScore.value = isEdit ? (data.score || 20) : 20;

        if (isEdit && data.imageUrl) {
            if (guessExistingImg) guessExistingImg.src = data.imageUrl;
            if (guessExistingWrap) guessExistingWrap.style.display = 'block';
            if (guessDropzoneTitle) guessDropzoneTitle.textContent = 'Click or drag image to replace current image';
        } else {
            if (guessExistingImg) guessExistingImg.src = '';
            if (guessExistingWrap) guessExistingWrap.style.display = 'none';
            if (guessDropzoneTitle) guessDropzoneTitle.textContent = 'Click or drag image to upload';
        }

        validateClueLive();
        guessModal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        document.body.classList.add('modal-open');
    }

    function closeGuessModal() {
        if (!guessModal) return;
        guessModal.style.display = 'none';
        document.body.style.overflow = '';
        document.body.classList.remove('modal-open');
        resetGuessCropper();
    }

    if (btnAddGuess) btnAddGuess.addEventListener('click', () => openGuessModal(false));
    if (btnCloseGuess) btnCloseGuess.addEventListener('click', closeGuessModal);
    if (btnCancelGuess) btnCancelGuess.addEventListener('click', closeGuessModal);

    document.querySelectorAll('.btn-edit-guess-round').forEach(btn => {
        btn.addEventListener('click', () => {
            openGuessModal(true, {
                id: btn.getAttribute('data-id'),
                answer: btn.getAttribute('data-answer'),
                clue: btn.getAttribute('data-clue'),
                score: btn.getAttribute('data-score'),
                imageUrl: btn.getAttribute('data-image-url')
            });
        });
    });

    if (guessDropzone && guessImgInput) {
        guessDropzone.addEventListener('click', () => guessImgInput.click());
    }
    if (btnGuessChangePhoto && guessImgInput) {
        btnGuessChangePhoto.addEventListener('click', () => guessImgInput.click());
    }

    if (guessDropzone) {
        ['dragenter', 'dragover'].forEach(name => {
            guessDropzone.addEventListener(name, (e) => {
                e.preventDefault();
                e.stopPropagation();
                guessDropzone.classList.add('dragover');
            });
        });
        ['dragleave', 'drop'].forEach(name => {
            guessDropzone.addEventListener(name, (e) => {
                e.preventDefault();
                e.stopPropagation();
                guessDropzone.classList.remove('dragover');
            });
        });
        guessDropzone.addEventListener('drop', (e) => {
            const files = e.dataTransfer.files;
            if (files && files.length > 0) {
                handleGuessFileSelect(files[0]);
            }
        });
    }

    if (guessImgInput) {
        guessImgInput.addEventListener('change', () => {
            if (guessImgInput.files && guessImgInput.files.length > 0) {
                handleGuessFileSelect(guessImgInput.files[0]);
            }
        });
    }

    function handleGuessFileSelect(file) {
        if (!file || !file.type.startsWith('image/')) {
            alert('Please select a valid image file (JPEG, PNG, WEBP, or GIF).');
            return;
        }

        guessOriginalFile = file;
        if (guessFileNameEl) guessFileNameEl.textContent = file.name;
        if (guessFileSizeEl) guessFileSizeEl.textContent = `(${ (file.size / 1024).toFixed(1) } KB)`;

        const reader = new FileReader();
        reader.onload = (e) => {
            if (guessCropImg) {
                guessCropImg.onload = () => {
                    guessImgNaturalW = guessCropImg.naturalWidth;
                    guessImgNaturalH = guessCropImg.naturalHeight;
                    guessCurrentZoom = 1.0;
                    if (guessZoomRange) guessZoomRange.value = '1';
                    if (guessZoomLabel) guessZoomLabel.textContent = 'Zoom: 1.0x';

                    if (guessDropzone) guessDropzone.style.display = 'none';
                    if (guessExistingWrap) guessExistingWrap.style.display = 'none';
                    if (guessFileInfo) guessFileInfo.style.display = 'flex';
                    if (guessStudio) guessStudio.style.display = 'block';

                    alignGuessPosition('center');
                };
                guessCropImg.src = e.target.result;
            }
        };
        reader.readAsDataURL(file);
    }

    function getGuessDimensions() {
        const baseScale = Math.max(guessViewportW / guessImgNaturalW, guessViewportH / guessImgNaturalH);
        const scale = baseScale * guessCurrentZoom;
        const displayW = guessImgNaturalW * scale;
        const displayH = guessImgNaturalH * scale;

        const minOffsetX = guessViewportW - displayW;
        const maxOffsetX = 0;
        const minOffsetY = guessViewportH - displayH;
        const maxOffsetY = 0;

        return { scale, displayW, displayH, minOffsetX, maxOffsetX, minOffsetY, maxOffsetY };
    }

    function clampGuessOffsets() {
        const { minOffsetX, maxOffsetX, minOffsetY, maxOffsetY } = getGuessDimensions();
        guessCurrentOffsetX = Math.min(maxOffsetX, Math.max(minOffsetX, guessCurrentOffsetX));
        guessCurrentOffsetY = Math.min(maxOffsetY, Math.max(minOffsetY, guessCurrentOffsetY));
    }

    function updateGuessImageStyle() {
        if (!guessCropImg) return;
        const { displayW, displayH } = getGuessDimensions();
        guessCropImg.style.width = `${displayW}px`;
        guessCropImg.style.height = `${displayH}px`;
        guessCropImg.style.left = `${guessCurrentOffsetX}px`;
        guessCropImg.style.top = `${guessCurrentOffsetY}px`;
    }

    function alignGuessPosition(align) {
        const { displayW, displayH, minOffsetX, minOffsetY } = getGuessDimensions();
        if (align === 'center') {
            guessCurrentOffsetX = (guessViewportW - displayW) / 2;
            guessCurrentOffsetY = (guessViewportH - displayH) / 2;
        } else if (align === 'top') {
            guessCurrentOffsetY = 0;
        } else if (align === 'bottom') {
            guessCurrentOffsetY = minOffsetY;
        } else if (align === 'left') {
            guessCurrentOffsetX = 0;
        } else if (align === 'right') {
            guessCurrentOffsetX = minOffsetX;
        }
        clampGuessOffsets();
        updateGuessImageStyle();
    }

    if (guessModal) {
        guessModal.querySelectorAll('.guess-preset-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                alignGuessPosition(btn.getAttribute('data-align'));
            });
        });
    }

    if (guessZoomRange) {
        guessZoomRange.addEventListener('input', () => {
            guessCurrentZoom = parseFloat(guessZoomRange.value);
            if (guessZoomLabel) guessZoomLabel.textContent = `Zoom: ${guessCurrentZoom.toFixed(1)}x`;
            clampGuessOffsets();
            updateGuessImageStyle();
        });
    }

    if (btnGuessResetCrop) {
        btnGuessResetCrop.addEventListener('click', () => {
            guessCurrentZoom = 1.0;
            if (guessZoomRange) guessZoomRange.value = '1';
            if (guessZoomLabel) guessZoomLabel.textContent = 'Zoom: 1.0x';
            alignGuessPosition('center');
        });
    }

    if (guessViewport) {
        guessViewport.addEventListener('pointerdown', (e) => {
            guessIsDragging = true;
            guessStartX = e.clientX;
            guessStartY = e.clientY;
            guessStartOffsetX = guessCurrentOffsetX;
            guessStartOffsetY = guessCurrentOffsetY;
            guessViewport.setPointerCapture(e.pointerId);
        });

        guessViewport.addEventListener('pointermove', (e) => {
            if (!guessIsDragging) return;
            const dx = e.clientX - guessStartX;
            const dy = e.clientY - guessStartY;
            guessCurrentOffsetX = guessStartOffsetX + dx;
            guessCurrentOffsetY = guessStartOffsetY + dy;
            clampGuessOffsets();
            updateGuessImageStyle();
        });

        const endGuessDrag = (e) => {
            if (!guessIsDragging) return;
            guessIsDragging = false;
            try { guessViewport.releasePointerCapture(e.pointerId); } catch (_) {}
        };
        guessViewport.addEventListener('pointerup', endGuessDrag);
        guessViewport.addEventListener('pointercancel', endGuessDrag);
    }

    function getGuessCroppedBlob() {
        return new Promise((resolve, reject) => {
            try {
                const { scale } = getGuessDimensions();
                const cropX = -guessCurrentOffsetX / scale;
                const cropY = -guessCurrentOffsetY / scale;
                const cropW = guessViewportW / scale;
                const cropH = guessViewportH / scale;

                const targetW = Math.min(1200, Math.max(640, Math.round(cropW)));
                const targetH = Math.round(targetW * 3 / 4);
                const canvas = document.createElement('canvas');
                canvas.width = targetW;
                canvas.height = targetH;
                const ctx = canvas.getContext('2d');

                ctx.imageSmoothingEnabled = true;
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(
                    guessCropImg,
                    cropX, cropY, cropW, cropH,
                    0, 0, targetW, targetH
                );

                compressCanvasToBlob(canvas, 300 * 1024, 0.85, 520)
                    .then(resolve)
                    .catch(reject);
            } catch (err) {
                reject(err);
            }
        });
    }

    if (formGuess) {
        formGuess.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (btnSubmitGuess) {
                btnSubmitGuess.disabled = true;
                btnSubmitGuess.textContent = 'Saving...';
            }

            try {
                const formData = new FormData(formGuess);

                if (guessOriginalFile) {
                    const blob = await getGuessCroppedBlob();
                    const baseName = (guessOriginalFile.name || 'guess_clue').replace(/\.[^/.]+$/, '');
                    formData.set('image', blob, baseName + '.jpg');
                }

                const actionUrl = formGuess.action || window.location.href;
                const response = await fetch(actionUrl, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                });

                const data = await response.json().catch(() => ({}));

                if (!response.ok || (data && data.success === false)) {
                    const errorMsg = response.status === 413
                        ? 'Image is too large for the server upload limit. Please try a smaller photo.'
                        : (data.error || data.message || 'Validation error. Please check your clue and answer.');
                    if (guessFeedback) {
                        guessFeedback.textContent = errorMsg;
                        guessFeedback.style.color = '#dc2626';
                    } else {
                        alert(errorMsg);
                    }
                    if (btnSubmitGuess) {
                        btnSubmitGuess.disabled = false;
                        btnSubmitGuess.textContent = 'Save Round';
                    }
                    return;
                }

                // Successful save -> reload page to display newly saved round and image
                window.location.reload();
            } catch (err) {
                console.error('Error submitting Guess Me round:', err);
                if (btnSubmitGuess) {
                    btnSubmitGuess.disabled = false;
                    btnSubmitGuess.textContent = 'Save Round';
                }
                alert('An error occurred while saving the round: ' + err.message);
            }
        });
    }

    function validateClueLive() {
        if (!guessInputAnswer || !guessInputClue || !guessFeedback) return;
        const ans = guessInputAnswer.value.trim().toUpperCase();
        const clue = guessInputClue.value.trim().toUpperCase();
        if (!ans || !clue) {
            guessFeedback.textContent = 'Use underscore _ for hidden characters. Clue character length must match the answer length.';
            guessFeedback.style.color = 'var(--muted)';
            return;
        }

        const clueClean = clue.replace(/\s+/g, '');
        if (clueClean.length !== ans.length) {
            guessFeedback.textContent = `Clue length (${clueClean.length}) does not match answer length (${ans.length}).`;
            guessFeedback.style.color = 'var(--red)';
            return;
        }

        for (let i = 0; i < ans.length; i++) {
            const c = clueClean[i];
            const a = ans[i];
            if (c !== '_' && c !== '-' && c !== '.' && c !== a) {
                guessFeedback.textContent = `Character at position ${i + 1} ('${c}') does not match letter in answer ('${a}').`;
                guessFeedback.style.color = 'var(--red)';
                return;
            }
        }

        guessFeedback.textContent = 'Clue characters correctly match the answer.';
        guessFeedback.style.color = 'var(--forest)';
    }

    if (guessInputAnswer) guessInputAnswer.addEventListener('input', validateClueLive);
    if (guessInputClue) guessInputClue.addEventListener('input', validateClueLive);

    // ------------------------------------------------------------------
    // GROWTH 100 MODAL HANDLING
    // ------------------------------------------------------------------
    const growthModal = document.getElementById('modal-admin-growth-round');
    const btnAddGrowth = document.getElementById('btn-admin-add-growth-round');
    const btnCloseGrowth = document.getElementById('btn-close-growth-modal');
    const btnCancelGrowth = document.getElementById('btn-cancel-growth-modal');
    const growthFormId = document.getElementById('growth-form-id');
    const growthInputQuestion = document.getElementById('growth-input-question');
    const growthAnswersList = document.getElementById('growth-answers-dynamic-list');
    const btnAddAnswerRow = document.getElementById('btn-growth-add-answer-row');
    const growthTotalIndicator = document.getElementById('growth-modal-total-indicator');
    const btnSubmitGrowth = document.getElementById('btn-submit-growth-modal');
    const growthTitle = document.getElementById('growth-modal-title');

    function createAnswerRow(text = '', score = 25, index = 0) {
        const row = document.createElement('div');
        row.className = 'growth-answer-editor-row';
        row.style.cssText = 'display: grid; grid-template-columns: 28px 1fr 85px 32px; gap: 8px; align-items: center; width: 100%; box-sizing: border-box;';

        row.innerHTML = `
            <span class="row-num" style="width: 24px; height: 24px; border-radius: 50%; background: var(--paper); border: 1px solid var(--line); font-size: 11px; font-weight: 800; display: flex; align-items: center; justify-content: center; color: var(--forest); flex-shrink: 0;">${index + 1}</span>
            <input type="text" name="answers[${index}][text]" value="${text.replace(/"/g, '&quot;')}" placeholder="Answer choice..." required style="height: 38px; padding: 6px 12px; border: 1px solid var(--line); border-radius: 8px; font-size: 13.5px; font-weight: 600; width: 100%; box-sizing: border-box;">
            <input type="number" name="answers[${index}][score]" value="${score}" min="1" max="100" required class="growth-score-input" style="height: 38px; padding: 6px 8px; border: 1px solid var(--line); border-radius: 8px; font-size: 13.5px; font-weight: 800; text-align: center; width: 85px; box-sizing: border-box;">
            <button type="button" class="btn-remove-answer-row" style="background: none; border: none; color: var(--red); cursor: pointer; font-size: 16px; display: flex; align-items: center; justify-content: center; height: 32px; width: 32px; border-radius: 6px; flex-shrink: 0; padding: 0;" title="Remove row">✕</button>
        `;

        const removeBtn = row.querySelector('.btn-remove-answer-row');
        removeBtn.addEventListener('click', () => {
            if (growthAnswersList.children.length <= 1) {
                alert('At least one survey answer is required.');
                return;
            }
            row.remove();
            reindexAnswerRows();
            calcGrowthTotalLive();
        });

        const scoreInput = row.querySelector('.growth-score-input');
        scoreInput.addEventListener('input', calcGrowthTotalLive);

        return row;
    }

    function reindexAnswerRows() {
        if (!growthAnswersList) return;
        const rows = growthAnswersList.querySelectorAll('.growth-answer-editor-row');
        rows.forEach((row, i) => {
            const numEl = row.querySelector('.row-num');
            if (numEl) numEl.textContent = i + 1;
            const textInput = row.querySelector('input[type="text"]');
            if (textInput) textInput.name = `answers[${i}][text]`;
            const scoreInput = row.querySelector('input[type="number"]');
            if (scoreInput) scoreInput.name = `answers[${i}][score]`;
        });
    }

    function calcGrowthTotalLive() {
        if (!growthAnswersList) return;
        let total = 0;
        const scoreInputs = growthAnswersList.querySelectorAll('.growth-score-input');
        scoreInputs.forEach(input => {
            total += parseInt(input.value || 0, 10);
        });

        if (growthTotalIndicator) {
            if (total === 100) {
                growthTotalIndicator.textContent = 'Total: 100 / 100 PTS';
                growthTotalIndicator.style.background = '#eaf3dc';
                growthTotalIndicator.style.color = 'var(--forest-dark)';
                growthTotalIndicator.style.borderColor = 'var(--lime)';
                if (btnSubmitGrowth) btnSubmitGrowth.disabled = false;
            } else {
                const diff = total - 100;
                growthTotalIndicator.textContent = `Total: ${total} / 100 (${diff > 0 ? '+' + diff : diff})`;
                growthTotalIndicator.style.background = '#fdf0ee';
                growthTotalIndicator.style.color = 'var(--red)';
                growthTotalIndicator.style.borderColor = 'var(--red)';
            }
        }
    }

    function openGrowthModal(isEdit = false, data = {}) {
        if (!growthModal) return;
        if (growthTitle) growthTitle.textContent = isEdit ? 'Edit Survey Question' : 'Add Survey Question';
        if (growthFormId) growthFormId.value = isEdit ? (data.id || '') : '';
        if (growthInputQuestion) growthInputQuestion.value = isEdit ? (data.question || '') : '';

        if (growthAnswersList) {
            growthAnswersList.innerHTML = '';
            if (isEdit && Array.isArray(data.answers) && data.answers.length > 0) {
                data.answers.forEach((ans, i) => {
                    growthAnswersList.appendChild(createAnswerRow(ans.text, ans.score, i));
                });
            } else {
                growthAnswersList.appendChild(createAnswerRow('Choice 1', 40, 0));
                growthAnswersList.appendChild(createAnswerRow('Choice 2', 30, 1));
                growthAnswersList.appendChild(createAnswerRow('Choice 3', 20, 2));
                growthAnswersList.appendChild(createAnswerRow('Choice 4', 10, 3));
            }
        }

        calcGrowthTotalLive();
        growthModal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        document.body.classList.add('modal-open');
    }

    function closeGrowthModal() {
        if (!growthModal) return;
        growthModal.style.display = 'none';
        document.body.style.overflow = '';
        document.body.classList.remove('modal-open');
    }

    if (btnAddGrowth) btnAddGrowth.addEventListener('click', () => openGrowthModal(false));
    if (btnCloseGrowth) btnCloseGrowth.addEventListener('click', closeGrowthModal);
    if (btnCancelGrowth) btnCancelGrowth.addEventListener('click', closeGrowthModal);

    if (btnAddAnswerRow && growthAnswersList) {
        btnAddAnswerRow.addEventListener('click', () => {
            const nextIdx = growthAnswersList.children.length;
            growthAnswersList.appendChild(createAnswerRow('', 10, nextIdx));
            calcGrowthTotalLive();
        });
    }

    document.querySelectorAll('.btn-edit-growth-round').forEach(btn => {
        btn.addEventListener('click', () => {
            let answers = [];
            try {
                answers = JSON.parse(btn.getAttribute('data-answers') || '[]');
            } catch (e) {
                answers = [];
            }
            openGrowthModal(true, {
                id: btn.getAttribute('data-id'),
                question: btn.getAttribute('data-question'),
                answers: answers
            });
        });
    });

    // ------------------------------------------------------------------
    // RESET GAMEPLAY CONFIRMATION HANDLER
    // ------------------------------------------------------------------
    const btnResetGameplay = document.getElementById('btn-admin-reset-gameplay');
    if (btnResetGameplay) {
        btnResetGameplay.addEventListener('click', (e) => {
            e.preventDefault();
            if (typeof window.openAdminConfirm === 'function') {
                window.openAdminConfirm({
                    title: 'Reset Game Scores',
                    message: 'Are you sure you want to reset all game scores and active round states? This action resets cumulative scores for Guess Me! and Growth 100 back to zero. Questions and uploaded images remain safe.',
                    confirmText: 'Yes, Reset Game',
                    buttonClass: 'button-danger',
                    onConfirm: async () => {
                        try {
                            const res = await fetch('/game/reset', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                                    'Accept': 'application/json'
                                }
                            });
                            const json = await res.json();
                            if (json.success) {
                                window.location.reload();
                            } else {
                                alert(json.error || 'Failed to reset gameplay.');
                            }
                        } catch (err) {
                            alert('Failed to reset gameplay: ' + err.message);
                        }
                    }
                });
            }
        });
    }

    // ------------------------------------------------------------------
    // UNIVERSAL TEAM CONFIGURATION MODAL
    // ------------------------------------------------------------------
    const teamConfigModal = document.getElementById('modal-team-config');
    const btnOpenTeamConfig = document.getElementById('btn-open-teams-modal');
    const btnCloseTeamConfig = document.getElementById('btn-close-team-config');
    const btnCancelTeamConfig = document.getElementById('btn-cancel-team-config');
    const formTeamConfig = document.getElementById('form-team-config');
    const teamRowsContainer = document.getElementById('team-rows-container');
    const btnAddTeamRow = document.getElementById('btn-add-team-row');
    const presetTeamBtns = document.querySelectorAll('.btn-preset-teams');
    const teamStatusEl = document.getElementById('team-config-status');

    const COLOR_PALETTE = [
        { code: 'red', name: 'Crimson Red', color: '#bd4c42' },
        { code: 'blue', name: 'Ocean Blue', color: '#315e89' },
        { code: 'forest', name: 'Forest Green', color: '#284e3b' },
        { code: 'gold', name: 'Golden Amber', color: '#855b14' },
        { code: 'purple', name: 'Royal Purple', color: '#5e35b1' },
        { code: 'teal', name: 'Dark Teal', color: '#00695c' },
    ];

    const dataEl = document.getElementById('admin-games-data');
    let currentTeams = [];
    if (dataEl) {
        try {
            currentTeams = JSON.parse(dataEl.dataset.teams || '[]');
        } catch (_) {}
    }

    let workingTeams = Array.isArray(currentTeams) && currentTeams.length >= 2
        ? currentTeams.filter(t => t.game_id === 1 || t.game_id === '1' || !t.game_id).map(t => ({ id: t.id, name: t.name, color: t.code || t.color }))
        : [
            { name: 'Team Red', color: 'red' },
            { name: 'Team Blue', color: 'blue' },
        ];
    if (workingTeams.length < 2 && Array.isArray(currentTeams) && currentTeams.length >= 2) {
        workingTeams = currentTeams.slice(0, 2).map(t => ({ id: t.id, name: t.name, color: t.code || t.color }));
    }

    function renderTeamRows() {
        if (!teamRowsContainer) return;
        teamRowsContainer.innerHTML = '';

        workingTeams.forEach((team, idx) => {
            const row = document.createElement('div');
            row.style.cssText = 'display: grid; grid-template-columns: 28px 1fr 140px 32px; gap: 8px; align-items: center; background: var(--white); padding: 8px 12px; border-radius: 10px; border: 1px solid var(--line); box-sizing: border-box;';

            const colorOpts = COLOR_PALETTE.map(c => `
                <option value="${c.code}" ${(team.color === c.code || team.color === c.color || team.code === c.code) ? 'selected' : ''} style="font-size: 11px; font-weight: 600;">
                    ${c.name}
                </option>
            `).join('');

            row.innerHTML = `
                <span style="font-weight: 800; color: var(--forest); font-size: 13px; text-align: center;">${idx + 1}</span>
                <input type="text" class="team-name-input" value="${(team.name || '').replace(/"/g, '&quot;')}" placeholder="Team Name" required style="width: 100%; border: 1px solid var(--line); border-radius: 8px; padding: 6px 10px; font-size: 13.5px; font-weight: 600; height: 38px; box-sizing: border-box;">
                <select class="team-color-select" style="border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; font-size: 11px; font-weight: 600; background: var(--paper); cursor: pointer; height: 38px; box-sizing: border-box; width: 100%;">
                    ${colorOpts}
                </select>
                <button type="button" class="btn-remove-team-row" style="border: 0; background: transparent; color: var(--red); font-size: 18px; font-weight: 700; cursor: pointer; display: grid; place-items: center; width: 32px; height: 32px; padding: 0;" ${workingTeams.length <= 2 ? 'disabled' : ''}>
                    ×
                </button>
            `;

            row.querySelector('.team-name-input').addEventListener('input', (e) => {
                workingTeams[idx].name = e.target.value;
            });

            row.querySelector('.team-color-select').addEventListener('change', (e) => {
                workingTeams[idx].color = e.target.value;
            });

            const removeBtn = row.querySelector('.btn-remove-team-row');
            removeBtn.addEventListener('click', () => {
                if (workingTeams.length <= 2) {
                    alert('At least 2 teams are required.');
                    return;
                }
                workingTeams.splice(idx, 1);
                renderTeamRows();
            });

            teamRowsContainer.appendChild(row);
        });

        if (teamStatusEl) {
            teamStatusEl.textContent = `${workingTeams.length} teams configured (Min. 2)`;
        }
    }

    if (btnOpenTeamConfig && teamConfigModal) {
        btnOpenTeamConfig.addEventListener('click', () => {
            renderTeamRows();
            teamConfigModal.style.display = 'grid';
            document.body.style.overflow = 'hidden';
            document.body.classList.add('modal-open');
        });
    }

    const closeTeamModal = () => {
        if (!teamConfigModal) return;
        teamConfigModal.style.display = 'none';
        document.body.style.overflow = '';
        document.body.classList.remove('modal-open');
    };

    if (btnCloseTeamConfig) btnCloseTeamConfig.addEventListener('click', closeTeamModal);
    if (btnCancelTeamConfig) btnCancelTeamConfig.addEventListener('click', closeTeamModal);

    presetTeamBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const count = parseInt(btn.dataset.count, 10);
            const presets = {
                2: [{ name: 'Team Red', color: 'red' }, { name: 'Team Blue', color: 'blue' }],
                3: [{ name: 'Team Red', color: 'red' }, { name: 'Team Blue', color: 'blue' }, { name: 'Team Green', color: 'forest' }],
                4: [{ name: 'Team Red', color: 'red' }, { name: 'Team Blue', color: 'blue' }, { name: 'Team Green', color: 'forest' }, { name: 'Team Gold', color: 'gold' }],
            };
            if (presets[count]) {
                workingTeams = JSON.parse(JSON.stringify(presets[count]));
                renderTeamRows();
            }
        });
    });

    if (btnAddTeamRow) {
        btnAddTeamRow.addEventListener('click', () => {
            const nextIdx = workingTeams.length;
            const defColor = COLOR_PALETTE[nextIdx % COLOR_PALETTE.length].code;
            const letters = ['Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon', 'Zeta', 'Eta'];
            workingTeams.push({
                name: `Team ${letters[nextIdx] || (nextIdx + 1)}`,
                color: defColor
            });
            renderTeamRows();
        });
    }

    if (formTeamConfig) {
        formTeamConfig.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (workingTeams.length < 2) {
                alert('At least 2 teams are required.');
                return;
            }
            for (let i = 0; i < workingTeams.length; i++) {
                if (!workingTeams[i].name.trim()) {
                    alert(`Team ${i + 1} name cannot be empty.`);
                    return;
                }
            }

            const saveBtn = document.getElementById('btn-save-teams');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving...';
            }

            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch('/game/teams/configure', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        game: 'all',
                        teams: workingTeams.map(t => ({
                            name: t.name.trim(),
                            color: t.color
                        }))
                    })
                });

                const data = await res.json();
                if (res.ok && data.success) {
                    window.location.reload();
                } else {
                    alert(data.error || 'Failed to save team configuration.');
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save Changes';
                    }
                }
            } catch (err) {
                alert('Failed to save team configuration: ' + err.message);
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save Changes';
                }
            }
        });
    }

    // Toggle Game Visibility Handler
    document.querySelectorAll('.btn-toggle-game-hide').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            const gameId = btn.dataset.gameId;
            if (!gameId) return;

            btn.disabled = true;
            const originalText = btn.textContent;
            btn.textContent = 'Updating...';

            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(`/admin/games/${gameId}/toggle-visibility`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                });

                const data = await res.json();
                if (res.ok && data.success) {
                    const isHidden = Boolean(data.is_hidden);
                    btn.textContent = isHidden ? 'Unhide' : 'Hide';
                    btn.style.background = isHidden ? '#ecfdf5' : '#fef2f2';
                    btn.style.color = isHidden ? '#065f46' : '#991b1b';
                    btn.style.border = isHidden ? '1px solid #6ee7b7' : '1px solid #fca5a5';

                    const badge = document.getElementById(`badge-game-hidden-${gameId}`);
                    if (badge) {
                        badge.style.display = isHidden ? 'inline-block' : 'none';
                    }
                } else {
                    alert(data.error || 'Failed to toggle game visibility.');
                    btn.textContent = originalText;
                }
            } catch (err) {
                alert('Network error while toggling game visibility: ' + err.message);
                btn.textContent = originalText;
            } finally {
                btn.disabled = false;
            }
        });
    });

    // Close on Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (guessModal && guessModal.style.display !== 'none') closeGuessModal();
            if (growthModal && growthModal.style.display !== 'none') closeGrowthModal();
            if (teamConfigModal && teamConfigModal.style.display !== 'none') closeTeamModal();
        }
    });

    // Auto-open modals if action parameter is present in URL
    const urlParams = new URLSearchParams(window.location.search);
    const actionParam = urlParams.get('action');
    const tabParam = urlParams.get('tab');

    if (actionParam === 'add' || actionParam === 'add-question') {
        if (tabParam === 'growth-100') {
            setTimeout(() => {
                openGrowthModal(false);
            }, 120);
        } else if (tabParam === 'guess-me') {
            setTimeout(() => {
                openGuessModal(false);
            }, 120);
        }
    } else if (actionParam === 'add-round') {
        setTimeout(() => {
            openGuessModal(false);
        }, 120);
    }
}
