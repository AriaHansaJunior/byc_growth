# BYC GROWTH — WEREWOLF
# Functional & Technical Requirements Specification (Session S0)

**Document Version:** 1.0 (Session S0 Baseline)  
**Target Platform:** BYC Growth 2.0 (Laravel 10 / PHP 8.1+ / Blade / Vanilla ES Modules / MySQL)  
**Status:** Finalized S0 Specification — Documentation Only (Pending Open Question Approvals)  
**Primary Baseline Reference:** `BYC_GROWTH_2.0_RULES.md`

---

## 1. Project Overview

**BYC Growth — Werewolf** is an interactive, real-life-assisted social deduction party game module to be integrated into the **BYC Growth Game Center** (both **Member Game Center** and **Admin Game Center**).

The game is designed for youth fellowship gatherings where participants are physically together in the same room while using their individual mobile, tablet, or laptop browsers as private role cards, secret night-action controllers, and secret daytime voting devices. The **Admin** acts strictly as the **Automated Game Moderator / Host** (not a player) using a dedicated Admin Moderator interface, while participants join rooms as **Guest Players** using a local browser device token and a unique room nickname—without requiring a BYC Growth user account login.

Because the existing BYC Growth games (**Guess Me!** and **BYC Growth 100**) are shared-screen, team-scored games backed by a single global `game_states` row per game, Werewolf will be architected as an **isolated, room-based, multi-player, turn-moderated module** that reuses appropriate BYC Growth infrastructure without altering any existing game, authentication, or global UI behavior.

---

## 2. Scope and Non-Goals

### 2.1 In-Scope (Across Planned Sessions S0–S14)
- Integration of Werewolf as a selectable game entry in both **Member Game Center** (`/game-center`) and **Admin Game Center** (`/admin/games`).
- Dedicated **How to Play** and **Character Roles** pages (with original SVG/verified-license illustrations and flip-card animations) accessible from both portals.
- **Custom Room** creation by Admin with player count, automatic role distribution recommendations, manual customization, mandatory validation, and configurable phase durations.
- **Guest Player** joining via 6-digit numeric room code, local device token identity, automatic nickname restoration, reconnection recovery, and post-start **Spectator** mode.
- **Automated Moderator Engine** handling narration, adaptive reading/action timers, pause/resume/skip/kick/end controls, and strict **Anti-Cheating Neutral UI** on inactive devices.
- Full implementation of **4 Mandatory Roles** (Werewolf, Villager, Seer, Doctor) and **7 Optional Roles** (Witch, Hunter, Cupid, Mayor, Alpha Wolf, Sorcerer, Minion).
- Night phase resolution, offline Day discussion + secret weighted online voting, tie revotes, ability chains (Witch, Hunter, Lovers, Alpha conversion, Doctor), win-condition checks, and **5-most-recent completed game history** with logs.
- Darker forest atmosphere theme tailored for Werewolf while preserving BYC Growth's typography and earth-tone identity across mobile, tablet, and laptop viewports.

### 2.2 Explicit Boundaries & Non-Goals
- **No changes to Guess Me!** (gameplay, rounds, scoring, host UI, user UI, or services).
- **No changes to BYC Growth 100** (gameplay, rounds, answers, 3-strike behavior, scoring, or reset beacons).
- **No changes to existing authentication behavior** (`/login`, `/admin-ganteng`, `web` guard, `admin` guard, `deny.admin` middleware).
- **No changes to Master Admin, Super Admin, and Root Owner protections** (`User::ROOT_OWNER_USERNAMES`, `canBeEditedBy`, `canBeDeletedBy`, `canAssignSuperAdmin`).
- **No unrelated changes to permissions** (reuses the existing `games` permission in `User::AVAILABLE_PERMISSIONS`).
- **No changes to existing global UI design** (header, footer, non-Werewolf pages, CSS tokens in `variables.css`).
- **No changes to existing database tables** unless an explicit, justified Werewolf integration requirement is established in a later session.
- **No audio / sound effects** in this phase.
- **No global Team A / Team B scoreboards or `/final` score integration** for Werewolf.
- **No WebSocket/Echo server requirement assumed** unless explicitly decided in S1 Architecture & Integration.

---

## 3. Existing System Baseline

Verified against the current repository prior to Werewolf development:

| Area | Verified Current Implementation |
|---|---|
| **Backend** | Laravel `^10.0`, PHP `^8.1`, MySQL (`Asia/Jakarta` / `+07:00`), `SESSION_DRIVER=file` (120 min), `CACHE_DRIVER=file`, `QUEUE_CONNECTION=sync`, `BROADCAST_DRIVER=log`. |
| **Frontend** | Blade SSR + Vanilla JS ES Modules (`resources/js/app.js`), Vite `^4.0.0` (`vite.config.js` outputs fixed `public/build/assets/app.css` and `app.js`), `axios`, `flatpickr`. No React/Vue/Tailwind. |
| **Auth Guards** | Dual session guards on `App\Models\User`: `web` (user portal via `/login`) and `admin` (admin portal via hidden `/admin-ganteng`). `DenyAdminOnUserRoutes` (`deny.admin`) strictly blocks active `admin` sessions from accessing user routes (returns HTTP 403 `errors.admin-session-active`). |
| **Admin Hierarchy** | `Root Owner` (`rilbiezzz`, `admin_utama`, `akun_utama`) > `Super Admin` (`role = super_admin`) > `Admin` (`role = admin` with JSON `permissions[]`). Module access enforced via `EnsureUserIsAdmin` (`admin`) and `EnsureAdminPermission` (`admin.permission:games`). |
| **Existing Games** | `game1` (**Guess Me!**) and `game2` (**BYC Growth 100**) managed via `GameController`, `Admin\GameController`, and `GameStorageService` (traits: `ManagesTeams`, `ManagesGuessMe`, `ManagesGrowth100`, `ManagesGameSession`). |
| **Database Game State** | `game_states` enforces a `unique` constraint on `game_id` (1 global state per game; no independent rooms). `teams` and `game_scores` are tightly coupled to team-based scoring and `Final Score` (`/final`). |
| **Realtime** | **None active.** `resources/js/bootstrap.js` has Laravel Echo / Pusher commented out; `pusher-js` and `laravel-echo` are not installed in `package.json`. |
| **Contradictions / Coupling Found** | 1. `ManagesGameSession::getGames()` hardcodes only `game1` and `game2`.<br>2. `Admin\GameController` and `resources/views/admin/games.blade.php` use a binary `game1` vs `game2` check for host launch routes.<br>3. `ManagesGameSession::toggleGameVisibility()` falls back to `game2` for any unrecognized code.<br>4. `AuthController` and `AdminAuthController` authenticate by email only (despite older rule text mentioning username login). |

