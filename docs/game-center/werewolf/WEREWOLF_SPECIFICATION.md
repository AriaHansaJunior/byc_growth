# BYC GROWTH — WEREWOLF
# Functional & Technical Requirements Specification (Session S0)

**Document Version:** 1.0 (Session S0 Baseline)  
**Target Platform:** BYC Growth 2.0 (Laravel 10 / PHP 8.1+ / Blade / Vanilla ES Modules / MySQL)  
**Status:** S0–S13 Reconciled Specification — All 18 Open Questions Resolved  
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
   - **Maximum 1 per game**: `Witch`, `Hunter`, `Cupid`, `Mayor`, `Alpha Wolf` (`OQ-16` Resolved).
   - **Multiple allowed**: `Werewolf`, `Villager`, `Seer`, `Doctor`, `Sorcerer`, and `Minion`.
9. **Recommended Distribution Guidance**:
   - System auto-recommends a distribution from the player count using the S4 formula (`OQ-01` Resolved) with at least a **3:1 Good-to-Evil ratio** (`OQ-02` Resolved) and an approximate **1.5 : 1 Seer-to-Doctor ratio**.
   - Admin can manually adjust counts as long as all mandatory validations pass.

---

## 9. Complete Role Specification Matrix

| Role | Category | Faction (Counting) | Seer Inspection Result | Max / Game | Core Ability & Rules | Timeout / Missing Choice Fallback |
|---|---|---|---|---|---|---|
| **Werewolf** | Mandatory | Evil | Werewolf | Multiple | Collectively select 1 victim/night via individual devices after physical discussion. Cannot target self or fellow Werewolves; may accidentally target Sorcerer/Minion. Ties trigger revote. | Random eligible non-Werewolf living player. |
| **Villager** | Mandatory | Good | Not a Werewolf | Multiple | No night action. Participates in Day discussion & secret voting. | N/A |
| **Seer** | Mandatory | Good | Not a Werewolf | Multiple | Inspects 1 player/night (`Werewolf` or `Not a Werewolf`). Alpha Wolf = Werewolf; Sorcerer/Minion/Doctor/Witch/Hunter = Not a Werewolf (unless Alpha-converted). Cannot inspect same player twice. Multiple Seers collectively choose 1 target (tie = revote). | Random eligible uninspected living player. |
| **Doctor** | Mandatory | Good | Not a Werewolf | Multiple | Protects 1 player/night against Werewolf kill. May protect self and may protect same player on consecutive nights. Multiple Doctors collectively choose 1 target (tie = revote). | Random eligible living player. |
| **Witch** | Optional | Good | Not a Werewolf | 1 | Has **1 Heal potion** (same-night protection against the Werewolf attack; cannot heal self, cannot revive already eliminated players, cannot reverse Day-vote elimination) and **1 Death potion** (poison any other living player). Cannot use both in the same night. If eliminated by Day voting and Death potion remains unused, may use Death potion before final elimination (Heal potion cannot be used). | 60s window for Day-vote Death potion; auto-skips on timeout and proceeds with Witch elimination. |
| **Hunter** | Optional | Good | Not a Werewolf | 1 | When eliminated for **any reason** (Werewolf, Day vote, Witch poison, Lovers chain, etc.), may retaliate and kill 1 other player before win condition is checked. If target is a Lover, partner also dies. | 60s window; auto-skips retaliation on timeout (see OQ-12). |
| **Cupid** | Optional | **Good** *(permanent)* | Not a Werewolf | 1 | Acts once before Night 1 (default 2-min window). Selects **2 different other players** as Lovers (cannot select self; any faction mix). Cupid is not part of the Lovers pair and wins with Good. Lovers receive private notification of partner's nickname only (not role/faction). If 1 Lover dies for any reason, the other dies too. | Randomly pairs 2 eligible living players, excluding Cupid. |
| **Mayor** | Optional | Good | Not a Werewolf | 1 | Hidden identity grants **2 votes** during Day voting. May manually reveal identity **once** during `day_discussion` or `day_voting` to increase vote weight to **3 votes**. Alpha-converted Mayor loses privilege (`1` vote). Never auto-exposed in public UI. | N/A (`OQ-11`, `OQ-16` Resolved). |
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

## 24. Open Questions Master Register (S0–S12)

