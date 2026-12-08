# BYC GROWTH — UNDERCOVER GAME SPECIFICATION

**Project:** BYC GROWTH (`byc_growth`) — Game Center (`Game 04`)  
**Session:** S0 — Final Specification & Game Rules  
**Status:** Finalized S0 Specification — Documentation Only (`UC-OQ-01`, `UC-OQ-02`, `UC-OQ-04` Resolved; `UC-OQ-03` Deferred to S13)  
**Target Stack:** Laravel 10 (PHP 8.x), MySQL 8.x, Blade + Vanilla JS (Vite), HTTP/JSON Polling (No WebSockets/Echo)

---

## 1. Game Concept & Scope

**UNDERCOVER** is a standalone, multi-device, real-life social-deduction word game inside the BYC GROWTH Game Center. It supports **3 or more players** using asymmetric secret word information:
- **Civilian** players receive the exact same secret word.
- **Undercover** players receive a different, related secret word.
- **Mr. White** receives **no word** and explicitly knows they are Mr. White.

### Offline vs. Application Responsibilities

| Dimension | Handled Physically (Offline) | Handled by Application (Online) |
|---|---|---|
| **Clues & Discussion** | Verbal clues, open discussion, accusations, arguments, facial expressions, gestures (especially Mr. Meme), negotiation & deception | Room creation, guest joining, secret role & word distribution, private card reveal, randomized speaking order |
| **Game Flow** | Physical turn-taking around the room | Host-controlled phase transitions, private simultaneous voting, vote tally & tie revote, elimination, chain resolution |
| **Special & End States** | Social enforcement of forbidden exact-word / translation clues | Revenger & Lovers chains, Mr. White 30s guessing, victory evaluation, multi-game scoring, Room leaderboard & Final Results |

**Explicit Exclusions (Prohibited):**
- No voice chat, audio recording, video calls, automatic speech recognition, chat-based clue submission, or online text discussion rooms.
- No single-device pass-around mode (strictly **multi-device only**, one browser session per participant).

---

## 2. Architecture & Portal Separation (BYC Growth Integration)

- **Strict Isolation from Existing Games:** Undercover is completely independent from **Guess Me!** (`game_states`), **BYC Growth 100** (`game_states`), and **Werewolf** (`werewolf_*`). It uses its own dedicated `undercover_*` database tables, services, controllers, views, and CSS/JS assets.
- **Strict Admin vs. Member/Guest UI Separation:**
  - **Member / Guest Portal (`/game-center/undercover/*`):** Uses guest layout (`layouts.app`) and guest device-token authentication (`X-Undercover-Device-Token`). Never shares routes, views, or session detection with Admin.
  - **Admin Host Portal (`/admin/games/undercover/*`):** Uses Admin layout (`layouts.admin`) protected by `auth:admin`, `admin`, and `admin.permission:games` middleware. Never links back into Member/Guest play views in a way that confuses Admin vs. Member UI state.
- **Global Theme Alignment:** Reuses BYC Growth global typography (`DM Sans`, `Manrope`) and base palette variables (`--paper`, `--ink`, `--forest`, `--lime`, `--gold`, `--red`, `--blue`), while introducing a distinct **Undercover** visual identity in Session S1 (do not copy Werewolf SVG assets or dark-forest palette).

---

## 3. Host and Player Model

### Host (Non-Playing Admin)
- Authenticated BYC Growth Admin (`games` permission).
- Does **not** receive a base role, special modifier, or secret word, and does **not** count toward player capacity.
- Controls room setup, game configuration, Word Pair selection, roster changes between games, starting games, advancing clue/discussion phases, and closing voting early if all eligible voters submit.
- **Full Host Visibility:** Can inspect every player's `base_role`, `special_role`, Civilian Word, Undercover Word, Mr. White assignments, Lovers pairing, player status, speaking order, individual votes, abstentions, elimination history, scores, and winners.

### Players (Multi-Device)
- Join via Room Code on their own phone/browser session (no BYC account login required).
- Device token persists player identity across multiple games in the same Room and supports automatic reconnection.
- Secret card data and private notices are strictly scoped to the authenticated device token.

---

## 4. Room vs. Game Architecture (Multi-Game Separation)

**Room (`undercover_rooms`)** and **Game (`undercover_games`)** are strictly separated entities:

