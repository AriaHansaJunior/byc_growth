export function initWerewolfRoleCards() {
    const cards = document.querySelectorAll('.ww-flip-card');
    if (!cards.length) {
        return;
    }

    cards.forEach((card) => {
        const tabs = card.querySelectorAll('.ww-back-tab');
        const panels = card.querySelectorAll('[data-tab-panel]');

        tabs.forEach((tab) => {
            const activateTab = (e) => {
                e.stopPropagation();
                const target = tab.getAttribute('data-tab-target');

                tabs.forEach((t) => {
                    const active = t === tab;
                    t.classList.toggle('is-active', active);
                    t.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                panels.forEach((panel) => {
                    panel.hidden = panel.getAttribute('data-tab-panel') !== target;
                });
            };

            tab.addEventListener('click', activateTab);
            tab.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    activateTab(e);
                }
            });
        });

        const toggleFlip = () => {
            const isFlipped = card.classList.toggle('is-flipped');
            card.setAttribute('aria-pressed', isFlipped ? 'true' : 'false');
        };

        card.addEventListener('click', (e) => {
            if (e.target.closest('.ww-back-tab')) {
                return;
            }
            toggleFlip();
        });

        card.addEventListener('keydown', (e) => {
            if (e.target.closest('.ww-back-tab')) {
                return;
            }
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggleFlip();
            }
        });
    });
}
