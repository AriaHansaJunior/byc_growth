# UNDERCOVER — Visual Identity & Design System (S1)

**Status:** S1 Deliverable (Visual Identity & Design System)  
**Authoritative Rules Reference:** [UNDERCOVER_SPECIFICATION.md](./UNDERCOVER_SPECIFICATION.md)

---

## 1. Brand Hierarchy & Design Direction

### Brand Hierarchy (Mandatory)
- **Parent Brand:** **BYC GROWTH** — always primary and clearly legible using the official project logo (`public/assets/images/byc-logo.png`). Never alter main BYC GROWTH website branding.
- **Game Identity:** **UNDERCOVER** — *"A Social Deduction Game by BYC GROWTH"* (`BYC GROWTH presents UNDERCOVER`).
- **Placement:** Both the **BYC GROWTH** parent logo/label and the **UNDERCOVER** game identity must appear clearly on the main game landing page, room creation/lobby, secret card reveal, voting, and final results screens (`.uc-brand-lockup` and `.uc-brand-footer`).

### Design Direction & Atmosphere

Undercover communicates **hidden identity, suspicion, mystery, secret information, social deduction, friendly competition, and curiosity** in an approachable community party-game tone.

- **Mood:** Mysterious, elegant, intriguing, and playful — never frightening or horror-themed.
- **Visual Language:** Clean card layouts, layered information panels, subtle geometric patterns, soft shadows, controlled accent colors, and smooth restrained transitions.
- **Explicit Exclusions:** No blood, gore, skulls, knives, monsters, scary masks, haunted imagery, or oppressive dark-red/black Werewolf styling.

---

## 2. Color Palette & Design Tokens

All tokens are strictly scoped under `.uc-theme` / `.uc-page` in [variables.css](../../../resources/css/byc-growth/undercover/variables.css) using the `--uc-*` namespace.

| Token | Hex | Usage |
|---|---|---|
| `--uc-navy-midnight` | `#17243B` | Primary dark surface, primary CTA, high-contrast headings |
| `--uc-navy-deep` | `#101A2B` | Deepest hero/card-back gradient anchor |
| `--uc-indigo` | `#394568` | Mystery accent, Undercover role accent, selected vote focus |
| `--uc-teal` | `#397C78` | Civilian role accent, confirmed/safe/valid state |
| `--uc-amber` | `#D7AD66` | Mr. White accent, highlight, tie/warning, top-rank chip |
| `--uc-ivory` | `#F1EBDD` | Secondary subtle panel surface, concealed card surface |
| `--uc-warm-white` | `#FAF9F5` | Page canvas background |
| `--uc-slate` | `#687487` | Secondary body copy, captions, metadata |
| `--uc-border` | `#DCDDD8` | Default card and panel borders |
| `--uc-rose` | `#B45A63` | Restrained muted rose for Revenger / elimination emphasis |

---

## 3. Typography System

Defined in [typography.css](../../../resources/css/byc-growth/undercover/typography.css), reusing the globally loaded Google Fonts (`Manrope` & `DM Sans`):

- **Display & Headings (`--uc-font-display`):** `Manrope` (700–800) for `.uc-display-title`, `.uc-section-title`, `.uc-card-title`, `.uc-eyebrow`, and `.uc-secret-word-text`.
- **Body & UI (`--uc-font-body`):** `DM Sans` (400–700) for `.uc-body-text` and `.uc-caption`.
- **Codes & Tabular Numbers (`--uc-font-mono`):** Monospace with `tabular-nums` for `.uc-room-code` and `.uc-numeric` scores.

---

## 4. Base Role & Special Modifier Visual Identity

### Base Roles (Never shown to Civilian/Undercover during active secret word reveal)
| Role | Accent | SVG Asset |
|---|---|---|
| **Civilian** | Hidden Teal (`#397C78`) | `public/assets/images/undercover/roles/civilian.svg` |
| **Undercover** | Mystery Indigo (`#394568`) | `public/assets/images/undercover/roles/undercover.svg` |
| **Mr. White** | Warm Amber (`#D7AD66`) | `public/assets/images/undercover/roles/mr-white.svg` |