---

## 4. Functional Requirements

| ID | Requirement | Category | Status |
|---|---|---|---|
| **FR-01** | Display Werewolf entry card in both Member Game Center and Admin Game Center (with Admin Hide/Unhide visibility control). | Game Center | Confirmed |
| **FR-02** | Provide dedicated **Create Room**, **How to Play**, and **Character Roles** entry points/pages for Werewolf. | Game Center | Confirmed |
| **FR-03** | Admin configures room player count (min 7), role distribution (with auto-recommendation + manual override), optional roles, and phase durations. | Room Setup | Confirmed |
| **FR-04** | Enforce mandatory room role validations (min 7 players, >=1 Werewolf, >=1 Villager, >=1 Seer, >=1 Doctor, exact sum = player count, Good > Evil initially, max 1 for Witch/Hunter/Cupid/Alpha Wolf). | Validation | Confirmed |
| **FR-05** | Generate unique 6-digit numeric room codes, enforce capacity limit, protect against code-guessing, and invalidate codes after game end. | Room Join | Confirmed |
| **FR-06** | Support passwordless Guest Player identity via browser local device token + per-room unique nickname with automatic reconnection restoration. | Identity | Confirmed |
| **FR-07** | Admin lobby displays all participants (nickname, join time to seconds, connection status) with Kick capability; players cannot view lobby list before start. | Lobby | Confirmed |
| **FR-08** | Late joiners after game start enter as **Spectators** (no role visibility, no actions). | Spectator | Confirmed |
| **FR-09** | Random role assignment + private Role Reveal card with Hide/Reopen toggle + all-player readiness confirmation gate; Minion receives Werewolf nicknames immediately after reveal. | Initialization | Confirmed |
| **FR-10** | Automated Moderator runs phase sequence (Cupid -> Night Narration -> Werewolf -> Alpha Wolf -> Witch -> Doctor -> Seer -> Sorcerer -> Night Resolution -> Day Discussion -> Secret Voting -> Elimination/Victory Check). | Moderator | Confirmed |
| **FR-11** | Enforce strict Anti-Cheating Neutral UI: inactive players see identical neutral waiting screens during active role turns. | Anti-Cheat | Confirmed |
| **FR-12** | Support all 4 mandatory and 7 optional roles with exact ability rules, timeouts, and fallbacks. | Roles | Confirmed |
| **FR-13** | Support offline Day discussion + online secret weighted voting (Mayor: 2 hidden / 3 claimed), sorted vote counts without voter identity disclosure, and tie revotes. | Day & Voting | Confirmed |
| **FR-14** | Resolve triggered elimination/survival effects (Doctor, Alpha conversion, Witch Heal/Poison, Hunter retaliation, Lovers chain) in controlled order before win checks. | Resolution | Confirmed |
| **FR-15** | Check Evil (`>= Good`) and Good (`all Werewolves eliminated`) victory conditions automatically after resolution. | Victory | Confirmed |
| **FR-16** | Display full Final Result (winning faction, nicknames, original roles, statuses, elimination history, Day/Night sequence, abilities used) and retain the 5 most recent completed games for Admin review. | History | Confirmed |
| **FR-17** | Admin Moderator controls: Pause, Resume, Skip Phase (when permitted), Kick Player (frees slot before start; eliminates after start), and End Game. | Moderator | Confirmed |
| **FR-18** | Enforce English-only UI, darker forest Werewolf theme, no audio, and responsive support for mobile, tablet, and laptop (target: 100 participants). | UI & Scale | Confirmed |

---

## 5. User Types and Permissions

| Actor | Auth Guard / Mechanism | Permitted Surfaces & Capabilities | Restrictions |
|---|---|---|---|
| **Admin Moderator** (`Root Owner`, `Super Admin`, `Admin` with `games` permission) | `auth:admin` + `admin` + `admin.permission:games` (entry via `/admin-ganteng`) | Access Admin Game Center, create/configure Werewolf rooms, view lobby join list + connection statuses, start/pause/resume/skip/kick/end game, view moderator dashboard, reopen 5 latest game histories/logs, access How to Play & Character Roles. | Not counted as a player; cannot access user-portal routes while `admin` session is active (`deny.admin`); cannot bypass `games` permission check. |
| **Guest Player** | Passwordless local browser device token + room nickname (stored in browser storage) | Join open room via 6-digit code, view/hide/reopen own role card, confirm role read, submit private role actions during own active turn, submit daytime vote, view public narration & elimination statuses, reconnect to restore state. | Cannot view other players' roles (except Minion seeing Werewolf nicknames, Werewolves seeing fellow Werewolves, Lovers seeing partner nickname); cannot view lobby participant list before start; cannot access Admin Moderator controls. |
| **Spectator** (Late joiner or eliminated player) | Room session via 6-digit code / device token | View public game progress, narration, public living/eliminated status, and final result screen. | Cannot see secret roles, cannot vote, cannot submit night/special actions, cannot influence game decisions. |

---

## 6. Room Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Configuring: "Admin opens Create Room"
    Configuring --> Lobby: "Valid room config submitted & 6-digit code generated"
    Lobby --> RoleReveal: "Admin clicks Start Game (capacity met)"
    Lobby --> Ended: "Admin cancels / ends room"
    RoleReveal --> CupidPhase: "All players confirmed & Cupid exists"
    RoleReveal --> NightPhase: "All players confirmed & no Cupid"
    CupidPhase --> NightPhase: "Cupid selects 2 Lovers (or timeout)"
    NightPhase --> NightResolution: "All active night turns completed"
    NightResolution --> GameOver: "Win condition met"
    NightResolution --> DayDiscussion: "Win condition not met"
    DayDiscussion --> DayVoting: "Timer expires or Admin shortens discussion"
    DayVoting --> DayVoting: "Tie vote (revote required)"
    DayVoting --> EliminationResolution: "Majority target selected"
    EliminationResolution --> GameOver: "Win condition met"
    EliminationResolution --> NightPhase: "Win condition not met (next Night)"
    GameOver --> Archived: "Saved in latest 5 completed games; code invalidated"
    Archived --> [*]
