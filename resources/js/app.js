import './bootstrap';
import './components/dialog';
import { initModal, initHowToPlayTabs } from './components/modal';
import { initGuessMe } from './games/game-center/guess-me/guess-me';
import { initGrowth100 } from './games/game-center/byc-100/growth-100';
import { initResetGame } from './components/reset';
import { initHeroEnhancements } from './components/hero';
import { initScrollReveal } from './components/scroll-reveal';
import { initUserIdentity } from './components/user-identity';
import { initAdminShell } from './components/admin-shell';
import { initDatepickers } from './components/datepicker';
import { initAdminHomepage } from './components/admin-homepage';
import { initAdminGames } from './games/admin-games';
import { initMobileNav } from './components/mobile-nav';
import { initPasswordToggle } from './components/password-toggle';
import { initRootGrow } from './components/root-grow';
import { initThemedSelects } from './components/themed-select';
import { initAuthKeyboardShift } from './components/auth-keyboard';
import { registerImageCompressHelpers, initAutoFileCompression } from './components/image-compress';
import { initWerewolfRoleCards } from './games/game-center/werewolf/role-cards';
import { initWerewolfRoomConfigurator } from './games/game-center/werewolf/room-configurator';
import { initWerewolfGuestLobby } from './games/game-center/werewolf/guest-lobby';
import { initWerewolfRoleReveal } from './games/game-center/werewolf/role-reveal';
import { initWerewolfPlayStage } from './games/game-center/werewolf/play-stage';
import { registerGameEffects } from './games/game-effects';

registerImageCompressHelpers();
registerGameEffects();

document.addEventListener('DOMContentLoaded', () => {
    // Initialize auto-compression for standard multi/single photo upload forms (Activities, Cash Proof, etc.)
    initAutoFileCompression();

    // Initialize mobile keyboard card positioning on Member & Admin login pages
    initAuthKeyboardShift();

    // Initialize organic button root tendril animations
    initRootGrow();

    // Initialize global password visibility toggles
    initPasswordToggle();

    // Initialize BYC Growth themed custom select dropdowns
    initThemedSelects();

    // Initialize mobile navigation drawer
    initMobileNav();

    // Initialize universal enhanced datepickers
    initDatepickers();
    // Initialize How to Play modal & tabs
    initModal('btn-how-to-play', 'modal-how-to-play', 'btn-close-how-to-play');
    initHowToPlayTabs();

    const startBtn = document.getElementById('btn-start-playing');
    if (startBtn) {
        startBtn.addEventListener('click', () => {
            const modal = document.getElementById('modal-how-to-play');
            if (modal) {
                modal.style.display = 'none';
                document.body.style.overflow = '';
            }
        });
    }

    // Initialize interactive games and reset
    initGuessMe();
    initGrowth100();
    initResetGame();

    // Initialize hero smooth scroll & slideshow
    initHeroEnhancements();

    // Initialize smooth scroll reveal animations
    initScrollReveal();

    // Initialize global user identity dropdown and welcome toast
    initUserIdentity();

    // Initialize Admin Shell confirmation modal & controls
    initAdminShell();

    // Initialize Admin Homepage management
    initAdminHomepage();

    // Initialize Admin Games management
    initAdminGames();

    // Initialize Werewolf Character Role flip cards
    initWerewolfRoleCards();

    // Initialize Werewolf Custom Room configurator & Room Created copy action
    initWerewolfRoomConfigurator();

    // Initialize Werewolf Guest Join, Waiting Room, Heartbeat & Admin Lobby
    initWerewolfGuestLobby();

    // Initialize Werewolf Private Role Reveal & Confirmation
    initWerewolfRoleReveal();

    // Initialize Werewolf Automatic Moderator Play Stage
    initWerewolfPlayStage();
});
