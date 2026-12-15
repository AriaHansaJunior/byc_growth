/* ============================================================
   BYC GROWTH — Shared Game Visual Effects
   - Confetti Celebration (Win)
   - Cracked Screen Overlay (Loss)
   - Elimination Spotlight Animations (Werewolf & Undercover)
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

export function launchConfetti(game = 'werewolf', title = 'Victory!', subtitle = '') {
    const colors = PALETTES[game] || PALETTES.werewolf;
    const canvas = document.createElement('canvas');
    canvas.className = 'byc-fx-canvas';
    document.body.appendChild(canvas);

    const ctx = canvas.getContext('2d');
    const resize = () => {
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
    };
    resize();
    window.addEventListener('resize', resize);

    const particles = [];
    const total = 150;
    for (let i = 0; i < total; i++) {
        const fromLeft = i % 3 === 0;
        const fromRight = i % 3 === 1;
        const x = fromLeft
            ? Math.random() * 60
            : fromRight
                ? canvas.width - Math.random() * 60
                : Math.random() * canvas.width;
        const y = fromLeft || fromRight
            ? canvas.height - Math.random() * 140
            : -20 - Math.random() * 160;
        const vx = fromLeft
            ? 4 + Math.random() * 7
            : fromRight
                ? -(4 + Math.random() * 7)
                : (Math.random() - 0.5) * 4;
        const vy = fromLeft || fromRight
            ? -(10 + Math.random() * 10)
            : 2 + Math.random() * 4;

        particles.push({
            x,
            y,
            vx,
            vy,
            size: 6 + Math.random() * 7,
            color: colors[i % colors.length],
            rotation: Math.random() * Math.PI * 2,
            vRot: (Math.random() - 0.5) * 0.22,
            shape: i % 4 === 0 ? 'circle' : 'rect',
            alpha: 1,
        });
    }

    let banner = null;
    if (title) {
        banner = document.createElement('div');
        banner.className = `byc-fx-win-banner is-${game}`;
        banner.innerHTML = `
            <span class="byc-fx-outcome-eyebrow">VICTORY</span>
            <h3 class="byc-fx-outcome-title" style="font-size: 22px; margin-bottom: 4px;">${escapeHtml(title)}</h3>
            ${subtitle ? `<p class="byc-fx-outcome-sub" style="margin-bottom: 0; font-size: 13.5px;">${escapeHtml(subtitle)}</p>` : ''}
        `;
        document.body.appendChild(banner);
        setTimeout(() => {
            if (banner && banner.parentNode) banner.remove();
        }, 5200);
    }

    const start = performance.now();
    const duration = 4800;

    function frame(now) {
        const elapsed = now - start;
        ctx.clearRect(0, 0, canvas.width, canvas.height);

        const fadeStart = duration - 1200;
        const globalAlpha = elapsed > fadeStart ? Math.max(0, 1 - (elapsed - fadeStart) / 1200) : 1;

        for (const p of particles) {
            p.x += p.vx;
            p.y += p.vy;
            p.vy += 0.26; // gravity
            p.vx *= 0.992;
            p.rotation += p.vRot;

            ctx.save();
            ctx.globalAlpha = globalAlpha;
            ctx.translate(p.x, p.y);
            ctx.rotate(p.rotation);
            ctx.fillStyle = p.color;
            if (p.shape === 'circle') {
                ctx.beginPath();
                ctx.arc(0, 0, p.size * 0.45, 0, Math.PI * 2);
                ctx.fill();
            } else {
                ctx.fillRect(-p.size / 2, -p.size / 3, p.size, p.size * 0.6);
            }
            ctx.restore();
        }

        if (elapsed < duration) {
            requestAnimationFrame(frame);
        } else {
            window.removeEventListener('resize', resize);
            canvas.remove();
        }
    }

    requestAnimationFrame(frame);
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

    const close = () => overlay.remove();
    overlay.addEventListener('click', (e) => {
        if (e.target === overlay || e.target.closest('[data-fx-close]')) {
            close();
        }
    });

    document.body.appendChild(overlay);
}

export function showEliminationBanner({ game = 'werewolf', kind = 'werewolf_kill', badge = '', headline = '', caption = '' }) {
    const existing = document.querySelector('.byc-fx-elim-backdrop');
    if (existing) existing.remove();

    let cardClass = 'byc-fx-elim-card--werewolf-kill';
    let visualHtml = '';

    if (kind === 'werewolf_kill') {
        cardClass = 'byc-fx-elim-card--werewolf-kill';
        visualHtml = `
            <svg viewBox="0 0 120 100" width="120" height="100" aria-hidden="true">
                <path class="byc-fx-claw-line" d="M 22 14 C 42 36, 56 58, 72 86" />
                <path class="byc-fx-claw-line" d="M 48 10 C 66 34, 80 56, 94 84" />
                <path class="byc-fx-claw-line" d="M 74 16 C 88 38, 98 58, 108 82" />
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

    let autoTimer = setTimeout(() => {
        if (backdrop.parentNode) backdrop.remove();
    }, 10000);

    const close = () => {
        clearTimeout(autoTimer);
        backdrop.remove();
    };

    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop || e.target.closest('[data-fx-close]')) {
            close();
        }
    });

    document.body.appendChild(backdrop);
}

export function showFullScreenWerewolfKill(headline = 'You Were Killed by the Werewolves', caption = 'The Werewolves claimed you during the night. You can still follow the match as a fallen villager.') {
    const existing = document.querySelector('.byc-fx-fullscreen-kill');
    if (existing) existing.remove();

    const overlay = document.createElement('div');
    overlay.className = 'byc-fx-fullscreen-kill';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');

    overlay.innerHTML = `
        <svg class="byc-fx-fullscreen-claw-svg" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true">
            <path class="byc-fx-fullscreen-claw" d="M 140 120 C 340 330, 520 560, 740 880" />
            <path class="byc-fx-fullscreen-claw" d="M 320 70 C 500 290, 680 530, 860 850" />
            <path class="byc-fx-fullscreen-claw" d="M 520 110 C 660 320, 790 520, 930 790" />
            <path class="byc-fx-crack-path byc-fx-crack-path--secondary" stroke-width="2" d="M 480 480 L 320 380 L 110 310 M 520 510 L 690 420 L 920 340 M 490 520 L 420 720 L 310 950 M 540 530 L 710 680 L 890 920" />
        </svg>
        <div class="byc-fx-crack-card" style="border-color: rgba(248, 113, 113, 0.78); background: rgba(22, 8, 10, 0.94);">
            <span class="byc-fx-outcome-eyebrow">NIGHT ATTACK</span>
            <h2 class="byc-fx-outcome-title">${escapeHtml(headline)}</h2>
            <p class="byc-fx-outcome-sub">${escapeHtml(caption)}</p>
            <button type="button" class="byc-fx-dismiss-btn" data-fx-close>Continue</button>
        </div>
    `;

    let autoTimer = setTimeout(() => {
        if (overlay.parentNode) overlay.remove();
    }, 10000);

    const close = () => {
        clearTimeout(autoTimer);
        overlay.remove();
    };

    overlay.addEventListener('click', (e) => {
        if (e.target === overlay || e.target.closest('[data-fx-close]')) {
            close();
        }
    });

    document.body.appendChild(overlay);
}

export function registerGameEffects() {
    window.BYCGameEffects = {
        launchConfetti,
        showScreenCrack,
        showEliminationBanner,
        showFullScreenWerewolfKill,
    };
}