```

- **Lobby Rules**: Room capacity strictly equals configured player count. Kicking a player in Lobby frees 1 slot (and that player may rejoin before start).
- **Post-Start Rules**: No replacement players are allowed after game start. New joiners become Spectators. Kicking a player after start eliminates that player.
- **Room Code Retirement**: Once a game reaches `Ended` / `Archived`, its 6-digit code becomes unusable for joining.

---

## 7. Player Identity and Reconnection

1. **No Login Required**: Players do not need a BYC Growth user account.
2. **Device Token**: When a user opens Werewolf for the first time on a browser, a cryptographically random device token is generated and persisted locally (e.g., `localStorage` + HTTP session/cookie binding as appropriate in S1/S5).
3. **Just-in-Time Nickname Prompt**: The system asks for a nickname **only when opening Werewolf** (never on the BYC Growth homepage or other pages). Returning players on the same device have their nickname automatically restored.
4. **Room Uniqueness**: Nicknames must be unique (case-insensitive normalization recommended) within the same room.
5. **Connection Loss & Recovery**:
   - If a player disconnects, Admin receives a clear notice (e.g., `Player Alex is disconnected. Please wait for reconnection.`).
   - Reconnecting with the same device token automatically restores the player's exact role, alive/eliminated state, active turn controls (if currently their turn), and private notifications.
   - Admin may kick a permanently disconnected player (resulting in elimination if game has started).
6. **Code-Guessing Protection**: Repeated invalid 6-digit room code attempts must be rate-limited/throttled to prevent brute-force room enumeration.

---

## 8. Role Distribution Rules

### 8.1 Mandatory Validation Rules (Enforced Server-Side & Previewed Client-Side)
1. Total players **>= 7** (no hardcoded upper cap; architecture targets **100+ participants** performance).
2. **Werewolf >= 1**.
3. **Villager >= 1**.
4. **Seer >= 1**.
5. **Doctor >= 1**.
6. Sum of all allocated role counts **must equal** configured total player count (`sum(roles) === total_players`).
7. **Initial Faction Balance**: Total Good faction count **must exceed** total Evil faction count at game start (`good_count > evil_count`).
8. **Per-Role Maximums**:
   - **Maximum 1 per game (Temporary Rule)**: `Witch`, `Hunter`, `Cupid`, `Alpha Wolf`.
   - **Multiple allowed**: `Werewolf`, `Villager`, `Seer`, `Doctor`, `Sorcerer`, `Minion`, and `Mayor` *(unless restricted in Open Questions)*.
9. **Recommended Distribution Guidance**:
   - System auto-recommends a distribution from the player count, factoring an approximate **1.5 : 1 Seer-to-Doctor ratio** (exact formula pending user approval in Section 24).
   - Admin can manually adjust counts as long as all mandatory validations pass.

---

## 9. Complete Role Specification Matrix

| Role | Category | Faction (Counting) | Seer Inspection Result | Max / Game | Core Ability & Rules | Timeout / Missing Choice Fallback |
|---|---|---|---|---|---|---|
| **Werewolf** | Mandatory | Evil | Werewolf | Multiple | Collectively select 1 victim/night via individual devices after physical discussion. Cannot target self or fellow Werewolves; may accidentally target Sorcerer/Minion. Ties trigger revote. | Random eligible non-Werewolf living player. |
| **Villager** | Mandatory | Good | Not a Werewolf | Multiple | No night action. Participates in Day discussion & secret voting. | N/A |
| **Seer** | Mandatory | Good | Not a Werewolf | Multiple | Inspects 1 player/night (`Werewolf` or `Not a Werewolf`). Alpha Wolf = Werewolf; Sorcerer/Minion/Doctor/Witch/Hunter = Not a Werewolf (unless Alpha-converted). Cannot inspect same player twice. Multiple Seers collectively choose 1 target (tie = revote). | Random eligible uninspected living player. |
| **Doctor** | Mandatory | Good | Not a Werewolf | Multiple | Protects 1 player/night against Werewolf kill. May protect self and may protect same player on consecutive nights. Multiple Doctors collectively choose 1 target (tie = revote). | Random eligible living player. |
| **Witch** | Optional | Good | Not a Werewolf | 1 | Has **1 Heal potion** (cannot heal self; may revive eliminated player) and **1 Death potion** (poison any other player). Cannot use both in the same night. If eliminated by Day voting and a potion remains, **must** use 1 remaining potion before final elimination (if only 1 remains, must use that one; if 0 remain, dies immediately). | May skip if situation permits (except mandatory Day-vote elimination trigger). |
| **Hunter** | Optional | Good | Not a Werewolf | 1 | When eliminated for **any reason** (Werewolf, Day vote, Witch poison, Lovers chain, etc.), may retaliate and kill 1 other player before win condition is checked. If target is a Lover, partner also dies. | Pending final confirmation (see Section 24). |
| **Cupid** | Optional | **Good** *(permanent)* | Not a Werewolf | 1 | Acts once before Night 1 (default 2-min window). Selects **2 different other players** as Lovers (cannot select self; any faction mix). Cupid is not part of the Lovers pair and wins with Good. Lovers receive private notification of partner's nickname only (not role/faction). If 1 Lover dies for any reason, the other dies too. | Randomly pairs 2 eligible living players, excluding Cupid. |
| **Mayor** | Optional | Good | Not a Werewolf | Multiple* *(verify)* | Hidden identity grants **2 votes** during Day voting. May manually reveal identity **once** to increase vote weight to **3 votes**. Never auto-exposed in public UI. | N/A (manual reveal interaction pending Section 24 OQ-11). |
| **Alpha Wolf** | Optional | Evil | Werewolf | 1 | Once per game during Werewolf turn (60s window), may **convert** the chosen Werewolf victim instead of killing them. Converted player stays alive, keeps original role record, joins Evil faction & Werewolf decisions; Werewolves get notified; converted player gets private infection notice + transformation UI; Good faction gets no conversion notice (night narration announces nobody died). Seer result changes to `Werewolf` only *after* conversion. | No decision within 60s = conversion skipped (normal kill proceeds). |
| **Sorcerer** | Optional | Evil | Not a Werewolf | Multiple | Evil faction, unknown to Werewolves, does not join Werewolf victim selection, and can be killed by Werewolves. Acts **after Seer** each night; chooses 1 player to guess if they are Seer (if correct, learns Seer identity). Cannot inspect same player twice. | Random eligible uninspected living player. |
| **Minion** | Optional | **Good** *(for counting)* | Not a Werewolf | Multiple | Immediately after role reveal, privately receives nicknames of all Werewolves (Werewolves do **not** know Minion). Does not join Werewolf victim selection. May defend Werewolves offline; system must **never** display text instructing Minion to help Werewolves. Counts as Good, can be eliminated normally, and **loses if Werewolves win** (see OQ-09). | N/A |

---

## 10. Faction and Victory Rules

- **Good Faction (Counting)**: Villager, Seer, Doctor, Witch, Hunter, **Cupid (permanent Good)**, Mayor, Minion, and **Good + Good Lovers**.
- **Evil Faction (Counting)**: Werewolf, Alpha Wolf, Sorcerer, **Evil + Evil Lovers**, and any player converted by Alpha Wolf (`+1` Evil, `-1` Good upon conversion).
- **Third Faction — `Lovers` (Dynamic)**: Formed **only** when Cupid pairs **1 Good player + 1 Evil player** (`Good -1`, `Evil -1`, `Lovers +2`). Cross-faction Lovers retain their **original role identity, original role abilities, and Werewolf hunting-group membership (if Werewolf/Alpha Wolf)**, while leaving Good/Evil victory objectives to pursue the Third Faction survival goal.
- **Three Lovers Outcomes**:
  1. **Good + Good**: Both remain in `good` faction, retain roles/abilities, and win with Good.
  2. **Evil + Evil**: Both remain in `evil` faction, retain roles/abilities, and win with Evil.
  3. **Good + Evil**: Both transition to `lovers` (Third Faction), retain original roles/abilities (including Werewolf/Alpha hunting membership and Sorcerer inspection), and win **only** when they are the exact final 2 living players.
- **Victory Conditions (Checked automatically in S12 after all resolution effects complete)**:
  1. **Third Faction (`Lovers`) Victory**: Exactly **2** living players remain and both belong to the same active cross-faction Lovers pair.
  2. **Villager / Good Victory**: `evil_count == 0` (all Evil faction members eliminated — see OQ-09 / OQ-17 for Sorcerer and Third Faction Evil-role edge cases).
  3. **Werewolf / Evil Victory**: `evil_count >= good_count` (unless Third Faction Lovers victory applies; exact numerical treatment of Third Faction Evil-role killers in S12 is documented in OQ-17).
- **Minion Victory Nuance**: Minion counts toward `good_count` for balance/elimination, **but** loses if the Werewolf faction wins (and wins if Good wins—see OQ-09 for edge alignment).

---

## 11. Game Flow and Phase Sequence

```mermaid
flowchart TD
    A["Admin Starts Game"] --> B["Random Role Assignment"]
    B --> C["Private Role Reveal Cards + Minion Gets Werewolf Nicknames"]
    C --> D{"All Players Confirmed?"}
    D -- "No" --> C
    D -- "Yes & Cupid Exists" --> E["Cupid Phase (2 min default): Select 2 Lovers"]
    D -- "Yes & No Cupid" --> F["Night Phase Starts"]
    E --> F
    F --> G["1. General Night Narration"]
    G --> H["2. Werewolf Victim Selection"]
    H --> I["3. Alpha Wolf Conversion (60s, if unused)"]
    I --> J["4. Witch Action (Heal / Death)"]
    J --> K["5. Doctor Protection"]
    K --> L["6. Seer Inspection"]
    L --> M["7. Sorcerer Inspection (after Seer)"]
    M --> N["8. Night Resolution & Ability Chains"]
    N --> O{"Win Condition Met?"}
    O -- "Yes" --> Z["Final Result & History Save (Keep Latest 5)"]
    O -- "No" --> P["9. Day Phase: Narration + Offline Discussion (5 min default)"]
    P --> Q["Secret Online Voting (Weighted by Mayor)"]
    Q --> R{"Tie Vote?"}
    R -- "Yes" --> Q
    R -- "No" --> S["Elimination + Triggered Abilities (Witch / Hunter / Lovers)"]
    S --> T{"Win Condition Met?"}
    T -- "Yes" --> Z
    T -- "No" --> F
