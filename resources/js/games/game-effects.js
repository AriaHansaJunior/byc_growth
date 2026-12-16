/* ============================================================
   BYC GROWTH — Shared Game Visual Effects
   - Confetti Celebration (Win)
   - Cracked Screen Overlay (Loss)
   - Elimination Spotlight Card (General Info)
   - Full-Screen 3D Role & Elimination Animations (Werewolf)
   ============================================================ */

const PALETTES = {
    werewolf: ['#BAD259', '#2E7D32', '#F3C969', '#FAF8F1', '#81C784', '#E5B85C'],
    undercover: ['#397C78', '#D7AD66', '#5B6DA1', '#FAF9F5', '#C2D867', '#F3D79E'],
};

function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function syncFxScrollLock() {
    const hasFullscreenFx = Boolean(
        document.querySelector('.byc-fx-win-overlay, .byc-fx-crack-overlay, .byc-fx-stage')
    );
    document.documentElement.classList.toggle('byc-fx-scroll-lock', hasFullscreenFx);
    document.body.classList.toggle('byc-fx-scroll-lock', hasFullscreenFx);
}

export function launchConfetti(game = 'werewolf', title = 'Victory!', subtitle = '') {
    const existingOverlay = document.querySelector('.byc-fx-win-overlay');
    if (existingOverlay) {
        if (typeof existingOverlay._bycCleanup === 'function') existingOverlay._bycCleanup();
        existingOverlay.remove();
    }
    document.querySelectorAll('.byc-fx-canvas').forEach((c) => c.remove());

    const colors = PALETTES[game] || PALETTES.werewolf;
    const festiveColors = [...colors, '#FFE066', '#FFFFFF', '#FDE68A'];

    const overlay = document.createElement('div');
    overlay.className = `byc-fx-win-overlay is-${game}`;
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');

    overlay.innerHTML = `
        <div class="byc-fx-win-bg" aria-hidden="true">
            <div class="byc-fx-win-rays"></div>
        </div>
        <div class="byc-fx-win-stage">
            <div class="byc-fx-win-crest-wrap" aria-hidden="true">
                <div class="byc-fx-win-ring byc-fx-win-ring--1"></div>
                <div class="byc-fx-win-ring byc-fx-win-ring--2"></div>
                <svg class="byc-fx-win-crest" viewBox="0 0 180 160">
                    <defs>
                        <linearGradient id="wwWinGold" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#fef9c3" />
                            <stop offset="45%" stop-color="#facc15" />
                            <stop offset="100%" stop-color="#ca8a04" />
                        </linearGradient>
                        <linearGradient id="wwWinEmerald" x1="0%" y1="0%" x2="0%" y2="100%">
                            <stop offset="0%" stop-color="#bad259" />
                            <stop offset="100%" stop-color="#2e7d32" />
                        </linearGradient>
                        <filter id="wwWinGlow" x="-30%" y="-30%" width="160%" height="160%">
                            <feGaussianBlur stdDeviation="5" result="b" />
                            <feMerge>
                                <feMergeNode in="b" />
                                <feMergeNode in="SourceGraphic" />
                            </feMerge>
                        </filter>
                    </defs>
                    <g filter="url(#wwWinGlow)">
                        <!-- Crown / Trophy Crest -->
                        <path d="M 36 106 L 26 52 L 62 76 L 90 34 L 118 76 L 154 52 L 144 106 Z" fill="url(#wwWinGold)" stroke="#fef9c3" stroke-width="3" stroke-linejoin="round" />
                        <rect x="36" y="108" width="108" height="16" rx="6" fill="url(#wwWinGold)" stroke="#fef9c3" stroke-width="2.5" />
                        <rect x="48" y="128" width="84" height="12" rx="6" fill="url(#wwWinEmerald)" stroke="#e6f4a6" stroke-width="2" />
                        <!-- Crown Jewels -->
                        <circle cx="90" cy="30" r="7" fill="#fef08a" />
                        <circle cx="24" cy="48" r="5.5" fill="#bad259" />
                        <circle cx="156" cy="48" r="5.5" fill="#bad259" />
                        <circle cx="90" cy="86" r="8" fill="#1b3620" stroke="#fef08a" stroke-width="2.5" />
                    </g>
                </svg>
            </div>
            <div class="byc-fx-win-copy">
                <span class="byc-fx-outcome-eyebrow">VICTORY</span>
                <h2 class="byc-fx-outcome-title">${escapeHtml(title || 'Victory!')}</h2>
                ${subtitle ? `<p class="byc-fx-outcome-sub">${escapeHtml(subtitle)}</p>` : ''}
                <button type="button" class="byc-fx-dismiss-btn byc-fx-win-btn" data-fx-close>View Match Summary</button>
            </div>
        </div>
    `;

    const canvas = document.createElement('canvas');
    canvas.className = 'byc-fx-canvas';
    document.body.appendChild(overlay);
    document.body.appendChild(canvas);
    syncFxScrollLock();

    const ctx = canvas.getContext('2d');
    const resize = () => {
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
    };
    resize();
    window.addEventListener('resize', resize);

    const particles = [];

    const spawnCannons = (countPerSide = 65) => {
        for (let i = 0; i < countPerSide * 2; i++) {
            const fromLeft = i % 2 === 0;
            const x = fromLeft ? Math.random() * 50 : canvas.width - Math.random() * 50;
            const y = canvas.height - Math.random() * 120;
            const angle = fromLeft
                ? -Math.PI * (0.18 + Math.random() * 0.25)
                : -Math.PI * (0.57 + Math.random() * 0.25);
            const speed = 10 + Math.random() * 11;
            particles.push({
                x,
                y,
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed,
                gravity: 0.24,
                drag: 0.99,
                size: 7 + Math.random() * 7,
                color: festiveColors[Math.floor(Math.random() * festiveColors.length)],
                rotation: Math.random() * Math.PI * 2,
                vRot: (Math.random() - 0.5) * 0.24,
                tilt: Math.random() * Math.PI,
                vTilt: 0.08 + Math.random() * 0.12,
                shape: i % 5 === 0 ? 'star' : i % 3 === 0 ? 'circle' : 'ribbon',
                alpha: 1,
                decay: 0.0022,
            });
        }
    };

    const spawnTopShower = (count = 75) => {
        for (let i = 0; i < count; i++) {
            particles.push({
                x: Math.random() * canvas.width,
                y: -15 - Math.random() * 120,
                vx: (Math.random() - 0.5) * 3.2,
                vy: 2.2 + Math.random() * 3.8,
                gravity: 0.06,
                drag: 0.995,
                size: 6 + Math.random() * 6,
                color: festiveColors[Math.floor(Math.random() * festiveColors.length)],
                rotation: Math.random() * Math.PI * 2,
                vRot: (Math.random() - 0.5) * 0.16,
                tilt: Math.random() * Math.PI,
                vTilt: 0.06 + Math.random() * 0.1,
                shape: i % 4 === 0 ? 'star' : i % 3 === 0 ? 'circle' : 'ribbon',
                alpha: 1,
                decay: 0.002,
            });
        }
    };

    const spawnFirework = (fxX, fxY, count = 58) => {
        const baseColor = festiveColors[Math.floor(Math.random() * festiveColors.length)];
        for (let i = 0; i < count; i++) {
            const angle = (Math.PI * 2 * i) / count + (Math.random() - 0.5) * 0.15;
            const speed = 2.5 + Math.random() * 6.5;
            particles.push({
                x: fxX,
                y: fxY,
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed,
                gravity: 0.08,
                drag: 0.965,
                size: 3.5 + Math.random() * 4,
                color: i % 3 === 0 ? '#FFFFFF' : i % 2 === 0 ? baseColor : festiveColors[Math.floor(Math.random() * festiveColors.length)],
                rotation: Math.random() * Math.PI * 2,
                vRot: (Math.random() - 0.5) * 0.2,
                tilt: 0,
                vTilt: 0,
                shape: i % 2 === 0 ? 'star' : 'circle',
                alpha: 1,
                decay: 0.011 + Math.random() * 0.008,
                glow: true,
            });
        }
    };

    // Multi-wave celebration!
    spawnCannons(70);
    spawnTopShower(80);
    spawnFirework(canvas.width * 0.5, canvas.height * 0.24, 62);

    const waveTimers = [
        setTimeout(() => {
            spawnFirework(canvas.width * 0.22, canvas.height * 0.28, 56);
            spawnFirework(canvas.width * 0.78, canvas.height * 0.26, 56);
            spawnTopShower(55);
        }, 1250),
        setTimeout(() => {
            spawnCannons(65);
            spawnFirework(canvas.width * 0.5, canvas.height * 0.2, 68);
        }, 2600),
        setTimeout(() => {
            spawnFirework(canvas.width * 0.28, canvas.height * 0.22, 60);
            spawnFirework(canvas.width * 0.72, canvas.height * 0.24, 60);
            spawnCannons(55);
            spawnTopShower(65);
        }, 4100),
        setTimeout(() => {
            spawnFirework(canvas.width * 0.5, canvas.height * 0.25, 70);
            spawnTopShower(45);
        }, 5700),
    ];

    let stopped = false;
    let rafId = null;
    const start = performance.now();
    const duration = 9000;

    function drawStar(c, r) {
        c.beginPath();
        for (let i = 0; i < 4; i++) {
            const a = (i * Math.PI) / 2;
            c.lineTo(Math.cos(a) * r, Math.sin(a) * r);
            c.lineTo(Math.cos(a + Math.PI / 4) * (r * 0.36), Math.sin(a + Math.PI / 4) * (r * 0.36));
        }
        c.closePath();
        c.fill();
    }

    function frame(now) {
        if (stopped) return;
        const elapsed = now - start;
        ctx.clearRect(0, 0, canvas.width, canvas.height);

        const fadeStart = duration - 1400;
        const globalAlpha = elapsed > fadeStart ? Math.max(0, 1 - (elapsed - fadeStart) / 1400) : 1;

        for (let i = particles.length - 1; i >= 0; i--) {
            const p = particles[i];
            p.x += p.vx;
            p.y += p.vy;
            p.vy += p.gravity;
            p.vx *= p.drag;
            p.vy *= p.drag;
            p.rotation += p.vRot;
            p.tilt += p.vTilt;
            p.alpha -= p.decay;

            if (p.alpha <= 0 || p.y > canvas.height + 60) {
                particles.splice(i, 1);
                continue;
            }

            ctx.save();
            ctx.globalAlpha = Math.max(0, Math.min(1, p.alpha * globalAlpha));
            ctx.translate(p.x, p.y);
            ctx.rotate(p.rotation);
            ctx.fillStyle = p.color;
            if (p.glow) {
                ctx.shadowColor = p.color;
                ctx.shadowBlur = 12;
            }
            if (p.shape === 'circle') {
                ctx.beginPath();
                ctx.arc(0, 0, p.size * 0.45, 0, Math.PI * 2);
                ctx.fill();
            } else if (p.shape === 'star') {
                drawStar(ctx, p.size * 0.85);
            } else {
                const scaleY = Math.cos(p.tilt);
                ctx.scale(1, Math.abs(scaleY) < 0.2 ? 0.2 : scaleY);
                ctx.fillRect(-p.size / 2, -p.size / 3, p.size, p.size * 0.62);
            }
            ctx.restore();
        }

        if (elapsed < duration) {
            rafId = requestAnimationFrame(frame);
        } else {
            window.removeEventListener('resize', resize);
            if (canvas.parentNode) canvas.remove();
        }
    }

    rafId = requestAnimationFrame(frame);

    const cleanup = () => {
        if (stopped) return;
        stopped = true;
        waveTimers.forEach((t) => clearTimeout(t));
        if (rafId) cancelAnimationFrame(rafId);
        window.removeEventListener('resize', resize);
        if (canvas.parentNode) canvas.remove();
        if (overlay.parentNode) overlay.remove();
        syncFxScrollLock();
    };

    overlay._bycCleanup = cleanup;
    overlay.addEventListener('click', (e) => {
        if (e.target === overlay || e.target.closest('[data-fx-close]')) {
            cleanup();
        }
    });
}