### Special Modifiers (Additive layer, max 1 per player)
| Modifier | Accent | SVG Asset |
|---|---|---|
| **Joy Fool** | `#C98B2B` | `public/assets/images/undercover/modifiers/joy-fool.svg` |
| **Revenger** | `#B45A63` | `public/assets/images/undercover/modifiers/revenger.svg` |
| **Lovers** | `#9C5A7E` | `public/assets/images/undercover/modifiers/lovers.svg` |
| **Ghost** | `#526A8A` | `public/assets/images/undercover/modifiers/ghost.svg` |
| **Mr. Meme** | `#2F7D7A` | `public/assets/images/undercover/modifiers/mr-meme.svg` |

---

## 5. Core UI Component Patterns

Defined in [components.css](../../../resources/css/byc-growth/undercover/components.css) and [cards.css](../../../resources/css/byc-growth/undercover/cards.css):

1. **Secret Information Cards (`.uc-secret-card`):**
   - **Hidden / Sealed (`.uc-secret-card--hidden`):** Midnight/Deep Navy gradient with `card-back-pattern.svg` lattice; tap-to-reveal safe for pass-and-play.
   - **Blind Word Reveal (`.uc-secret-card--word`):** Displays the player's secret word prominently without revealing whether they are Civilian or Undercover.
   - **Mr. White Reveal (`.uc-secret-card--mrwhite`):** Explicitly informs the player `"You are Mr. White"` and `"No secret word"`.
   - **Concealed State (`.uc-secret-card--concealed`):** Soft Ivory confirmation state after the player hides their card.
   - **Lovers Private Notice (`.uc-lovers-notice`):** Displayed privately inside a Lover's card naming their partner.
2. **Word Pair Selection (`.uc-word-pair-card`):** Supports built-in and custom pairs with difficulty badges (`Easy`, `Medium`, `Hard`) and selected state (`.uc-word-pair-card--selected`).
3. **Voting Components (`.uc-vote-grid`, `.uc-vote-card`):** Distinct visual states for `eligible`, `selected`, `submitted`, `abstain`, `tie`, `revote`, `eliminated`, and `ghost-voter`. Self-voting is disallowed per `UC-OQ-01`.
4. **Elimination Reveal (`.uc-elimination-card`):** Reveals the eliminated player's base role and special modifier, with an explicit privacy notice confirming secret words remain hidden until game end.
5. **Leaderboard & Results (`.uc-leaderboard`, `.uc-leaderboard-row`):** Rank chips, cumulative room score, and top-rank Amber highlight.

---

## 6. Responsive & Accessibility Guidelines

Defined in [responsive.css](../../../resources/css/byc-growth/undercover/responsive.css):

- Minimum `44px` touch target height on all `.uc-btn` controls.
- Clear `:focus-visible` Amber outline (`3px solid rgba(215, 173, 102, 0.55)`).
- Breakpoints at `< 768px` (stacked word pairs, full-width primary buttons, 2-column vote grid) and `< 480px` (single-column vote and role grids).
- Non-color cues (badges, borders, icons, labels) accompany all semantic states.

---

## 7. Asset & Stylesheet Inventory

- **CSS Foundation:** `resources/css/byc-growth/undercover/` (`variables.css`, `typography.css`, `components.css`, `cards.css`, `responsive.css`), imported in `resources/css/app.css`.
- **Brand SVGs:** `public/assets/images/undercover/brand/` (`undercover-logo.svg`, `mystery-emblem.svg`, `card-back-pattern.svg`, `decorative-motif.svg`).
- **Role & Modifier SVGs:** `public/assets/images/undercover/roles/` and `public/assets/images/undercover/modifiers/`.
- **Static Visual Preview:** [design-preview.html](./design-preview.html) (standalone static review sheet, no routes or database access).