| Scope | Entity | Stored Data | Mutability Rules |
|---|---|---|---|
| **Room-Level** | `undercover_rooms` + `undercover_room_players` + `undercover_room_scores` | Room code, Host/owner (`created_by_user_id`), persistent player roster, device identities, room lifecycle status, current active game reference, accumulated Room leaderboard & scores | Persists across multiple games. Host can add/remove players **between** games; roster changes are **prohibited** while a game is actively running. New players start at `0` points; departed players retain their leaderboard scores. |
| **Game-Level** | `undercover_games` + `undercover_game_role_configs` + `undercover_game_participants` + `undercover_role_assignments` | Total player count for that game, `civilian`/`undercover`/`mr_white` counts, special modifier config & allocations, selected Word Pair snapshot (Civilian Word, Undercover Word, Category, Difficulty), round state, clue order, voting records, eliminations, game result, game timestamps | **Snapshot per game.** Every new game in the same Room gets fresh role/modifier configuration and a new Word Pair. Changing a future game's config never mutates an already-started or completed game. |

---

## 5. Base Role System & Blind Identity Rules

Each participant in a game receives **exactly one** `base_role`:

| `base_role` | Word Received | Initial Secret Card Visibility | Objective |
|---|---|---|---|
| `civilian` | Shared **Civilian Word** | Sees **only the word** (and any private special modifier). **Does NOT see** the `Civilian` label. | Give accurate clues without saying the word; eliminate all Undercover and Mr. White players. |
| `undercover` | Shared **Undercover Word** (related to Civilian Word) | Sees **only the word** (and any private special modifier). **Does NOT see** the `Undercover` label. | Blend in with Civilians; survive until `<= 1` Civilian remains. |
| `mr_white` | **No Word** | Sees clear **Mr. White** identity notice (and any private special modifier). | Infer the Civilian Word from others' clues; survive or guess the Civilian Word upon elimination. |

- Multiple Mr. White players are allowed and share **one Mr. White team**: if **any** Mr. White guesses the Civilian Word correctly, the entire Mr. White team wins immediately.

---

## 6. Base Role Configuration & Validation

Admin has primary authority over base-role quantities. The table below is **advisory only** (not a hard restriction):

| Total Players | Civilian | Undercover | Mr. White |
|---|---:|---:|---:|
| 3 | 2 | 1 | 0 |
| 4 *(Option A)* | 3 | 1 | 0 |
| 4 *(Option B)* | 2 | 1 | 1 |
| 5–6 | 3–4 | 1 | 1 |
| 7–8 | 4–5 | 2 | 1 |
| 9–10 | 6–7 | 2 | 1 |
| 11–12 | 7–8 | 3 | 1 |

**Mandatory Server-Side Validation:**
1. `total_players >= 3`
2. `civilian >= 2`
3. `undercover >= 1`
4. `mr_white >= 0`
5. `civilian + undercover + mr_white === total_players`

Invalid configurations are rejected before game initialization.

---

## 7. Special Role Modifier System

Each player has **exactly one** `base_role` and **zero or one** `special_role` (max 1 modifier per player).

### Eligibility & Rules Matrix

| Special Role | Eligible Base Roles | Max / Game | Core Rules |
|---|---|---|---|
| **Joy Fool** | `civilian` only | `<= civilian` | Follows Civilian faction & wins with Civilian. Earns **+4 bonus points** if eliminated **directly by voting** (bonus still applies even if chain effects follow; **not** earned if eliminated via Lovers/Revenger chain or Draw). Elimination does not end the game. |
| **Revenger** | `civilian`, `undercover`, `mr_white` | Any unassigned | On elimination for **any reason** (direct vote, Lovers chain, or another Revenger), gets **1** retaliation opportunity (**30s** window) to eliminate 1 living player. Timeout or no valid living target skips and consumes the ability. |
| **Lovers** | `civilian`, `undercover`, `mr_white` | Max **1 pair** (2 slots) | Two distinct players randomly paired; may have different base roles. **Both Lovers privately see their partner's identity on their secret card.** Same-faction pairs (`good`+`good` or `evil`+`evil`) remain in their original faction. Cross-faction pairs (`good`+`evil`) form an independent **Third Faction (`lovers`)** and leave their original faction's win goal while preserving their original `base_role` and `base_faction` history (never converting Evil to Good). Cross-faction Lovers win via **Last 2 Standing** (when exactly 2 living players remain and both are the Lovers pair; no Last 3 Standing). Because of the 1-modifier-per-player rule, Lovers **cannot** be combined with Ghost or Revenger on the same player. If one Lover dies for any reason, the partner immediately dies via Lovers chain (dead players are never eliminated twice). |
| **Ghost** | `civilian`, `undercover`, `mr_white` | Any unassigned | Remains with base faction for victory & scoring. After elimination: **cannot** give clues in subsequent rounds and **cannot** be voted as a target again, but **retains voting rights** (including revotes) in all subsequent rounds, can view voting results, and may speak in open discussion (must not reveal secret words). |
| **Mr. Meme** | `civilian`, `undercover` | `<= civilian + undercover` | Receives base-role word and a clue turn, **must not speak** during the clue phase (gestures/facial expressions only), and may speak normally during open discussion. |

