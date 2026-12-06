/**
 * BYC GROWTH — Werewolf Interactive Character Flip Cards
 * Supports click/tap and accessible keyboard (Enter / Space) flipping.
 */
export function initWerewolfRoleCards() {
    const cards = document.querySelectorAll('.ww-flip-card');
    if (!cards.length) return;

    function toggleCard(card) {
        const isFlipped = card.classList.toggle('is-flipped');
        card.setAttribute('aria-pressed', isFlipped ? 'true' : 'false');
    }

    cards.forEach((card) => {
        if (card.dataset.wwFlipBound === 'true') return;
        card.dataset.wwFlipBound = 'true';

        card.addEventListener('click', (e) => {
            // Allow scrolling inside back-side details without accidental flip if text selected
            if (window.getSelection && window.getSelection().toString().length > 0) {
                return;
            }
            if (e.target.closest('a, button:not(.ww-flip-card)')) {
                return;
            }
            toggleCard(card);
        });

        card.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggleCard(card);
            }
        });
    });
}