The table below is the single authoritative Open Questions (OQ) register across Sessions S0–S12. Statuses follow four strict values:
- `Resolved` — Explicitly decided and implemented/documented.
- `Superseded` — Replaced by a newer approved decision.
- `Open` — Requires an explicit user decision.
- `Deferred` — Intentionally assigned to a future session.

| OQ ID | Original Question | Session | Current Implementation Behavior | Latest Approved Decision | Final Resolution | Status | Relevant Files & Tests |
|---|---|---|---|---|---|---|---|
| **OQ-01** | Exact automatic role distribution formula ($N=7$ to $100+$) | S0 / S4 | `WerewolfRoleTemplateService` builds balanced templates (~20–25% Evil, 1.5:1 Seer:Doctor) | Explicitly approved | Maintain S4 automatic role distribution formula | **Resolved** | `WerewolfRoleTemplateService.php`, `WerewolfRoomConfigurationTest.php` |
| **OQ-02** | Default Good-to-Evil ratio in recommended templates | S0 / S4 | Enforces `good_count > evil_count`; recommended templates maintain >= 3:1 Good:Evil; custom config editable | Explicitly approved | Default templates maintain >= 3:1 Good:Evil ratio; Admin retains custom override | **Resolved** | `WerewolfRoleTemplateService.php`, `WerewolfRoomConfigurationTest.php` |
| **OQ-03** | Multiple-role night voting: majority vs unanimity | S0 / S8 / S9 | Simple plurality/majority; exact ties trigger revote | Explicitly approved | Plurality wins (highest vote count); ties trigger revote | **Resolved** | `WerewolfPackService.php`, `WerewolfSpecialRoleService.php`, `WerewolfPackAndAlphaTest.php` |
| **OQ-04** | Repeated ties during group role selection & Day voting | S0 / S8 / S10 | Ties trigger revote until a single highest vote-getter emerges (no random tie-break) | Explicitly approved | Revote continues until one highest vote-getter emerges; no random tie-break | **Resolved** | `WerewolfDayVotingService.php`, `WerewolfPackService.php`, `WerewolfDayVotingTest.php` |
| **OQ-05** | Witch Day-vote elimination potion exception | S0 / S9 / S11 | Unused Death Potion usable during 60s Day-vote window (`OQ-12`); Heal blocked | Explicitly approved | Heal is same-night only; unused Death Potion usable once before Day-vote elimination | **Resolved** | `WerewolfSpecialRoleService.php`, `WerewolfEliminationService.php`, `WerewolfEliminationTest.php` |
| **OQ-06** | Doctor protection interaction with Witch poison | S0 / S9 / S11 | Witch poison bypasses Doctor protection in `computeNightActionSummary()` | Explicitly approved | Doctor protects only against Werewolf attacks; Witch Poison kills Doctor-protected targets | **Resolved** | `WerewolfSpecialRoleService.php`, `WerewolfSpecialRolesTest.php` |
| **OQ-07** | Alpha-converted player's original role ability | S0 / S8 / S9 / S11 | Converted player loses original special-role ability and Mayor weight (`1` vote), joins pack, keeps `original_role`/`original_faction` history | Explicitly approved | Alpha-converted players lose original special-role abilities and act as Werewolves | **Resolved** | `WerewolfPackService.php`, `WerewolfSpecialRoleService.php`, `WerewolfDayVotingService.php`, `WerewolfPackAndAlphaTest.php`, `WerewolfSpecialRolesTest.php` |
| **OQ-08** | Public faction count behavior after secret Alpha conversion | S0 / S8 / S11 | Live player `play/state` hides Good/Evil/Lovers counts during active play | Explicitly approved | Good, Evil, and Lovers counts remain hidden during active play to protect secret Alpha conversion | **Resolved** | `WerewolfModeratorService.php`, `WerewolfVictoryTest.php` |
| **OQ-09** | Exact Sorcerer and Minion victory behavior | S0 / S12 | Sorcerer counts as `evil` (wins with Evil, not a killing threat); Minion counts as `good` (wins with Good, loses when Evil wins) | Explicitly approved | Sorcerer wins with Evil; Minion counts Good, wins with Good, loses when Evil wins | **Resolved** | `WerewolfVictoryService.php`, `WerewolfVictoryTest.php` |
| **OQ-10** | Cupid timeout behavior | S0 / S9 | 120s window before Night 1; random 2 non-Cupid living players paired on timeout | Explicitly approved | 120s timeout randomly pairs 2 distinct eligible non-Cupid players | **Resolved** | `WerewolfSpecialRoleService.php`, `WerewolfSpecialRolesTest.php` |
| **OQ-11** | Mayor claim interaction & vote weight | S0 / S10 | Private one-time reveal in `day_discussion` / `day_voting`; hidden=2, revealed=3, Alpha-converted=1 | Explicitly approved | Manual one-time reveal in `day_discussion`/`day_voting` (2->3 votes; 1 if converted) | **Resolved** | `WerewolfDayVotingService.php`, `WerewolfDayVotingTest.php` |
| **OQ-12** | Simultaneous Hunter, Lovers, Witch effects & timeouts | S0 / S11 | Night protection checked before death; Hunter & Witch Day-vote Potion each have 60s auto-skip; polling does not bump `state_version` | Explicitly approved | 60s timeout + auto-skip for Hunter & Witch Day-vote Potion; protection evaluated before death | **Resolved** | `WerewolfEliminationService.php`, `WerewolfEliminationTest.php` |
| **OQ-13** | Whether self-voting is allowed | S0 / S10 | Server-side validation rejects self-voting (`422`) | Explicitly approved | Self-voting disallowed during Day voting | **Resolved** | `WerewolfDayVotingService.php`, `WerewolfDayVotingTest.php` |
| **OQ-14** | Timeout & disconnected player behavior during Day voting | S0 / S10 | Non-voters/disconnected abstain on timeout; 0 votes = `no_elimination_abstain`; ties revote cleanly | Explicitly approved | Non-voters abstain on timeout; 0 votes = no elimination; ties revote | **Resolved** | `WerewolfDayVotingService.php`, `WerewolfDayVotingTest.php` |
| **OQ-15** | Maximum duration & room cleanup / 5-game retention | S0 / S13 | `WerewolfRoomCleanupService` + `werewolf:cleanup-rooms` (daily 03:00 `withoutOverlapping()`, `--dry-run` & `--chunk=50`) | Explicitly approved | 48h human-inactivity waiting TTL -> `expired`, 7d grace -> delete; per-owner (`created_by_user_id`) latest 5 + 30d history age retained; active rooms protected | **Resolved** | `WerewolfRoomCleanupService.php`, `CleanupWerewolfRooms.php`, `Kernel.php`, `WerewolfRoomLifecycleTest.php` |
| **OQ-16** | Mayor maximum count & exhausted Seer/Sorcerer target pool | S0 / S4 / S9 | `mayor` enforced in `SINGLE_MAX_ROLES` (max 1 per room); exhausted inspection pools handled safely | Explicitly approved | Maximum 1 Mayor per room | **Resolved** | `WerewolfRoleTemplateService.php`, `WerewolfRoomConfigurationTest.php` |
| **OQ-17** | S12 win calculation with Third Faction Evil-role Lovers | S8 / S12 | `WerewolfVictoryService` separates victory faction counts from `isActiveKillingThreat()` | Explicitly approved | Third Faction active killers block Good victory without adding to Evil count | **Resolved** | `WerewolfVictoryService.php`, `WerewolfVictoryTest.php` |
| **OQ-18** | Witch Heal interaction with Alpha Wolf conversion | S9 / S11 / S12 | `computeNightActionSummary()` prevents death while preserving `is_alpha_converted = true` & `current_faction = 'evil'` | Explicitly approved (**Option B**) | Witch Heal prevents death but does NOT cancel Alpha Wolf conversion | **Resolved** | `WerewolfSpecialRoleService.php`, `WerewolfPackService.php`, `WerewolfSpecialRolesTest.php` |