**Mandatory Modifier Feasibility Validation:**
- `joy_fool <= civilian`
- `mr_meme <= civilian + undercover`
- `lovers_pairs <= 1` (consumes `2` modifier slots when enabled)
- `joy_fool + revenger + (lovers_pairs * 2) + ghost + mr_meme <= total_players`
- Joint feasibility check ensures every configured modifier can be assigned to a distinct eligible player without conflict (never silently reduces quantities).

---

## 8. Word Pair Catalog & Snapshot System (Indonesian MVP)

- **Language:** Indonesian only for MVP.
- **Fields:** `civilian_word`, `undercover_word`, `category`, `difficulty` (`easy`, `medium`, `hard`), `is_active` (availability), `source_type` (`builtin` or `custom`).
- **Difficulty Tiers:**
  - **Easy:** Broad category, clear differences (e.g., *Kucing – Anjing*, *Mobil – Motor*, *Apel – Pisang*).
  - **Medium:** Overlapping attributes requiring careful clues (e.g., *Kopi – Teh*, *Bantal – Guling*, *Sandal – Sepatu*).
  - **Hard:** Closely related concepts/tastes/appearances (e.g., *Mentega – Margarin*, *Sate – Kebab*, *Kacamata – Lensa Kontak*).
- **Selection Modes:**
  - **Manual:** Host picks a specific built-in or custom pair (may freely reuse a previously used Word Pair across games).
  - **Random:** Host filters by `category` / `difficulty`; system prioritizes Word Pairs not yet used in prior games of the same Room (derived from `word_pair_id` history). If all matching pairs in the Room pool have already been used, the system notifies the Host and may reuse an older pair.
- **Immutable Game Snapshot:** The chosen pair is copied onto the `undercover_games` record at start. Editing or deleting a catalog Word Pair later never alters an active or completed game.

---

## 9. Game Flow & Phase Sequence

```mermaid
flowchart TD
    A["room_setup & player_joining"] --> B["game_configuration & word_pair_selection"]
    B --> C["game_initialization & role_assignment"]
    C --> D["secret_card_reveal"]
    D --> E["round_clue (Speaking Order; Round 1 excludes Mr. White from #1)"]
    E --> F["discussion (Offline Open Discussion; Host-controlled)"]
    F --> G["voting (60s max; simultaneous private vote)"]
    G --> H{"Tie?"}
    H -- "Yes (1st time)" --> I["tie_revote (Tied candidates only; 1 revote max)"]
    I --> J{"Resolved?"}
    J -- "No (Still Tied)" --> M["next_round (No Elimination)"]
    J -- "Yes" --> K["elimination (Reveal role & modifier, NOT word)"]
    H -- "No (0 votes)" --> M
    H -- "No (Clear Winner)" --> K
    K --> L["lovers_revenger_chain_resolution (Sequential FIFO Queue; Revenger 30s)"]
    L --> N{"Any Eliminated Mr. White?"}
    N -- "Yes" --> O["mr_white_guessing (Sequential 30s; Levenshtein <= 1)"]
    O -- "Correct Guess" --> Z["game_completed (Mr. White Team Wins)"]
    O -- "All Failed / Expired" --> P["victory_evaluation"]
    N -- "No" --> P
    P -- "Winner / Draw" --> Z
    P -- "Continue" --> M
    Z --> Q["next_game_configuration (Same Room, Persistent Leaderboard)"]
```