```

---

## 12. Night Action Rules

- **Strict Turn Order**:
  1. General Night narration (`"Night has fallen. All players, close your eyes."`).
  2. Werewolf victim selection (collective vote across Werewolves; tie = revote; fallback = random non-Werewolf).
  3. Alpha Wolf conversion decision (60s window; timeout = skip conversion).
  4. Witch action (Heal or Death; max 1 potion per night; cannot heal self).
  5. Doctor protection (collective choice if multiple Doctors; self & consecutive nights allowed; timeout = random target).
  6. Seer inspection (collective choice if multiple Seers; cannot re-inspect same target for same Seer; timeout = random uninspected target).
  7. Sorcerer inspection (acts after Seer; cannot re-inspect same target; timeout = random uninspected target).
  8. Night resolution (apply protection, conversion, deaths, Hunter/Lovers chains).
- **Anti-Cheating Enforcement**:
  - During each role turn, **only** devices belonging to living players of that active role render action controls.
  - All other devices render the **exact same neutral waiting screen** with zero role-specific hints.
  - Once submitted or timed out, the active device returns immediately to the neutral screen.

---

## 13. Day Discussion and Voting Rules

1. **Narration & Offline Discussion**:
   - Public announcement of night outcome (e.g., who died, or `"Nobody died last night."` if protected or Alpha-converted).
   - Offline real-life discussion with configurable timer (default **5 minutes**).
   - Admin Moderator may shorten discussion and jump directly to voting.
2. **Secret Online Voting**:
   - All living players select 1 target to eliminate.
   - **Mayor Vote Weights**: `2` votes while hidden, `3` votes after manual one-time claim.
   - **Privacy**: Voter identities are **never** disclosed publicly.
   - **Completion**: Normal voting completes when all eligible living players have submitted a vote (or phase is resolved/timed out per moderator rules).
   - **Results Display**: Shows candidate nicknames and weighted vote counts sorted **highest to lowest**.
   - **Tie Handling**: Tied top candidates trigger a **revote**.
3. **Elimination Disclosure**:
   - Eliminated player's **exact role remains secret**.
   - Public UI may display aggregate faction counts (`Good faction: X`, `Evil faction: Y`) without naming which special role was eliminated *(note Open Question OQ-08 on secret Alpha conversion)*.

---

## 14. Elimination and Ability Resolution

```mermaid
flowchart TD
    A["Elimination Triggered (Night Kill / Day Vote / Witch Poison)"] --> B{"Protected by Doctor? (Night Kill only)"}
    B -- "Yes & Not Poison" --> C["Target Survives"]
    B -- "No" --> D{"Alpha Wolf Converts? (Night Kill only)"}
    D -- "Yes" --> E["Target Converted to Evil (Remains Alive); Announce No Death"]
    D -- "No" --> F{"Witch Heals? (If Eligible)"}
    F -- "Yes" --> C
    F -- "No" --> G["Target Marked Eliminated"]
    G --> H{"Is Target Witch with Remaining Potion (Day Vote)?"}
    H -- "Yes" --> I["Witch Must Use 1 Remaining Potion Before Final Elimination"]
    I --> J{"Target Eliminated by Poison?"}
    J -- "Yes" --> K["Check Hunter / Lovers Chain on Poison Victim"]
    H -- "No" --> L{"Is Target Hunter?"}
    K --> L
    L -- "Yes" --> M["Hunter Eliminates 1 Other Player (Before Win Check)"]
    M --> N{"Any Victim Is a Lover?"}
    L -- "No" --> N
    N -- "Yes" --> O["Partner Lover Also Eliminated (Recurse Hunter Check if Partner Is Hunter)"]
    N -- "No" --> P["All Effects Resolved -> Check Win Conditions"]
    O --> P