---

### Detailed OQ Notes

#### OQ-01 to OQ-14, OQ-16 to OQ-18 (All Resolved)
- **OQ-01 / OQ-02**: Maintain S4 automatic role distribution formula and at least a **3:1 Good-to-Evil ratio** on recommended templates; Admin retains custom configuration override.
- **OQ-03 / OQ-04**: Plurality wins (highest vote count); exact ties trigger revotes until one highest vote-getter emerges, with no random tie-break.
- **OQ-05**: Witch Heal is same-night protection only; if Witch is eliminated by Day voting and Death Potion is unused, Witch may use Death Potion during a 60s window before final elimination.
- **OQ-06**: Doctor protects only against Werewolf attacks; Witch Poison still eliminates a Doctor-protected target.
- **OQ-07**: Alpha-converted players keep `original_role` and `original_faction` history, switch `current_faction` to `evil`, join Werewolf decisions, and lose original special-role abilities (including Mayor voting weight, dropping to `1`).
- **OQ-08**: Live Good, Evil, and Lovers counts are hidden from players during active play to protect secret Alpha conversion.
- **OQ-09**: Sorcerer wins with Evil; Minion counts as Good (`good_count`), wins with Good, and loses when Evil wins.
- **OQ-10**: Cupid acts before Night 1 (120s window); timeout randomly pairs 2 distinct eligible non-Cupid players.
- **OQ-11**: Mayor has 2 votes hidden, 3 votes after one-time manual reveal during `day_discussion` or `day_voting`, and 1 vote if Alpha-converted.
- **OQ-12**: Hunter Retaliation and Witch Day-vote Death Potion each have a 60s window with automatic skip on timeout; Night protection is evaluated before marking death; repeated polling without state change does not bump `state_version`.
- **OQ-13**: Self-voting is disallowed and rejected server-side.
- **OQ-14**: On Day voting timeout, non-voters/disconnected players abstain (`no_elimination_abstain` if 0 votes cast; ties trigger fresh revote).
- **OQ-16**: Maximum **1 Mayor** per room (`SINGLE_MAX_ROLES`).
- **OQ-17**: Third Faction (`lovers`) active killing threats (`werewolf`, `alpha_wolf`, `is_alpha_converted`, or non-converted `witch` with unused Death Potion) block premature Good victory without counting toward Evil parity.
- **OQ-18 (Authoritative Project Rule — Option B)**: **Witch Heal prevents death but does not cancel Alpha Wolf Conversion.** When a player is simultaneously targeted by Werewolves, selected for Alpha Wolf conversion, and protected by Witch Heal, the target survives (`participation_status = 'alive'`), remains converted (`is_alpha_converted = true`, `current_faction = 'evil'`), joins the Werewolf hunting group, keeps `original_role` and `original_faction` history, and loses original special-role abilities. *(Project-specific approved rule; not claimed as universal across external Werewolf variants.)*