export function showScreenCrack(game = 'werewolf', title = 'Defeat', subtitle = 'Better luck in the next match.') {
    const existing = document.querySelector('.byc-fx-crack-overlay');
    if (existing) existing.remove();

    const overlay = document.createElement('div');
    overlay.className = `byc-fx-crack-overlay is-${game}`;
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');

    overlay.innerHTML = `
        <svg class="byc-fx-crack-svg" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true">
            <path class="byc-fx-crack-path" stroke-width="3.2" d="M 500 460 L 420 350 L 310 290 L 180 120 M 500 460 L 580 320 L 720 210 L 890 80 M 500 460 L 640 500 L 810 560 L 980 640 M 500 460 L 470 620 L 390 790 L 290 980 M 500 460 L 350 490 L 190 540 L 20 620" />
            <path class="byc-fx-crack-path byc-fx-crack-path--secondary" stroke-width="1.8" d="M 420 350 L 490 240 L 520 60 M 580 320 L 660 360 L 830 340 M 640 500 L 690 650 L 780 920 M 470 620 L 560 720 L 620 960 M 350 490 L 260 660 L 120 880 M 310 290 L 140 310 L 10 260" />
            <path class="byc-fx-crack-path byc-fx-crack-path--secondary" stroke-width="1.4" d="M 465 415 L 540 390 L 570 480 L 485 535 L 425 475 Z" />
        </svg>
        <div class="byc-fx-crack-card">
            <span class="byc-fx-outcome-eyebrow">DEFEAT</span>
            <h2 class="byc-fx-outcome-title">${escapeHtml(title)}</h2>
            <p class="byc-fx-outcome-sub">${escapeHtml(subtitle)}</p>
            <button type="button" class="byc-fx-dismiss-btn" data-fx-close>View Match Summary</button>
        </div>
    `;

    const close = () => {
        overlay.remove();
        syncFxScrollLock();
    };
    overlay.addEventListener('click', (e) => {
        if (e.target === overlay || e.target.closest('[data-fx-close]')) {
            close();
        }
    });

    document.body.appendChild(overlay);
    syncFxScrollLock();
}

