@switch($roleKey ?? '')
    @case('werewolf')
        {{-- Friendly Spooky Wolf --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#2b171b" stroke="#8a3843" stroke-width="2.5"/>
            <path d="M35 50 L28 24 L48 38 Z" fill="#5e5252" stroke="#f4efe2" stroke-width="2.4" stroke-linejoin="round"/>
            <path d="M85 50 L92 24 L72 38 Z" fill="#5e5252" stroke="#f4efe2" stroke-width="2.4" stroke-linejoin="round"/>
            <ellipse cx="60" cy="64" rx="28" ry="25" fill="#6f6363" stroke="#f4efe2" stroke-width="2.6"/>
            <path d="M42 66 Q60 56 78 66 Q76 86 60 88 Q44 86 42 66 Z" fill="#dcd4c6"/>
            <circle cx="48" cy="54" r="4.5" fill="#bad259"/>
            <circle cx="72" cy="54" r="4.5" fill="#bad259"/>
            <circle cx="49" cy="53" r="1.5" fill="#17201a"/>
            <circle cx="73" cy="53" r="1.5" fill="#17201a"/>
            <polygon points="60,64 54,70 66,70" fill="#2c1d18"/>
            <path d="M51 77 L54 82 L57 77 M63 77 L66 82 L69 77" stroke="#2c1d18" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        @break

    @case('villager')
        {{-- Village Character with Lantern --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#1b2c22" stroke="#bad259" stroke-width="2.5" stroke-opacity="0.55"/>
            <circle cx="48" cy="46" r="16" fill="#e8c8a2" stroke="#203029" stroke-width="2.4"/>
            <path d="M32 43 Q48 28 64 43" fill="#4f3b2c" stroke="#203029" stroke-width="2.4" stroke-linecap="round"/>
            <circle cx="43" cy="46" r="2.2" fill="#203029"/>
            <circle cx="53" cy="46" r="2.2" fill="#203029"/>
            <path d="M44 53 Q48 56 52 53" stroke="#203029" stroke-width="2.2" stroke-linecap="round"/>
            <path d="M28 88 Q32 66 48 66 Q64 66 68 88" fill="#284e3b" stroke="#f4efe2" stroke-width="2.4" stroke-linejoin="round"/>
            <line x1="79" y1="46" x2="79" y2="62" stroke="#f4efe2" stroke-width="2.4" stroke-linecap="round"/>
            <rect x="70" y="62" width="18" height="22" rx="5" fill="#e7bd52" stroke="#f4efe2" stroke-width="2.4"/>
            <circle cx="79" cy="73" r="4" fill="#fffef9"/>
        </svg>
        @break

    @case('seer')
        {{-- Mystical Crystal Ball & Eye --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#182a2c" stroke="#7fc8c8" stroke-width="2.5" stroke-opacity="0.6"/>
            <circle cx="60" cy="54" r="26" fill="#254c54" stroke="#d9f2f2" stroke-width="2.6"/>
            <path d="M40 54 Q60 36 80 54 Q60 72 40 54 Z" fill="#f4efe2" stroke="#173426" stroke-width="2.2"/>
            <circle cx="60" cy="54" r="7" fill="#bad259" stroke="#173426" stroke-width="2"/>
            <circle cx="60" cy="54" r="2.8" fill="#173426"/>
            <path d="M42 84 L78 84 L84 94 L36 94 Z" fill="#5e432d" stroke="#f4efe2" stroke-width="2.4" stroke-linejoin="round"/>
            <circle cx="34" cy="34" r="2.5" fill="#e7bd52"/>
            <circle cx="88" cy="32" r="2" fill="#e7bd52"/>
        </svg>
        @break

    @case('doctor')
        {{-- Medical Bag with Forest Leaf Motif --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#182c21" stroke="#85c99b" stroke-width="2.5" stroke-opacity="0.6"/>
            <path d="M46 42 V34 C46 30 74 30 74 34 V42" stroke="#f4efe2" stroke-width="3" stroke-linecap="round"/>
            <rect x="28" y="42" width="64" height="46" rx="11" fill="#284e3b" stroke="#f4efe2" stroke-width="2.6"/>
            <circle cx="60" cy="65" r="14" fill="#f4efe2"/>
            <path d="M60 56 V74 M51 65 H69" stroke="#bd4c42" stroke-width="4" stroke-linecap="round"/>
            <path d="M84 30 Q94 28 92 38 Q84 40 84 30 Z" fill="#bad259"/>
        </svg>
        @break

    @case('witch')
        {{-- Witch Hat & Two Potion Bottles --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#241b2b" stroke="#b99bd8" stroke-width="2.5" stroke-opacity="0.6"/>
            <path d="M38 56 L58 20 L78 56 Z" fill="#3a2947" stroke="#f4efe2" stroke-width="2.4" stroke-linejoin="round"/>
            <ellipse cx="58" cy="56" rx="28" ry="6" fill="#4b355c" stroke="#f4efe2" stroke-width="2.4"/>
            <rect x="33" y="70" width="18" height="22" rx="6" fill="#68b684" stroke="#f4efe2" stroke-width="2.2"/>
            <rect x="38" y="64" width="8" height="6" rx="2" fill="#e7bd52"/>
            <rect x="69" y="70" width="18" height="22" rx="6" fill="#bd4c42" stroke="#f4efe2" stroke-width="2.2"/>
            <rect x="74" y="64" width="8" height="6" rx="2" fill="#e7bd52"/>
        </svg>
        @break

    @case('hunter')
        {{-- Hunter with Hat & Lantern/Arrow --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#252119" stroke="#e7bd52" stroke-width="2.5" stroke-opacity="0.6"/>
            <path d="M36 44 L56 26 L76 44 Z" fill="#4e3b27" stroke="#f4efe2" stroke-width="2.4" stroke-linejoin="round"/>
            <ellipse cx="56" cy="44" rx="26" ry="5" fill="#684f34" stroke="#f4efe2" stroke-width="2.2"/>
            <circle cx="56" cy="58" r="13" fill="#e8c8a2" stroke="#203029" stroke-width="2.2"/>
            <path d="M36 90 Q40 72 56 72 Q72 72 76 90" fill="#3b563a" stroke="#f4efe2" stroke-width="2.4"/>
            <path d="M84 36 L84 86 M78 44 L84 34 L90 44" stroke="#e7bd52" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        @break

    @case('cupid')
        {{-- Cute Winged Heart Bow --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#2b1b24" stroke="#e89cb4" stroke-width="2.5" stroke-opacity="0.6"/>
            <path d="M32 54 Q20 40 34 36 Q44 36 46 50" fill="#f4efe2" stroke="#e89cb4" stroke-width="2"/>
            <path d="M88 54 Q100 40 86 36 Q76 36 74 50" fill="#f4efe2" stroke="#e89cb4" stroke-width="2"/>
            <path d="M60 82 C60 82 36 66 36 50 C36 41 44 36 52 38 C56 39 59 42 60 45 C61 42 64 39 68 38 C76 36 84 41 84 50 C84 66 60 82 60 82 Z" fill="#d45d79" stroke="#fffef9" stroke-width="2.4"/>
            <line x1="34" y1="84" x2="86" y2="34" stroke="#e7bd52" stroke-width="2.6" stroke-linecap="round"/>
            <polygon points="88,32 78,34 86,42" fill="#e7bd52"/>
        </svg>
        @break

    @case('mayor')
        {{-- Village Leader with Ceremonial Badge --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#252217" stroke="#e7bd52" stroke-width="2.5" stroke-opacity="0.7"/>
            <path d="M44 74 L38 96 L52 88 L60 96 L68 88 L82 96 L76 74" fill="#bd4c42" stroke="#f4efe2" stroke-width="2.2" stroke-linejoin="round"/>
            <circle cx="60" cy="54" r="24" fill="#e7bd52" stroke="#fffef9" stroke-width="2.6"/>
            <polygon points="60,38 65,49 77,50 68,58 70,70 60,64 50,70 52,58 43,50 55,49" fill="#284e3b" stroke="#fffef9" stroke-width="1.8" stroke-linejoin="round"/>
        </svg>
        @break

    @case('alpha_wolf')
        {{-- Alpha Wolf with Glowing Transformation Aura --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#2d131a" stroke="#e56b6f" stroke-width="2.6"/>
            <circle cx="60" cy="60" r="40" stroke="#bad259" stroke-width="1.8" stroke-dasharray="5 4" stroke-opacity="0.75"/>
            <path d="M35 50 L27 22 L49 37 Z" fill="#462d32" stroke="#fffef9" stroke-width="2.4" stroke-linejoin="round"/>
            <path d="M85 50 L93 22 L71 37 Z" fill="#462d32" stroke="#fffef9" stroke-width="2.4" stroke-linejoin="round"/>
            <ellipse cx="60" cy="64" rx="27" ry="24" fill="#52353b" stroke="#fffef9" stroke-width="2.5"/>
            <circle cx="48" cy="55" r="4.5" fill="#e56b6f"/>
            <circle cx="72" cy="55" r="4.5" fill="#e56b6f"/>
            <path d="M52 34 L60 26 L68 34" stroke="#e7bd52" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
            <polygon points="60,65 54,71 66,71" fill="#171012"/>
            <path d="M50 78 L54 83 L58 78 M62 78 L66 83 L70 78" stroke="#fffef9" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        @break

    @case('sorcerer')
        {{-- Mystical Spellbook & Arcane Eye --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#251624" stroke="#d97b93" stroke-width="2.5" stroke-opacity="0.65"/>
            <rect x="33" y="34" width="54" height="54" rx="8" fill="#5a222b" stroke="#f4efe2" stroke-width="2.5"/>
            <line x1="43" y1="34" x2="43" y2="88" stroke="#e7bd52" stroke-width="2.4"/>
            <path d="M49 61 Q64 49 79 61 Q64 73 49 61 Z" fill="#f4efe2" stroke="#2c1d18" stroke-width="2"/>
            <circle cx="64" cy="61" r="4.5" fill="#d97b93"/>
            <circle cx="64" cy="61" r="1.8" fill="#171012"/>
        </svg>
        @break

    @case('minion')
        {{-- Ordinary-Looking Villager Holding a Secret Map --}}
        <svg viewBox="0 0 120 120" class="ww-role-svg" fill="none" aria-hidden="true">
            <circle cx="60" cy="60" r="50" fill="#1f2a22" stroke="#bad259" stroke-width="2.5" stroke-opacity="0.55"/>
            <circle cx="48" cy="44" r="15" fill="#e8c8a2" stroke="#203029" stroke-width="2.4"/>
            <path d="M33 42 Q48 27 63 42" fill="#2c352d" stroke="#203029" stroke-width="2.2"/>
            <circle cx="43" cy="45" r="2" fill="#203029"/>
            <circle cx="53" cy="45" r="2" fill="#203029"/>
            <path d="M30 88 Q34 65 48 65 Q62 65 66 88" fill="#3c5244" stroke="#f4efe2" stroke-width="2.4"/>
            <polygon points="62,58 92,50 88,84 58,90" fill="#eee8d3" stroke="#203029" stroke-width="2.2" stroke-linejoin="round"/>
            <path d="M67 66 Q76 72 82 62" stroke="#bd4c42" stroke-width="2" stroke-dasharray="3 3" stroke-linecap="round"/>
            <circle cx="82" cy="62" r="2.5" fill="#bd4c42"/>
        </svg>
        @break
@endswitch