```

- **State Separation**: A player's `original_role` and `current_faction` must be stored independently so Alpha conversion updates faction/Werewolf membership without erasing original role history.
- **Eliminated Player Constraints**: Cannot vote, cannot perform night/special actions, becomes Spectator, and role stays hidden until Final Result.

---

## 15. Moderator Requirements

The system acts as the **Automated Moderator**, while the Admin holds authoritative session controls:

| Control | Behavior |
|---|---|
| **Pause / Resume** | Freezes active phase countdown timers across server/clients and pauses automatic transitions; Resume continues from remaining time. |
| **Skip Current Phase** | Allowed when permitted by game rules (e.g., shortening Day discussion to start voting, or advancing past narration); must not bypass mandatory unresolved ability chains (e.g., Hunter retaliation). |
| **Kick Player** | Before start (Lobby): removes player and frees 1 slot (player may rejoin). After start: permanently eliminates player from the match (no replacement allowed) and triggers any applicable elimination/win checks. |
| **End Game** | Force-terminates the active match, invalidates the 6-digit room code, and exits/archives appropriately. |

- **Adaptive Narration Timing**: Narration screens must scale reading/preparation duration based on text length and complexity (e.g., short instruction ≈ 5s read + 15s close-eyes buffer), configurable by Admin before game start.
- **Default Timers**: General role decision `60s`, Alpha Wolf `60s`, Cupid `2 min`, Day discussion `5 min`.

---

## 16. UI/UX Requirements

- **Theme**: Preserve BYC Growth's typography (`DM Sans` + `Manrope`) and clean earth-tone structure while applying a **darker forest Werewolf atmosphere** (dark maroon, dark brown, deep black/charcoal, high-contrast readable text—spooky yet friendly, without excessive visual clutter).
- **Language**: 100% **English** across all narration, buttons, role cards, error messages, and moderator controls.
- **Narration Tone**: Concise, board-game-master style (no walls of text).
- **Audio**: **No audio** in this version.
- **Dedicated Pages**:
  - **Admin**: Admin Game Center card → Werewolf Hub (`Create Room`, `How to Play`, `Character Roles`, `History`) → Moderator Console.
  - **Member/Player**: Member Game Center card → Werewolf Hub (`Join Room`, `How to Play`, `Character Roles`) → Lobby / Active Player View / Final Result.
- **How to Play & Character Roles**:
  - Separate pages accessible from both Admin and Member Game Center.
  - Character cards display: Role Name, Faction, friendly original SVG / verified-license illustration (no photorealistic 3D, no low-quality AI-looking art), concise description, abilities, and **flip-card animation**.

---

## 17. Public and Private Information Matrix

| Information Item | Public (All Players / Spectators) | Active Role / Owner Only | Admin Moderator |
|---|---|---|---|
| **6-Digit Room Code** | Known to joiners | Known | Visible |
| **Lobby Participant List & Join Time / Connection Status** | **Hidden** (before start) | Own nickname only | **Full visibility** |
| **Living / Eliminated Status & Nicknames** | Visible (after start) | Visible | Visible |
| **Own Role Card & Remaining Abilities** | Hidden | **Visible (toggleable)** | Visible |
| **Werewolf Pack Identities** | Hidden | Visible to Werewolves, Alpha, & Minion (Minion gets nicknames at reveal) | Visible |
| **Cupid Lovers Pairing** | Hidden | Lovers know **partner's nickname only** (not role) | Visible |
| **Night Action Targets & Seer/Sorcerer Results** | Hidden | Active role / Seer / Sorcerer only | Visible in Moderator / Logs |
| **Alpha Conversion Event** | **Hidden** (announces no death) | Alpha, Werewolves, & Converted player | Visible |
| **Day Vote Tally & Voter Identities** | Weighted tally per target (sorted high → low); **voter IDs hidden** | Own vote only | Tally + Moderator audit |
| **Eliminated Player Role** | **Hidden until Final Result** | Hidden (except own) | Visible |
| **Aggregate Faction Counts (`Good: X / Evil: Y`)** | Publicly viewable *(subject to OQ-08)* | Visible | Visible |
| **Final Result (All Original Roles, History, Action Logs)** | **Visible at Game End** | Visible | Visible & saved in History (5 latest) |

---

## 18. Game History and Logging

- **Retention Policy**: Store strictly the **5 most recent completed games**. When a 6th completed game is saved, automatically delete the oldest completed game record and its associated logs.
- **Captured Summary & Logs**:
  - Winning faction (`Good` / `Evil`).
  - All player nicknames, original roles, final faction, and survival/elimination status.
  - Full chronological Day & Night sequence, elimination history, and role actions/abilities used.
- **Admin Reopen**: Admin can browse the 5 saved games from the Werewolf Admin interface and inspect their full summary and event logs.

---

## 19. Security Requirements

1. **Server-Authoritative State**: Never send other players' secret roles, night targets, or voter identities in API payloads or `@json()` Blade props to unauthorized clients.
2. **Device Token Integrity**: Guest device tokens must be high-entropy random tokens stored client-side and verified server-side against the room participant record before accepting any action or returning private role state.
3. **Turn & Alive Validation**: Backend must reject any night action or vote if the phase is wrong, the timer expired, the game is paused, the player is eliminated/spectator, or the player's role does not match the active turn.
4. **Rate Limiting**: Throttle room-code join attempts and API mutations to prevent brute-force 6-digit code guessing.
5. **Admin Isolation**: All moderator controls (`start`, `pause`, `resume`, `skip`, `kick`, `end`, `create room`, `history`) must sit behind `auth:admin`, `admin`, and `admin.permission:games` with CSRF protection.
6. **Input Validation & XSS Prevention**: Sanitize/escape all guest nicknames (`{{ }}` in Blade, `textContent` in JS) and validate all inputs server-side.

---

## 20. Responsive Requirements

- Full support across **Mobile Phones** (`320px–480px`), **Tablets** (`768px–1024px`), and **Laptops/Desktops** (`1280px–2560px+`) per `BYC_GROWTH_2.0_RULES.md`.
- **Player Devices (Mobile-First)**: Large touch targets for secret role reveal, night action selection, and daytime voting; no horizontal overflow; modals constrained within `max-height: calc(100vh - 24px)`.
- **Admin Moderator Console (Laptop/Tablet/Mobile)**: Clear multi-panel layout on laptop/tablet and cleanly stacked collapsible sections on mobile so the moderator can manage 100 participants without clipping.
- **Performance Target**: Architecture must handle **100 concurrent participants** in one room smoothly.

---

## 21. Conceptual Data Requirements

*(Conceptual entities only—no final SQL columns or migrations are defined in S0.)*

1. **Werewolf Room (`Room`)**: Unique 6-digit code, status (`lobby`, `active`, `paused`, `ended`), configuration snapshot (player count, role distribution, phase durations), current phase, current Day/Night number, phase timer timestamps (`started_at`, `expires_at`, `paused_remaining_seconds`), created by Admin ID.
2. **Werewolf Participant (`RoomParticipant`)**: Room reference, device token hash/identifier, unique room nickname, role (`player` vs `spectator`), `original_role`, `current_faction`, `is_alive`, `role_confirmed`, connection status (`connected`, `disconnected`, `last_seen_at`), join timestamp (`to seconds`), elimination metadata.
3. **Werewolf Role State / Ability Usage (`ParticipantAbilityState`)**: Tracks per-player one-time or stateful abilities (Witch Heal/Death remaining, Alpha conversion used, Hunter pending retaliation, Mayor revealed status, Cupid Lover pairing, Seer/Sorcerer previously inspected targets).
4. **Werewolf Phase Action & Vote (`PhaseSubmission`)**: Room reference, cycle/phase identifier, actor participant, target participant(s), submission type (`werewolf_vote`, `alpha_convert`, `witch_heal`, `witch_death`, `doctor_protect`, `seer_inspect`, `sorcerer_inspect`, `cupid_pair`, `day_vote`, `hunter_retaliate`), vote weight, round/revote attempt number.
5. **Werewolf Game Log & History (`GameHistory` / `GameEventLog`)**: Chronological event stream (Day/Night transitions, narrations, actions, eliminations, conversions) linked to completed game snapshots, capped to the **5 most recent completed games**.

---

## 22. Proposed Session Breakdown S0–S14

| Session | Title | Scope Summary |
|---|---|---|
| **S0** | Requirements Finalization & Specification | Finalize `WEREWOLF_SPECIFICATION.md` and catalog open questions. *(Current Session)* |
| **S1** | Architecture & Integration | Define sync strategy (polling vs realtime), route map, and Game Center isolation without modifying Guess Me! / Growth 100. |
| **S2** | Database & Backend Foundation | Design and implement Werewolf migrations, Eloquent models, and core service classes. |
| **S3** | How to Play & Character Roles | Build How to Play and Character Roles pages with original SVG/verified illustrations and flip-card animations. |
| **S4** | Custom Room & Role Configuration | Build Admin Create Room UI, role distribution recommender, validation rules, and duration settings. |
| **S5** | Guest Joining, Lobby & Spectator | Implement device token identity, nickname persistence, 6-digit room join, rate limiting, lobby, kick, reconnect, and spectator mode. |
| **S6** | Game Initialization & Role Assignment | Implement random role distribution, private role reveal cards, confirm gate, and Minion Werewolf-list notification. |
| **S7** | Automatic Moderator Engine | Build phase state machine, adaptive narration timers, pause/resume/skip/end controls, and Anti-Cheating Neutral UI. |
| **S8** | Core Night Roles | Implement Werewolf, Doctor, Seer collective/individual night turns, tie revotes, and timeout fallbacks. |
| **S9** | Special Night Roles | Implement Cupid, Alpha Wolf, Witch, and Sorcerer turns, interactions, and private notifications. |
| **S10** | Day Discussion & Voting | Implement Day narration, discussion timer, secret weighted voting (Mayor hidden/claimed), sorted results, and tie revotes. |
| **S11** | Elimination & Ability Resolution | Implement full resolution pipeline (Doctor, Alpha, Witch Heal/Poison, Hunter retaliation, Lovers chain). |
| **S12** | Win Condition & Game History | Implement Evil/Good win checks, Final Result screen, and 5-most-recent completed game retention + Admin history viewer. |
| **S13** | UI/UX Refinement & Responsive Design | Polish dark-forest Werewolf theme and verify mobile (`320px–480px`), tablet, and laptop responsiveness. |
| **S14** | Integration Testing & Final QA | End-to-end QA, 100-participant load verification, security checks, and regression verification on existing BYC Growth features. |

---

## 23. Edge Cases

1. **Repeated Tie in Group Night Actions or Day Voting**: Multiple Werewolves/Doctors/Seers or Day voters repeatedly tie on revotes.
2. **All Players Disconnected During Active Turn**: Network drops on active role devices before submission.
3. **Alpha Wolf Targeted by Witch or Hunter / Alpha Already Used**: Alpha conversion window skipped if already used or if Werewolves have no valid target.
4. **Lover Chain Into Hunter Into Another Lover**: Chained eliminations where Hunter dies due to Lover death and retaliates against a different player.
5. **Witch Eliminated by Day Vote With Only Heal Potion Left (No Dead Players)**: Mandatory potion rule conflicts with zero eligible dead targets.
6. **Seer or Sorcerer Has Inspected Every Living Player**: Late-game edge case where no uninspected living target remains for fallback selection.
7. **Admin Refreshes Browser Mid-Game**: Moderator dashboard must reload seamlessly from server state without resetting timers or losing room control.
8. **Player Clears Browser Storage Mid-Game**: Loss of device token requires Admin intervention or recovery handling (cannot rejoin as a new player after start).
9. **100 Concurrent Participants Polling/Submitting**: High-frequency requests during simultaneous Day voting or role reveal confirmation.

---

## 24. Open Questions and Unresolved Decisions

All items below **must NOT be silently invented or implemented** without explicit user approval in or before S1:

### OQ-01: Exact Automatic Role Distribution Formula
1. **Confirmed**: Minimum 7 players; >=1 Werewolf, Villager, Seer, Doctor; Good > Evil initially; Admin can override.
2. **Undecided**: Exact mathematical formula mapping player count $N$ (from 7 up to 100+) to counts of Werewolf, Villager, Seer, Doctor, and optional roles.
3. **Impact**: Determines default balanced templates in Create Room (S4).
4. **Proposed Default**: Tiered scaling table (e.g., ~20–25% Evil, ~75–80% Good, allocating Seer/Doctor per 1.5:1 ratio and filling remaining slots with Villagers + optional roles when toggled).
5. **Status**: *Requires user approval.*

### OQ-02: Default Good-to-Evil Ratio in Recommended Templates
1. **Confirmed**: Initial faction balance must favor Good over Evil (`good_count > evil_count`).
2. **Undecided**: Target percentage/ratio (e.g., 3:1 vs 4:1 Good-to-Evil) as player count scales.
3. **Impact**: Directly affects game length and win-rate balance.
4. **Proposed Default**: Approximately **3:1 to 3.5:1** Good-to-Evil (roughly 22–25% Evil).
5. **Status**: *Requires user approval.*

### OQ-03: Multiple-Role Night Voting — Majority vs Unanimity
1. **Confirmed**: Multiple Werewolves, Doctors, and Seers submit choices individually on their devices; ties trigger a revote.
2. **Undecided**: Whether a non-tied plurality/majority suffices (e.g., 2 vs 1) or unanimous agreement is required.
3. **Impact**: Affects turn completion speed and tie-revote frequency when multiple players share a role.
4. **Proposed Default**: **Simple plurality/majority** (highest vote count wins if not tied); only exact ties trigger a revote.
5. **Status**: *Requires user approval.*

### OQ-04: Repeated Ties During Group Role Selection & Day Voting
1. **Confirmed**: A tie triggers a revote.
2. **Undecided**: Maximum number of revotes before fallback (e.g., after 1 or 2 revotes, does the system pick randomly among tied targets, skip elimination, or let Admin break the tie?).
3. **Impact**: Prevents infinite deadlock loops if players refuse to change votes.
4. **Proposed Default**: Allow **1 revote**; if still tied on the revote, Night group roles fall back to **random selection among tied targets**, and Day voting results in **no elimination** (or Admin tie-break option).
5. **Status**: *Requires user approval.*

### OQ-05: Witch Forced Potion Usage When No Valid Heal Target Exists
1. **Confirmed**: If Witch is eliminated by Day voting and has 1 potion left, she must use it; if both remain, she must use 1; if 0 remain, she dies immediately. Witch cannot heal herself.
2. **Undecided**: What happens if Witch is eliminated by Day voting, Death potion is already used, and **only Heal potion remains—but there are 0 other dead players** to revive.
3. **Impact**: Without a rule, the game could soft-lock waiting for a non-existent Heal target.
4. **Proposed Default**: If only Heal remains and no eligible dead player exists, skip the mandatory Heal step and complete Witch elimination cleanly.
5. **Status**: *Requires user approval.*

### OQ-06: Doctor Protection Interaction With Witch Poison
1. **Confirmed**: Doctor protects against Werewolf kills; Witch has Death (poison) potion.
2. **Undecided**: Whether Doctor protection also blocks Witch poison on the same night, or Witch poison pierces Doctor protection.
3. **Impact**: Changes Night Resolution priority order (S11).
4. **Proposed Default**: **Witch poison bypasses Doctor protection** (standard Werewolf rule: Doctor only heals/blocks Werewolf attacks).
5. **Status**: *Requires user approval.*

### OQ-07: Alpha-Converted Player's Original Role Ability
1. **Confirmed**: Converted player stays alive, keeps `original_role` stored, joins Evil faction, and joins Werewolf decisions.
2. **Undecided**: Whether a converted Seer, Doctor, Witch, Hunter, or Mayor **retains** their original special ability/vote weight or **loses** it and becomes a regular Werewolf.
3. **Impact**: Major balance & turn-engine impact (e.g., whether an Evil Seer/Doctor still gets night turns).
4. **Proposed Default**: Converted player **loses** their Good-role night/special abilities and acts purely as a Werewolf (original role kept for history/audit only).
5. **Status**: *Requires user approval.*

### OQ-08: Public Faction Count Behavior After Secret Alpha Conversion
1. **Confirmed**: Public interface may show `Good faction: X / Evil faction: Y`; Good faction must **not** receive a notification about Alpha conversion, and night narration announces nobody died.
2. **Undecided**: Updating public `Good: X / Evil: Y` immediately after a silent Alpha conversion would indirectly reveal that a conversion occurred!
3. **Impact**: Conflicts with Anti-Cheating / secret conversion rule if displayed live.
4. **Proposed Default**: Display **Total Living Players** publicly during active play, OR update public faction counts only upon actual eliminations (or keep faction counts hidden/static until a death occurs—requires explicit user decision).
5. **Status**: *Requires user approval.*

### OQ-09: Exact Sorcerer and Minion Victory Behavior
1. **Confirmed**: Minion counts as Good, loses if Werewolves win; Sorcerer counts as Evil, Seer sees Sorcerer as Not a Werewolf; Villager victory triggers when "all Werewolves are eliminated".
2. **Undecided**:
   - (a) If all actual Werewolves (Werewolf + Alpha Wolf + converted) are eliminated while **Sorcerer is still alive**, does Good win immediately or must Sorcerer also be eliminated?
   - (b) Does Minion **win** when Good wins, or does Minion only have an Evil-aligned win condition (wants Werewolves to win)?
3. **Impact**: Directly controls end-of-game win check logic in S12.
4. **Proposed Default**: (a) Good wins when all Werewolf-killers (Werewolf, Alpha Wolf, converted) are eliminated (Sorcerer alone cannot kill); (b) Clarify whether Minion wins with Good or loses with Good.
5. **Status**: *Requires user approval.*

### OQ-10: Cupid Timeout Behavior (Resolved)
1. **Confirmed**: Cupid acts before Night 1 with a 2-minute default window, cannot select self, and remains permanently in the Good faction.
2. **Resolved**: On timeout without a valid submission, the system cryptographically randomly selects two distinct eligible living players, **excluding Cupid**, and notifies both Lovers of each other's nicknames only.
3. **Status**: *Confirmed.*

### OQ-17: S12 Win Calculation with Third Faction Evil-Role Lovers
1. **Confirmed**: Third Faction wins when exactly 2 living players remain and both are the active cross-faction Lovers pair; priority order is (1) Third Faction 2-player survival, (2) Good (`evil_count == 0`), (3) Evil (`evil_count >= good_count`).
2. **Undecided**: If a Third Faction Lover retains an Evil killing role (Werewolf / Alpha Wolf), they remain an active nighttime killer even though `current_faction = 'lovers'`. Should `evil_count == 0` trigger a Good victory while a Third Faction Werewolf Lover is still alive and able to kill, or must Third Faction killers also be eliminated/accounted for before Good can win?
3. **Impact**: Prevents premature Good victory in S12 while a Third Faction Werewolf can still hunt.
4. **Status**: *Open for S12 approval.*

### OQ-11: Mayor Claim Interaction
1. **Confirmed**: Mayor has 2 votes hidden, 3 votes after manual one-time reveal; never auto-exposed.
2. **Undecided**: Exact UI placement and allowed timing for the claim (e.g., a button visible only on the Mayor's device during Day Discussion/Voting, triggering a public banner announcement).
3. **Impact**: Affects Day UI and public announcement log (S10).
4. **Proposed Default**: A private **"Reveal Mayor Identity (3 Votes)"** confirmation button on the Mayor's device during Day Discussion/Voting; once clicked, broadcasts a public narration announcement.
5. **Status**: *Requires user approval.*

### OQ-12: Simultaneous Hunter, Lovers, Witch, and Resurrection Effects
1. **Confirmed**: Hunter retaliation resolves before win condition; Lovers chain on any elimination; Witch Heal can revive an eliminated player.
2. **Undecided**: Exact precedence if:
   - Witch heals a Lover—does it prevent the partner Lover's chain death?
   - Multiple Hunters/Witches/Lovers trigger simultaneously (e.g., Witch poisons a Hunter who is also a Lover, or Hunter shoots Witch during Day vote).
   - Hunter timeout if Hunter doesn't pick a target within 60s.
3. **Impact**: Requires deterministic resolution queue in S11.
4. **Proposed Default**: Resolve Night Heal/Protection **before** marking death (so healed Lover never triggers partner death); process Hunter/Witch-retaliation triggers via a deterministic FIFO resolution queue with a 60s window (no-response = skip retaliation).
5. **Status**: *Requires user approval.*

### OQ-13: Whether Self-Voting Is Allowed
1. **Confirmed**: Werewolves cannot vote for themselves during Night victim selection; Witch cannot heal/poison self.
2. **Undecided**: Whether a player may vote for **themselves** during Daytime elimination voting.
3. **Impact**: Validation rule on Day voting UI and backend.
4. **Proposed Default**: Disallow self-voting during Day elimination voting.
5. **Status**: *Requires user approval.*

### OQ-14: Timeout and Disconnected Player Behavior During Active Turn / Day Voting
1. **Confirmed**: Reconnection restores state; Admin sees disconnect notice and can kick; missing night selections trigger role fallbacks.
2. **Undecided**:
   - In Day voting ("all eligible living players must submit a vote before normal voting ends"), what happens if a player is **disconnected** or refuses to vote? Does Day voting have a timeout, and what happens to non-voters (abstain vs random vote)?
   - What happens if **all** players of a night role are disconnected?
3. **Impact**: Prevents a single disconnected phone from freezing the entire 100-player room.
4. **Proposed Default**: Add an optional/default Day Voting timer (e.g., 90s) or Admin "Close Voting" control where disconnected/non-voting players are treated as **Abstain**; night roles with all players disconnected execute the role's timeout fallback when the timer expires.
5. **Status**: *Requires user approval.*

### OQ-15: Maximum Duration & Room Cleanup Policies
1. **Confirmed**: Only 5 most recent completed games are stored; old room codes become unusable after game end.
2. **Undecided**: Auto-expiry/cleanup policy for **abandoned Lobby or paused rooms** that Admin never explicitly ends (e.g., TTL 6–24 hours) and upper bounds on configurable timer durations.
3. **Impact**: Prevents stale rooms from accumulating in MySQL.
4. **Proposed Default**: Cap configurable phase timers (e.g., max 30 min discussion, 10 min role turns) and auto-expire inactive/abandoned uncompleted rooms after **12–24 hours** of inactivity.
5. **Status**: *Requires user approval.*

### OQ-16: Mayor Maximum Count & Seer/Sorcerer Exhausted Target Pool
1. **Confirmed**: Witch, Hunter, Cupid, Alpha Wolf have max 1; other roles support multiple unless stated.
2. **Undecided**: Should `Mayor` also be capped at 1 per game (having multiple 3-vote Mayors may unbalance voting)? And what should Seer/Sorcerer do if all living players have already been inspected?
3. **Impact**: Validation rules in S4 and fallback logic in S8/S9.
4. **Proposed Default**: Cap `Mayor` at **max 1** per game (pending approval); if no uninspected living target remains, Seer/Sorcerer turn auto-completes with an informational notice.
5. **Status**: *Requires user approval.*

---

## 25. Acceptance Criteria

Session S0 is accepted when:
1. `docs/game-center/werewolf/WEREWOLF_SPECIFICATION.md` exists and covers all 25 required sections completely.
2. Every existing system reference matches verified repository files (Laravel 10, guards, `games` permission, `GameStorageService`, `game_states`, no active WebSocket/Echo).
3. All Werewolf requirements (Sections A–N), Mermaid diagrams, S0–S14 roadmap, conceptual data entities, and 16 Open Questions are documented without inventing unresolved rules.
4. Zero application files, migrations, routes, configs, or `BYC_GROWTH_2.0_RULES.md` were modified during S0.