export function showEliminationBanner({ game = 'werewolf', kind = 'werewolf_kill', badge = '', headline = '', caption = '', duration = 10000, onClose = null }) {
    const existing = document.querySelector('.byc-fx-elim-backdrop');
    if (existing) {
        if (typeof existing._bycCleanup === 'function') existing._bycCleanup();
        existing.remove();
    }

    let cardClass = 'byc-fx-elim-card--werewolf-kill';
    let visualHtml = '';

    if (kind === 'werewolf_kill') {
        cardClass = 'byc-fx-elim-card--werewolf-kill';
        visualHtml = `
            <svg viewBox="0 0 130 105" width="126" height="102" aria-hidden="true">
                <path class="byc-fx-claw-line" d="M 92 12 C 66 32, 44 54, 20 84" />
                <path class="byc-fx-claw-line" d="M 106 20 C 78 42, 54 64, 30 92" />
                <path class="byc-fx-claw-line" d="M 116 32 C 88 54, 66 74, 44 98" />
                <path class="byc-fx-claw-line" d="M 122 46 C 98 66, 78 82, 60 100" />
            </svg>
        `;
    } else if (kind === 'werewolf_hunter') {
        cardClass = 'byc-fx-elim-card--werewolf-hunter';
        visualHtml = `
            <svg viewBox="0 0 96 96" width="84" height="84" aria-hidden="true">
                <circle cx="48" cy="48" r="32" fill="none" stroke="#fb923c" stroke-width="3.5" stroke-dasharray="12 6" />
                <circle cx="48" cy="48" r="14" fill="rgba(239,68,68,0.22)" stroke="#f87171" stroke-width="3" />
                <line x1="48" y1="6" x2="48" y2="28" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
                <line x1="48" y1="68" x2="48" y2="90" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
                <line x1="6" y1="48" x2="28" y2="48" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
                <line x1="68" y1="48" x2="90" y2="48" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
            </svg>
        `;
    } else if (kind === 'werewolf_poison') {
        cardClass = 'byc-fx-elim-card--werewolf-poison';
        visualHtml = `
            <svg viewBox="0 0 96 96" width="82" height="82" aria-hidden="true">
                <rect x="40" y="10" width="16" height="9" rx="3" fill="#a855f7" />
                <path d="M 41 19 L 41 33 L 22 62 C 18 69 23 82 33 82 L 63 82 C 73 82 78 69 74 62 L 55 33 L 55 19 Z" fill="rgba(126,34,206,0.38)" stroke="#d8b4fe" stroke-width="3" stroke-linejoin="round" />
                <path d="M 27 58 Q 40 53 48 58 T 69 58 L 72 64 C 75 70 71 78 63 78 L 33 78 C 25 78 21 70 24 64 Z" fill="#a855f7" />
                <circle cx="48" cy="67" r="6" fill="#a3e635" />
            </svg>
        `;
    } else if (kind === 'werewolf_lovers') {
        cardClass = 'byc-fx-elim-card--werewolf-lovers';
        visualHtml = `
            <svg viewBox="0 0 96 96" width="80" height="80" aria-hidden="true">
                <path d="M 48 80 C 48 80 16 58 16 36 C 16 24 26 16 36 16 C 42 16 46 20 48 25 C 50 20 54 16 60 16 C 70 16 80 24 80 36 C 80 58 48 80 48 80 Z" fill="rgba(244,63,94,0.35)" stroke="#fda4af" stroke-width="3.5" />
                <path d="M 48 25 L 43 42 L 53 54 L 46 72" fill="none" stroke="#fff1f2" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        `;
    } else if (kind === 'werewolf_safe') {
        cardClass = 'byc-fx-elim-card--werewolf-safe';
        visualHtml = `
            <svg viewBox="0 0 80 80" width="76" height="76" aria-hidden="true">
                <path d="M40 8 L66 18 V38 C66 55 54 67 40 73 C26 67 14 55 14 38 V18 Z" fill="rgba(52,211,153,0.22)" stroke="#6ee7b7" stroke-width="3.5" stroke-linejoin="round"/>
                <path d="M29 41 L37 49 L53 31" fill="none" stroke="#a7f3d0" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        `;
    } else if (kind === 'werewolf_vote') {
        cardClass = 'byc-fx-elim-card--werewolf-vote';
        visualHtml = `<span class="byc-fx-stamp">ELIMINATED</span>`;
    } else {
        cardClass = 'byc-fx-elim-card--undercover';
        visualHtml = `<span class="byc-fx-stamp">ELIMINATED</span>`;
    }

    const backdrop = document.createElement('div');
    backdrop.className = 'byc-fx-elim-backdrop';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');

    backdrop.innerHTML = `
        <div class="byc-fx-elim-card ${cardClass}">
            <div class="byc-fx-elim-visual">${visualHtml}</div>
            ${badge ? `<span class="byc-fx-elim-badge">${escapeHtml(badge)}</span>` : ''}
            <h2 class="byc-fx-elim-headline">${escapeHtml(headline)}</h2>
            <p class="byc-fx-elim-caption">${escapeHtml(caption)}</p>
            <button type="button" class="byc-fx-dismiss-btn" data-fx-close>Continue</button>
        </div>
    `;

    let closed = false;
    const autoTimer = setTimeout(() => {
        close();
    }, duration);

    const close = () => {
        if (closed) return;
        closed = true;
        clearTimeout(autoTimer);
        if (backdrop.parentNode) backdrop.remove();
        if (typeof onClose === 'function') {
            onClose();
        }
    };

    backdrop._bycCleanup = () => {
        closed = true;
        clearTimeout(autoTimer);
    };

    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop || e.target.closest('[data-fx-close]')) {
            close();
        }
    });

    document.body.appendChild(backdrop);
}