### Key Phase Rules
1. **Speaking Order:** Living players shuffled each round. Round 1 **must not** place any Mr. White in position #1. Eliminated players & Ghosts do not get clue turns; Mr. Meme gets a turn using gestures only. Host manually advances/ends clue & discussion phases.
2. **Voting (`60s` max):** Living players + previously eliminated Ghosts vote privately. **Self-voting is prohibited** and rejected server-side (preventing Joy Fool self-vote manipulation; eliminated Ghosts are also ineligible targets). Host may close voting early once all eligible voters submit. Non-voters = Abstain. `0` votes = no elimination. Tie triggers **exactly 1 revote** among tied highest candidates only (prior tally excluded); if still tied on revote, **no elimination** occurs.
3. **Elimination & Chain Resolution:** Reveal eliminated player's `base_role` + `special_role` (never their word). Record `elimination_cause` (`direct_vote`, `lovers_chain`, `revenger_chain`). Process Lovers & Revenger (`30s` window) in a deterministic sequential queue until zero pending effects remain. No player can be eliminated twice.
4. **Mr. White Guessing (`30s` per Mr. White):** Only **after** all Lovers and Revenger chains finish, each newly eliminated Mr. White guesses sequentially. Normalization: trim, collapse repeated whitespace, case-insensitive; **Levenshtein distance `<= 1`** against `civilian_word`. First correct guess immediately wins for the entire Mr. White team.
5. **Victory Evaluation Order (Evaluated ONLY after all chains & Mr. White guesses resolve):**
   - **Priority 1 — Mr. White Correct Guess:** Any Mr. White guessed correctly (`mr_white_guess_victory`) wins immediately for the Mr. White team.
   - **Priority 2 — Resolve Pending Effects:** All elimination chains, Revenger actions, and Mr. White guesses must be resolved before checking living counts.
   - **Priority 3 — Lovers Third Faction (Last 2 Standing):** Cross-faction (`good` + `evil`) Lovers win (`lovers_third_faction_victory`, `winning_factions = ['lovers']`) if `total_living === 2` and both living players are the Lovers pair (no Last 3 Standing; same-faction Lovers remain with their original faction).
   - **Priority 4 — Normal Faction Victory (Third Faction members excluded from original faction counts & winners):**
     - **Mr. White Survival Victory:** `living_mr_white >= 1` when `living_civilian <= 1`.
     - **Undercover Victory:** `living_undercover >= 1` when `living_civilian <= 1` (if both Undercover and Mr. White are alive when `living_civilian <= 1`, **Joint Infiltrator Victory**: both teams win and earn their respective base points).
     - **Civilian Victory:** `living_undercover === 0` AND `living_mr_white === 0` AND `living_lovers_third_faction === 0`.
   - **Priority 5 — Draw:** If `total_living === 0` after all chains & failed/expired Mr. White guesses (zero faction points awarded; eligible Joy Fool still keeps `+4`).

---

## 10. Scoring & Room Leaderboard