#### OQ-15 (Resolved in S13)
- **Waiting-Room Expiration (`48h TTL`)**: Unstarted `waiting` rooms (`started_at === null`, `current_phase === 'lobby'`) with no human activity (`room.created_at`, `room.updated_at`, `participants.created_at`) for **48 hours** are marked `status = 'expired'` and logged via `room_expired`. Automatic polling and heartbeats (`last_activity_at`) are excluded so idle browser tabs do not keep abandoned rooms alive.
- **Expired-Room Grace Period (`7 days`)**: Rooms in `status = 'expired'` (`started_at === null`) are retained for **7 days** as a recovery window, then permanently deleted via `cascadeOnDelete`.
- **Active-Room Protection**: Active (`status = 'active'`), paused, disconnected-player, or unresolved rooms (pending Witch/Hunter/Lovers/Night/Day resolution, or inactive moderator) are never expired or deleted automatically.
- **Completed-Game Retention (Per-Owner Latest 5 + 30-Day Age Floor)**: Scoped per `created_by_user_id`. Retains the **5 most recent completed games** per owner (`status = 'completed'`, `completed_at !== null`, `winning_faction !== null`, ordered by `completed_at DESC, id DESC`) **and** all completed games finished within the last **30 days**. Only completed games outside the owner's latest 5 **and** older than 30 days are pruned via chunked `DB::transaction` + `lockForUpdate()`.
- **Scheduled Execution & Dry-Run**: `php artisan werewolf:cleanup-rooms` supports `--dry-run` (zero DB mutations) and `--chunk=50`, scheduled **daily at 03:00** with `withoutOverlapping()` in `app/Console/Kernel.php`. Individual deletion failures are logged without aborting remaining candidates.

---

## 25. Acceptance Criteria

Session S0 is accepted when:
1. `docs/game-center/werewolf/WEREWOLF_SPECIFICATION.md` exists and covers all 25 required sections completely.
2. Every existing system reference matches verified repository files (Laravel 10, guards, `games` permission, `GameStorageService`, `game_states`, no active WebSocket/Echo).
3. All Werewolf requirements (Sections A–N), Mermaid diagrams, S0–S14 roadmap, conceptual data entities, and 16 Open Questions are documented without inventing unresolved rules.
4. Zero application files, migrations, routes, configs, or `BYC_GROWTH_2.0_RULES.md` were modified during S0.