/* ============================================================
   FULL-SCREEN 3D ROLE & ELIMINATION ANIMATIONS (NO POPUP CARD)
   Visual animation sits prominently in upper-center;
   Text + Continue button sit cleanly underneath.
   ============================================================ */

function buildFullScreenVisual(kind) {
    if (kind === 'werewolf_kill') {
        // 4 curved dynamic claw slashes carving top-right -> bottom-left with energy tips
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--claw">
                <div class="byc-fx-impact-flash byc-fx-impact-flash--red"></div>
                <svg class="byc-fx-claw-svg" viewBox="0 0 420 320" aria-hidden="true">
                    <defs>
                        <filter id="wwClawGlow" x="-30%" y="-30%" width="160%" height="160%">
                            <feGaussianBlur stdDeviation="6" result="blur" />
                            <feMerge>
                                <feMergeNode in="blur" />
                                <feMergeNode in="SourceGraphic" />
                            </feMerge>
                        </filter>
                        <linearGradient id="wwClawGrad" x1="100%" y1="0%" x2="0%" y2="100%">
                            <stop offset="0%" stop-color="#fff1f2" />
                            <stop offset="28%" stop-color="#ff4d4f" />
                            <stop offset="72%" stop-color="#dc2626" />
                            <stop offset="100%" stop-color="#7f1d1d" />
                        </linearGradient>
                    </defs>
                    <g class="byc-fx-claw-group" filter="url(#wwClawGlow)">
                        <!-- Slash 1 -->
                        <g class="byc-fx-slash-track byc-fx-slash-1">
                            <path class="byc-fx-slash-aura" d="M 278 24 Q 180 78 62 184" />
                            <path class="byc-fx-slash-body" stroke="url(#wwClawGrad)" d="M 278 24 Q 180 78 62 184" />
                            <path class="byc-fx-slash-core" d="M 276 26 Q 180 78 66 180" />
                            <circle class="byc-fx-slash-spark" r="9" cx="0" cy="0" />
                        </g>
                        <!-- Slash 2 -->
                        <g class="byc-fx-slash-track byc-fx-slash-2">
                            <path class="byc-fx-slash-aura" d="M 326 42 Q 214 110 86 232" />
                            <path class="byc-fx-slash-body" stroke="url(#wwClawGrad)" d="M 326 42 Q 214 110 86 232" />
                            <path class="byc-fx-slash-core" d="M 324 44 Q 214 110 90 228" />
                            <circle class="byc-fx-slash-spark" r="10" cx="0" cy="0" />
                        </g>
                        <!-- Slash 3 -->
                        <g class="byc-fx-slash-track byc-fx-slash-3">
                            <path class="byc-fx-slash-aura" d="M 362 78 Q 248 148 124 268" />
                            <path class="byc-fx-slash-body" stroke="url(#wwClawGrad)" d="M 362 78 Q 248 148 124 268" />
                            <path class="byc-fx-slash-core" d="M 360 80 Q 248 148 128 264" />
                            <circle class="byc-fx-slash-spark" r="10" cx="0" cy="0" />
                        </g>
                        <!-- Slash 4 -->
                        <g class="byc-fx-slash-track byc-fx-slash-4">
                            <path class="byc-fx-slash-aura" d="M 382 126 Q 282 190 174 294" />
                            <path class="byc-fx-slash-body" stroke="url(#wwClawGrad)" d="M 382 126 Q 282 190 174 294" />
                            <path class="byc-fx-slash-core" d="M 380 128 Q 282 190 178 290" />
                            <circle class="byc-fx-slash-spark" r="8" cx="0" cy="0" />
                        </g>
                    </g>
                </svg>
            </div>
        `;
    }

    if (kind === 'day_vote') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--vote">
                <div class="byc-fx-impact-flash byc-fx-impact-flash--amber"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--1"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--2"></div>
                <div class="byc-fx-vote-seal">
                    <svg class="byc-fx-vote-gavel-svg" viewBox="0 0 220 180" aria-hidden="true">
                        <defs>
                            <linearGradient id="wwGoldGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#fef3c7" />
                                <stop offset="45%" stop-color="#f59e0b" />
                                <stop offset="100%" stop-color="#b45309" />
                            </linearGradient>
                        </defs>
                        <!-- Gavel swinging in 3D -->
                        <g class="byc-fx-gavel-arm">
                            <rect x="92" y="24" width="66" height="32" rx="8" fill="url(#wwGoldGrad)" stroke="#fef3c7" stroke-width="2.5" transform="rotate(-32 125 40)" />
                            <rect x="84" y="34" width="14" height="38" rx="4" fill="#fde68a" transform="rotate(-32 91 53)" />
                            <rect x="150" y="16" width="14" height="38" rx="4" fill="#fde68a" transform="rotate(-32 157 35)" />
                            <rect x="116" y="48" width="14" height="84" rx="7" fill="url(#wwGoldGrad)" transform="rotate(-32 123 90)" />
                        </g>
                        <!-- Impact block -->
                        <rect x="44" y="138" width="132" height="18" rx="9" fill="rgba(245, 158, 11, 0.25)" stroke="#f59e0b" stroke-width="2.5" />
                    </svg>
                    <div class="byc-fx-vote-stamp-3d">EXILED</div>
                </div>
            </div>
        `;
    }

    if (kind === 'hunter_shot') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--hunter">
                <div class="byc-fx-impact-flash byc-fx-impact-flash--amber"></div>
                <svg class="byc-fx-hunter-svg" viewBox="0 0 320 320" aria-hidden="true">
                    <!-- Shatter cracks after shot -->
                    <g class="byc-fx-hunter-shatter">
                        <path d="M 160 160 L 82 64 M 160 160 L 250 74 M 160 160 L 284 186 M 160 160 L 222 278 M 160 160 L 76 254 M 160 160 L 34 152" />
                        <path class="byc-fx-hunter-shatter-sub" d="M 118 108 L 154 88 M 204 118 L 228 148 M 192 222 L 150 242 M 114 210 L 84 188" />
                    </g>
                    <!-- Spinning 3D Crosshair -->
                    <g class="byc-fx-reticle-outer">
                        <circle cx="160" cy="160" r="112" fill="none" stroke="rgba(251, 146, 60, 0.72)" stroke-width="3" stroke-dasharray="28 16" />
                        <circle cx="160" cy="160" r="82" fill="none" stroke="rgba(248, 113, 113, 0.85)" stroke-width="2.5" />
                    </g>
                    <g class="byc-fx-reticle-inner">
                        <line x1="160" y1="22" x2="160" y2="96" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
                        <line x1="160" y1="224" x2="160" y2="298" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
                        <line x1="22" y1="160" x2="96" y2="160" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
                        <line x1="224" y1="160" x2="298" y2="160" stroke="#fed7aa" stroke-width="3.5" stroke-linecap="round" />
                        <circle cx="160" cy="160" r="14" fill="none" stroke="#ef4444" stroke-width="3" />
                    </g>
                    <!-- Muzzle flash / bullet impact core -->
                    <circle class="byc-fx-bullet-flash" cx="160" cy="160" r="24" />
                    <circle class="byc-fx-bullet-hole" cx="160" cy="160" r="8" />
                </svg>
            </div>
        `;
    }

    if (kind === 'witch_poison') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--poison">
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--poison-1"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--poison-2"></div>
                <div class="byc-fx-potion-rig">
                    <svg class="byc-fx-potion-svg" viewBox="0 0 240 240" aria-hidden="true">
                        <defs>
                            <radialGradient id="wwPoisonLiquid" cx="50%" cy="60%" r="55%">
                                <stop offset="0%" stop-color="#c084fc" />
                                <stop offset="55%" stop-color="#7e22ce" />
                                <stop offset="100%" stop-color="#3b0764" />
                            </radialGradient>
                        </defs>
                        <!-- Cork & neck -->
                        <rect x="104" y="26" width="32" height="18" rx="4" fill="#a855f7" />
                        <rect x="98" y="42" width="44" height="14" rx="6" fill="rgba(233, 213, 255, 0.35)" stroke="#d8b4fe" stroke-width="2.5" />
                        <!-- Flask body -->
                        <path d="M 104 56 L 104 86 L 56 154 C 46 168 56 196 78 196 L 162 196 C 184 196 194 168 184 154 L 136 86 L 136 56 Z" fill="rgba(24, 10, 42, 0.65)" stroke="#d8b4fe" stroke-width="3.5" stroke-linejoin="round" />
                        <!-- Bubbling poison liquid -->
                        <path class="byc-fx-liquid-wave" d="M 68 144 Q 96 132 120 144 T 172 144 L 180 158 C 188 170 179 190 162 190 L 78 190 C 61 190 52 170 60 158 Z" fill="url(#wwPoisonLiquid)" />
                        <!-- Skull emblem -->
                        <circle cx="120" cy="162" r="14" fill="rgba(163, 230, 53, 0.9)" />
                        <circle cx="115" cy="160" r="3" fill="#2e1065" />
                        <circle cx="125" cy="160" r="3" fill="#2e1065" />
                        <rect x="115" y="172" width="10" height="6" rx="2" fill="rgba(163, 230, 53, 0.9)" />
                        <!-- Rising toxic bubbles -->
                        <circle class="byc-fx-bubble byc-fx-bubble-1" cx="96" cy="134" r="6" fill="#a3e635" />
                        <circle class="byc-fx-bubble byc-fx-bubble-2" cx="126" cy="126" r="8" fill="#c084fc" />
                        <circle class="byc-fx-bubble byc-fx-bubble-3" cx="144" cy="138" r="5" fill="#a3e635" />
                    </svg>
                </div>
            </div>
        `;
    }

    if (kind === 'witch_heal') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--heal">
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--heal-1"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--heal-2"></div>
                <div class="byc-fx-potion-rig byc-fx-potion-rig--heal">
                    <svg class="byc-fx-potion-svg" viewBox="0 0 240 240" aria-hidden="true">
                        <defs>
                            <radialGradient id="wwHealLiquid" cx="50%" cy="55%" r="55%">
                                <stop offset="0%" stop-color="#fef08a" />
                                <stop offset="48%" stop-color="#34d399" />
                                <stop offset="100%" stop-color="#059669" />
                            </radialGradient>
                        </defs>
                        <!-- Radiant halo -->
                        <circle class="byc-fx-heal-halo" cx="120" cy="136" r="78" fill="none" stroke="rgba(110, 231, 183, 0.55)" stroke-width="2.5" stroke-dasharray="10 10" />
                        <!-- Vial -->
                        <rect x="104" y="28" width="32" height="16" rx="4" fill="#fbbf24" />
                        <rect x="98" y="42" width="44" height="14" rx="6" fill="rgba(209, 250, 229, 0.35)" stroke="#a7f3d0" stroke-width="2.5" />
                        <path d="M 104 56 L 104 82 C 72 92 56 120 56 146 C 56 178 84 198 120 198 C 156 198 184 178 184 146 C 184 120 168 92 136 82 L 136 56 Z" fill="rgba(6, 40, 28, 0.55)" stroke="#a7f3d0" stroke-width="3.5" />
                        <path class="byc-fx-liquid-wave" d="M 64 138 Q 92 128 120 138 T 176 138 C 178 168 154 190 120 190 C 86 190 62 168 64 138 Z" fill="url(#wwHealLiquid)" />
                        <!-- Glowing cross / sparkle -->
                        <path d="M 120 144 L 120 174 M 105 159 L 135 159" stroke="#ffffff" stroke-width="6" stroke-linecap="round" />
                        <circle class="byc-fx-bubble byc-fx-bubble-1" cx="98" cy="126" r="5" fill="#fef08a" />
                        <circle class="byc-fx-bubble byc-fx-bubble-2" cx="136" cy="118" r="7" fill="#a7f3d0" />
                    </svg>
                </div>
            </div>
        `;
    }

    if (kind === 'alpha_convert') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--alpha">
                <div class="byc-fx-impact-flash byc-fx-impact-flash--red"></div>
                <div class="byc-fx-blood-moon"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--alpha"></div>
                <svg class="byc-fx-alpha-svg" viewBox="0 0 340 220" aria-hidden="true">
                    <defs>
                        <filter id="wwWolfEyeGlow" x="-40%" y="-40%" width="180%" height="180%">
                            <feGaussianBlur stdDeviation="7" result="b" />
                            <feMerge>
                                <feMergeNode in="b" />
                                <feMergeNode in="SourceGraphic" />
                            </feMerge>
                        </filter>
                    </defs>
                    <!-- Wolf silhouette crest -->
                    <path class="byc-fx-wolf-crest" d="M 88 136 L 74 52 L 124 88 L 170 72 L 216 88 L 266 52 L 252 136 L 170 198 Z" fill="rgba(18, 6, 10, 0.72)" stroke="rgba(248, 113, 113, 0.55)" stroke-width="2.5" stroke-linejoin="round" />
                    <!-- Glowing Werewolf Eyes snapping open -->
                    <g class="byc-fx-wolf-eyes" filter="url(#wwWolfEyeGlow)">
                        <path class="byc-fx-wolf-eye" d="M 102 114 Q 128 96 150 120 Q 126 130 102 114 Z" fill="#facc15" />
                        <path class="byc-fx-wolf-eye" d="M 238 114 Q 212 96 190 120 Q 214 130 238 114 Z" fill="#facc15" />
                        <ellipse cx="128" cy="115" rx="3.5" ry="9" fill="#7f1d1d" />
                        <ellipse cx="212" cy="115" rx="3.5" ry="9" fill="#7f1d1d" />
                    </g>
                </svg>
            </div>
        `;
    }

    if (kind === 'cupid_lovers') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--cupid">
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--cupid"></div>
                <svg class="byc-fx-cupid-svg" viewBox="0 0 360 240" aria-hidden="true">
                    <defs>
                        <linearGradient id="wwHeartGrad1" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#fda4af" />
                            <stop offset="55%" stop-color="#f43f5e" />
                            <stop offset="100%" stop-color="#be123c" />
                        </linearGradient>
                        <linearGradient id="wwHeartGrad2" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#fde68a" />
                            <stop offset="55%" stop-color="#fb7185" />
                            <stop offset="100%" stop-color="#e11d48" />
                        </linearGradient>
                        <filter id="wwLoveGlow" x="-30%" y="-30%" width="160%" height="160%">
                            <feGaussianBlur stdDeviation="6" result="b" />
                            <feMerge>
                                <feMergeNode in="b" />
                                <feMergeNode in="SourceGraphic" />
                            </feMerge>
                        </filter>
                    </defs>
                    <!-- Twin Hearts -->
                    <g filter="url(#wwLoveGlow)">
                        <path class="byc-fx-heart byc-fx-heart--left" fill="url(#wwHeartGrad1)" d="M 136 168 C 136 168 82 132 82 94 C 82 72 100 58 118 58 C 128 58 134 64 136 72 C 138 64 144 58 154 58 C 172 58 190 72 190 94 C 190 132 136 168 136 168 Z" />
                        <path class="byc-fx-heart byc-fx-heart--right" fill="url(#wwHeartGrad2)" d="M 224 182 C 224 182 170 146 170 108 C 170 86 188 72 206 72 C 216 72 222 78 224 86 C 226 78 232 72 242 72 C 260 72 278 86 278 108 C 278 146 224 182 224 182 Z" />
                    </g>
                    <!-- Cupid's Golden Arrow streaking through both hearts -->
                    <g class="byc-fx-cupid-arrow">
                        <line x1="36" y1="196" x2="322" y2="48" stroke="#fef08a" stroke-width="5" stroke-linecap="round" />
                        <polygon points="334,42 308,42 320,64" fill="#fde047" />
                        <path d="M 48 190 L 30 184 M 58 184 L 40 178 M 48 190 L 42 208 M 58 184 L 52 202" stroke="#fda4af" stroke-width="3.5" stroke-linecap="round" />
                    </g>
                </svg>
            </div>
        `;
    }

    if (kind === 'mayor_reveal') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--mayor">
                <div class="byc-fx-impact-flash byc-fx-impact-flash--amber"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--mayor-1"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--mayor-2"></div>
                <div class="byc-fx-mayor-crest-rig">
                    <svg class="byc-fx-mayor-svg" viewBox="0 0 260 220" aria-hidden="true">
                        <defs>
                            <linearGradient id="wwMayorGold" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#fef9c3" />
                                <stop offset="45%" stop-color="#facc15" />
                                <stop offset="100%" stop-color="#b45309" />
                            </linearGradient>
                            <filter id="wwMayorGlow" x="-30%" y="-30%" width="160%" height="160%">
                                <feGaussianBlur stdDeviation="5" result="b" />
                                <feMerge>
                                    <feMergeNode in="b" />
                                    <feMergeNode in="SourceGraphic" />
                                </feMerge>
                            </filter>
                        </defs>
                        <g filter="url(#wwMayorGlow)">
                            <!-- Royal Seal Ribbon -->
                            <path d="M 96 146 L 80 202 L 106 188 L 122 204 L 126 150 Z" fill="#991b1b" stroke="#fde047" stroke-width="2" />
                            <path d="M 164 146 L 180 202 L 154 188 L 138 204 L 134 150 Z" fill="#991b1b" stroke="#fde047" stroke-width="2" />
                            <!-- Royal Medallion -->
                            <circle cx="130" cy="108" r="64" fill="rgba(34, 24, 10, 0.88)" stroke="url(#wwMayorGold)" stroke-width="6" />
                            <circle cx="130" cy="108" r="52" fill="none" stroke="rgba(254, 240, 138, 0.65)" stroke-width="2" stroke-dasharray="6 5" />
                            <!-- Crown inside medallion -->
                            <path d="M 96 122 L 88 86 L 112 102 L 130 74 L 148 102 L 172 86 L 164 122 Z" fill="url(#wwMayorGold)" stroke="#fef9c3" stroke-width="2.5" stroke-linejoin="round" />
                            <rect x="96" y="124" width="68" height="10" rx="4" fill="url(#wwMayorGold)" />
                            <text x="130" y="152" text-anchor="middle" fill="#fef08a" font-family="Manrope, sans-serif" font-weight="900" font-size="14" letter-spacing="2">4 VOTES</text>
                        </g>
                    </svg>
                </div>
            </div>
        `;
    }

    if (kind === 'undercover_eliminated') {
        return `
            <div class="byc-fx-3d-scene byc-fx-scene--undercover">
                <div class="byc-fx-impact-flash byc-fx-impact-flash--amber"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--uc-1"></div>
                <div class="byc-fx-3d-floor-ring byc-fx-floor-ring--uc-2"></div>
                <div class="byc-fx-uc-dossier-rig">
                    <svg class="byc-fx-uc-svg" viewBox="0 0 260 220" aria-hidden="true">
                        <defs>
                            <linearGradient id="ucGoldGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#f3d79e" />
                                <stop offset="50%" stop-color="#d7ad66" />
                                <stop offset="100%" stop-color="#9a7230" />
                            </linearGradient>
                            <linearGradient id="ucCardBg" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#1b2c47" />
                                <stop offset="100%" stop-color="#0d1626" />
                            </linearGradient>
                        </defs>
                        <!-- Classified Spy Dossier Card -->
                        <rect x="44" y="24" width="172" height="154" rx="16" fill="url(#ucCardBg)" stroke="url(#ucGoldGrad)" stroke-width="3.5" />
                        <line x1="68" y1="54" x2="192" y2="54" stroke="rgba(215, 173, 102, 0.35)" stroke-width="2" />
                        <!-- Spy silhouette icon -->
                        <circle cx="130" cy="86" r="18" fill="rgba(57, 124, 120, 0.35)" stroke="#7cc7c2" stroke-width="2.5" />
                        <path d="M 96 138 C 96 116 112 108 130 108 C 148 108 164 116 164 138" fill="rgba(57, 124, 120, 0.25)" stroke="#7cc7c2" stroke-width="2.5" stroke-linecap="round" />
                        <!-- Scan sweep line -->
                        <line class="byc-fx-uc-scanline" x1="52" y1="60" x2="208" y2="60" stroke="#5eead4" stroke-width="3" />
                    </svg>
                    <div class="byc-fx-uc-stamp-3d">EXPOSED</div>
                </div>
            </div>
        `;
    }

    // lovers_chain (Heartbreak shatter)
    return `
        <div class="byc-fx-3d-scene byc-fx-scene--heartbreak">
            <svg class="byc-fx-cupid-svg" viewBox="0 0 280 240" aria-hidden="true">
                <g class="byc-fx-heart-half byc-fx-heart-half--left">
                    <path fill="#e11d48" d="M 140 198 C 140 198 62 146 62 94 C 62 64 86 44 112 44 C 126 44 136 52 140 62 L 130 92 L 146 122 L 132 156 Z" />
                </g>
                <g class="byc-fx-heart-half byc-fx-heart-half--right">
                    <path fill="#be123c" d="M 140 198 L 132 156 L 146 122 L 130 92 L 140 62 C 144 52 154 44 168 44 C 194 44 218 64 218 94 C 218 146 140 198 140 198 Z" />
                </g>
            </svg>
        </div>
    `;
}