- **Winning Base Points (Awarded to ALL members of winning faction, living or eliminated):**
  - `Civilian`: **+2**
  - `Mr. White`: **+6**
  - `Undercover`: **+10**
  - `Cross-Faction Lovers (Third Faction Last 2 Standing)`: **+8** per member (independent of each member's original Base Role; non-Lovers receive **0** points from this victory; classified as `Cross-Faction Lovers` in score award history).
- **Joy Fool Bonus:** **+4** if eliminated directly by voting (stacks with base faction points if Civilian wins; retained even on Draw).
- **Room Leaderboard:** Accumulates total points, games played, and win stats per Room across games. New players start at `0`; departed players retain their records.

---

## 11. Security & Private Information Boundaries

- Every player action requires valid `room`, active `game`, authenticated `device_token`, eligible `participant`, and matching active `phase`.
- Players cannot view other players' secret cards, words, hidden base roles (`civilian`/`undercover`), Lovers pairs (unless they are one of the two Lovers), or individual votes, and cannot submit actions after `game_completed`.
- Host endpoints require `auth:admin` + `admin.permission:games` and are completely isolated from Member/Guest routes.

---

## 12. Conceptual Data Model (For S3 Schema Design)

- **Room Scope:** `undercover_rooms`, `undercover_room_players`, `undercover_room_scores`
- **Word Catalog:** `undercover_word_pairs`
- **Game Scope (Per-Game Snapshot):** `undercover_games`, `undercover_game_role_configs`, `undercover_game_participants`, `undercover_role_assignments`, `undercover_lovers`, `undercover_rounds`, `undercover_votes`, `undercover_eliminations`, `undercover_actions`, `undercover_game_results`, `undercover_event_logs`

*(No migrations are created in S0; detailed schema and indexes will be designed in S3.)*

---

## 13. Open Questions Register (S0)

| OQ ID | Exact Question | Why It Matters | Affected Session | Status |
|---|---|---|---|---|
| **UC-OQ-01** | Is **self-voting** allowed or disallowed during the Voting phase? | Prevents vote manipulation and Joy Fool self-voting for `+4` bonus. | S9 (Voting System) | **Resolved** — Self-voting is strictly prohibited and rejected server-side; Ghosts are also ineligible targets. |
| **UC-OQ-02** | Can **Lovers** and **Ghost** (or **Revenger**) attach to the same player, and how does chain elimination behave? | Clarifies modifier exclusivity and Lovers chain behavior. | S10 (Elimination & Chains) | **Resolved** — Prohibited by the 1-modifier-per-player rule (Lovers cannot combine with Ghost or Revenger). Lovers chain applies uniformly without double-eliminating already-dead players. |
| **UC-OQ-03** | What is the exact **Room TTL & completed-game retention policy** (abandoned waiting rooms, active room inactivity, completed games retained per owner)? | Prevents stale room accumulation without losing desired Room leaderboard history. | S13 (Room Lifecycle & Retention) | **Resolved** — Waiting Rooms expire after `6h` (`created_at`, heartbeat does not extend); played Rooms expire after `24h` inactivity (`last_activity_at`); `closed`/`expired` Rooms have a `7-day` grace period; Completed Games are pruned only when **both** outside `20` newest and older than `30 days` (`undercover:cleanup-rooms` scheduled hourly). `undercover_room_scores` is permanently protected while the Room exists. |
| **UC-OQ-04** | When **Random Word Pair** selection is used across multiple games in the same Room, should previously used Word Pairs in that Room be excluded automatically until exhausted? | Prevents repeating the same word pair in back-to-back games within one multi-game Room. | S4 / S5 (Word Catalog & Config) | **Resolved** — Random mode prioritizes unused pairs in the Room (via prior `word_pair_id` history) and notifies Host if the pool is exhausted before reusing; Manual mode allows free reuse. |
| **UC-OQ-05** | What is the exact **Victory Condition** for cross-faction (`good` + `evil`) **Lovers Third Faction**? | Prevents inventing unapproved win conditions during Victory Evaluation. | S11 (Victory Evaluation) | **Resolved** — Cross-faction (`good` + `evil`) Lovers form independent Third Faction `lovers` and win via **Last 2 Standing** (exactly 2 living players remain and both are the Lovers pair; no Last 3 Standing). Same-faction Lovers remain with their original faction. |
| **UC-OQ-06** | What is the exact **Point Value** awarded when Cross-Faction Lovers win via **Last 2 Standing** (`lovers_third_faction_victory`)? | Prevents inventing unapproved score values for Third Faction Lovers in S12. | S12 (Multi-game Scoring) | **Resolved** — Each member of the winning Cross-Faction Lovers pair receives **+8 points** (independent of original Base Role; non-Lovers receive **0** from this victory; classified as `Cross-Faction Lovers` in `undercover_game_score_awards`). |

---

## 14. S0–S14 Implementation Roadmap

- **S0** — Final Specification & Game Rules *(Current Session)*
- **S1** — Visual Identity & Design System
- **S2** — Architecture & Game Center Integration
- **S3** — Database & Persistence Foundation
- **S4** — Word Pair Catalog & Management
- **S5** — Room Creation & Role Configuration
- **S6** — Multi-device Joining & Lobby
- **S7** — Game Initialization & Secret Card Distribution
- **S8** — Round & Clue Management
- **S9** — Voting System & Tie Resolution
- **S10** — Elimination & Special Role Mechanics
- **S11** — Mr. White Guessing & Victory Evaluation
- **S12** — Multi-game Scoring & Final Results
- **S13** — Room Lifecycle & Data Retention
- **S14** — Final Audit, Database Freeze & Demo Readiness

---

## 15. S0 Acceptance Criteria

S0 is accepted when:
1. `docs/game-center/undercover/UNDERCOVER_SPECIFICATION.md` covers all 27 required areas cleanly and unambiguously.
2. Room-level vs. Game-level separation, Lovers private partner reveal, and Mr. White post-chain sequential guessing are explicitly specified.
3. Member/Guest (`/game-center/undercover/*`) and Admin Host (`/admin/games/undercover/*`) separation is explicitly documented.
4. Zero application code, routes, views, assets, or database migrations were modified or created.
5. Werewolf, Guess Me!, and BYC Growth 100 remain completely untouched.

---

## 16. Related Design System Reference (S1)

For the complete S1 visual identity, `--uc-*` color palette, typography, original SVG assets, and component styling patterns, see [DESIGN_SYSTEM.md](./DESIGN_SYSTEM.md).

For the implemented S3 database schema, 16 `undercover_*` tables, foreign keys, and model isolation rules, see [DATA_MODEL.md](./DATA_MODEL.md).