function startStageParticles(canvas, kind) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return () => {};

    const resize = () => {
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
    };
    resize();
    window.addEventListener('resize', resize);

    const cx = () => canvas.width * 0.5;
    const cy = () => canvas.height * 0.38;
    const particles = [];

    const config = {
        werewolf_kill: { colors: ['#ff4d4f', '#ff9e80', '#fff1f2', '#dc2626'], count: 78, mode: 'slash' },
        day_vote: { colors: ['#fbbf24', '#f59e0b', '#fef3c7', '#ef4444'], count: 65, mode: 'burst' },
        hunter_shot: { colors: ['#fed7aa', '#fb923c', '#ef4444', '#ffffff'], count: 75, mode: 'burst' },
        witch_poison: { colors: ['#a855f7', '#c084fc', '#a3e635', '#4c1d95'], count: 58, mode: 'rise' },
        witch_heal: { colors: ['#34d399', '#a7f3d0', '#fef08a', '#ffffff'], count: 62, mode: 'rise' },
        alpha_convert: { colors: ['#ef4444', '#facc15', '#991b1b', '#fca5a5'], count: 66, mode: 'orbit' },
        cupid_lovers: { colors: ['#fda4af', '#fb7185', '#fde047', '#ffffff'], count: 55, mode: 'rise' },
        mayor_reveal: { colors: ['#facc15', '#fef08a', '#bad259', '#ffffff'], count: 70, mode: 'burst' },
        undercover_eliminated: { colors: ['#d7ad66', '#397c78', '#f3d79e', '#f87171'], count: 70, mode: 'burst' },
        lovers_chain: { colors: ['#f43f5e', '#be123c', '#fda4af', '#881337'], count: 50, mode: 'burst' },
    }[kind] || { colors: ['#ef4444', '#ffffff'], count: 50, mode: 'burst' };

    for (let i = 0; i < config.count; i++) {
        const angle = Math.random() * Math.PI * 2;
        const speed = 1.6 + Math.random() * 5.8;
        if (config.mode === 'slash') {
            const lane = i % 4;
            const t = Math.random();
            const startX = cx() + 140 - t * 280 + (lane - 1.5) * 28;
            const startY = cy() - 105 + t * 210 + (lane - 1.5) * 24;
            particles.push({
                x: startX,
                y: startY,
                vx: -2.2 - Math.random() * 3.8 + (Math.random() - 0.5) * 2.2,
                vy: 1.6 + Math.random() * 3.4 + (Math.random() - 0.5) * 2.2,
                size: 2 + Math.random() * 4.5,
                color: config.colors[i % config.colors.length],
                alpha: 0.95,
                decay: 0.008 + Math.random() * 0.012,
                delay: lane * 85 + t * 220,
            });
        } else if (config.mode === 'rise') {
            particles.push({
                x: cx() + (Math.random() - 0.5) * Math.min(canvas.width * 0.65, 420),
                y: cy() + 90 + Math.random() * 140,
                vx: (Math.random() - 0.5) * 1.1,
                vy: -(1.2 + Math.random() * 2.6),
                size: 3 + Math.random() * 6,
                color: config.colors[i % config.colors.length],
                alpha: 0.85,
                decay: 0.004 + Math.random() * 0.006,
                delay: Math.random() * 700,
                loop: true,
            });
        } else if (config.mode === 'orbit') {
            particles.push({
                angle,
                radius: 40 + Math.random() * 165,
                vAngle: (0.014 + Math.random() * 0.025) * (i % 2 === 0 ? 1 : -1),
                size: 2.5 + Math.random() * 4.5,
                color: config.colors[i % config.colors.length],
                alpha: 0.85,
                orbit: true,
            });
        } else {
            particles.push({
                x: cx(),
                y: cy(),
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed,
                size: 2.5 + Math.random() * 5,
                color: config.colors[i % config.colors.length],
                alpha: 1,
                decay: 0.009 + Math.random() * 0.011,
                delay: kind === 'hunter_shot' ? 380 : 220,
            });
        }
    }

    let rafId = null;
    let stopped = false;
    const start = performance.now();

    function frame(now) {
        if (stopped) return;
        const elapsed = now - start;
        ctx.clearRect(0, 0, canvas.width, canvas.height);

        for (const p of particles) {
            if (p.delay && elapsed < p.delay) continue;

            if (p.orbit) {
                p.angle += p.vAngle;
                const px = cx() + Math.cos(p.angle) * p.radius;
                const py = cy() + Math.sin(p.angle) * (p.radius * 0.56);
                ctx.save();
                ctx.globalAlpha = 0.55 + Math.sin(elapsed * 0.004 + p.angle) * 0.35;
                ctx.fillStyle = p.color;
                ctx.shadowColor = p.color;
                ctx.shadowBlur = 10;
                ctx.beginPath();
                ctx.arc(px, py, p.size, 0, Math.PI * 2);
                ctx.fill();
                ctx.restore();
                continue;
            }

            p.x += p.vx;
            p.y += p.vy;
            if (config.mode === 'burst') {
                p.vx *= 0.97;
                p.vy *= 0.97;
            }
            p.alpha -= p.decay;

            if (p.alpha <= 0) {
                if (p.loop) {
                    p.x = cx() + (Math.random() - 0.5) * Math.min(canvas.width * 0.65, 420);
                    p.y = cy() + 110 + Math.random() * 80;
                    p.alpha = 0.85;
                } else {
                    continue;
                }
            }

            ctx.save();
            ctx.globalAlpha = Math.max(0, p.alpha);
            ctx.fillStyle = p.color;
            ctx.shadowColor = p.color;
            ctx.shadowBlur = 12;
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        rafId = requestAnimationFrame(frame);
    }

    rafId = requestAnimationFrame(frame);

    return () => {
        stopped = true;
        if (rafId) cancelAnimationFrame(rafId);
        window.removeEventListener('resize', resize);
    };
}

export function showFullScreenRoleEffect({
    kind = 'werewolf_kill',
    eyebrow = 'NIGHT ATTACK',
    headline = 'You Were Eliminated',
    caption = '',
    buttonLabel = 'Continue',
    duration = 10500,
    onClose = null,
} = {}) {
    const existing = document.querySelector('.byc-fx-stage');
    if (existing) {
        if (typeof existing._bycCleanup === 'function') existing._bycCleanup();
        existing.remove();
    }

    const overlay = document.createElement('div');
    overlay.className = `byc-fx-stage byc-fx-stage--${kind}`;
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');

    overlay.innerHTML = `
        <canvas class="byc-fx-stage-canvas" aria-hidden="true"></canvas>
        <div class="byc-fx-stage-inner">
            <div class="byc-fx-stage-visual">
                ${buildFullScreenVisual(kind)}
            </div>
            <div class="byc-fx-stage-copy">
                ${eyebrow ? `<span class="byc-fx-stage-eyebrow">${escapeHtml(eyebrow)}</span>` : ''}
                <h2 class="byc-fx-stage-title">${escapeHtml(headline)}</h2>
                ${caption ? `<p class="byc-fx-stage-caption">${escapeHtml(caption)}</p>` : ''}
                <button type="button" class="byc-fx-dismiss-btn byc-fx-stage-btn" data-fx-close>${escapeHtml(buttonLabel)}</button>
            </div>
        </div>
    `;

    const canvas = overlay.querySelector('.byc-fx-stage-canvas');
    const stopParticles = canvas ? startStageParticles(canvas, kind) : () => {};

    let closed = false;
    const close = () => {
        if (closed) return;
        closed = true;
        clearTimeout(autoTimer);
        stopParticles();
        overlay.classList.add('is-closing');
        setTimeout(() => {
            if (overlay.parentNode) overlay.remove();
            syncFxScrollLock();
            if (typeof onClose === 'function') {
                onClose();
            }
        }, 220);
    };

    const autoTimer = setTimeout(close, duration);
    overlay._bycCleanup = () => {
        closed = true;
        clearTimeout(autoTimer);
        stopParticles();
        syncFxScrollLock();
    };

    overlay.addEventListener('click', (e) => {
        if (e.target === overlay || e.target.closest('[data-fx-close]')) {
            close();
        }
    });

    document.body.appendChild(overlay);
    syncFxScrollLock();
}

export function showFullScreenWerewolfKill(
    headline = 'You Were Killed by the Werewolves',
    caption = 'The Werewolves claimed you during the night. You can still follow the match as a fallen villager.'
) {
    showFullScreenRoleEffect({
        kind: 'werewolf_kill',
        eyebrow: 'NIGHT ATTACK',
        headline,
        caption,
    });
}

export function registerGameEffects() {
    window.BYCGameEffects = {
        launchConfetti,
        showScreenCrack,
        showEliminationBanner,
        showFullScreenWerewolfKill,
        showFullScreenRoleEffect,
    };
}
