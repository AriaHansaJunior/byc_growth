# BYC GROWTH — WEREWOLF
# Architecture Documentation (Session S1)

**Document Version:** 1.0 (Session S1)  
**Functional Baseline:** [WEREWOLF_SPECIFICATION.md](file:///c:/laragon/www/byc_growth/docs/game-center/werewolf/WEREWOLF_SPECIFICATION.md)  
**Global Rules:** [BYC_GROWTH_2.0_RULES.md](file:///c:/laragon/www/byc_growth/BYC_GROWTH_2.0_RULES.md)

---

## 1. Module Overview

The **Werewolf** module is an isolated, room-based social deduction game hosted inside the BYC Growth **Game Center**. Unlike **Guess Me!** (`game1`) and **BYC Growth 100** (`game2`), which are shared-screen, team-scored games, Werewolf supports **multiple independent rooms**, **passwordless Guest Players** using individual devices, **server-authoritative secret role isolation**, and an **Automated Moderator Engine** overseen by an Admin host.

---

## 2. Existing Architecture Integration

Werewolf integrates into BYC Growth 2.0 at two controlled entry points without altering shared game logic:

- **Member Game Center** (`resources/views/user/game-center.blade.php`): Adds a dedicated Werewolf card linking to `werewolf.member.index` (`/game-center/werewolf`).
- **Admin Game Center** (`resources/views/admin/games.blade.php`): Adds a dedicated Werewolf card linking to `werewolf.admin.index` (`/admin/games/werewolf`).
- **Layouts Reused**:
  - Member views extend `layouts.app` (preserving public navigation, footer, and `DenyAdminOnUserRoutes` isolation).
  - Admin views extend `layouts.admin` (preserving admin topbar, `games` permission visibility, and `#admin-confirm-modal`).

---

## 3. Directory Structure

```text
app/
├── Http/Controllers/GameCenter/Werewolf/
│   ├── WerewolfMemberController.php      # Guest/Member landing & player entry
│   └── WerewolfAdminController.php       # Admin moderator entry & controls
├── Models/Werewolf/                      # (S2+) Isolated Eloquent models
└── Services/Werewolf/                    # (S2+) Moderator, role, & resolution services

resources/
├── views/
│   ├── game-center/werewolf/
│   │   └── index.blade.php               # Member Werewolf landing page
│   └── admin/game-center/werewolf/
│       └── index.blade.php               # Admin Werewolf landing page
├── css/byc-growth/game-center/werewolf/
│   └── werewolf.css                      # Scoped dark-forest Werewolf styles
└── js/components/game-center/werewolf/   # (S3+) Modular Werewolf client scripts

docs/game-center/werewolf/
├── WEREWOLF_SPECIFICATION.md             # S0 functional & technical spec
└── ARCHITECTURE.md                       # S1 architecture reference
```

All files strictly adhere to the **1,000-line maximum** rule in `BYC_GROWTH_2.0_RULES.md`.

---

## 4. Route Architecture

```mermaid
flowchart LR
    U["User / Guest Browser"] -->|"deny.admin"| WM["GET /game-center/werewolf (werewolf.member.index)"]
    A["Admin Browser (/admin-ganteng)"] -->|"auth:admin + admin + admin.permission:games"| WA["GET /admin/games/werewolf (werewolf.admin.index)"]
    WM --> MC["WerewolfMemberController@index"]
    WA --> AC["WerewolfAdminController@index"]
```

- **Member Routes**: Wrapped in `deny.admin` middleware (`DenyAdminOnUserRoutes`), requiring **no user account login** (`web` guard optional/not required for guest play).
- **Admin Routes**: Protected by `['auth:admin', 'admin', 'admin.permission:games']`, ensuring only authenticated Administrators with the `games` permission (plus Super Admins and Root Owners) can access moderator routes.
- **No Coupling to Existing Game Routes**: Werewolf routes are never placed under `/game/update-score`, `/game/assign-round-points`, `/game/reset`, or `/final`.

---

## 5. Controller and Service Boundaries

- `WerewolfMemberController`: Handles all public/guest Werewolf pages and (in later sessions) guest join, player state sync, role confirmation, night action submission, and daytime voting.
- `WerewolfAdminController`: Handles all admin moderator pages and (in later sessions) room creation, lobby management, game start, pause/resume/skip/kick/end controls, and the 5-game history viewer.
- **Future Service Layer (`App\Services\Werewolf\*`)**: Separated by responsibility (e.g., room lifecycle, role distribution/assignment, automated moderator state machine, night/elimination resolution, and history archival) rather than reusing `GameStorageService`.

---

## 6. Member and Admin Access

- **Admin Guard Separation**: Because `DenyAdminOnUserRoutes` blocks active `admin` sessions from opening user-portal routes, Admins access Werewolf strictly through `/admin/games` -> `/admin/games/werewolf`.
- **Permission Reuse**: Uses the existing `games` permission key in `User::AVAILABLE_PERMISSIONS`. An admin without `games` permission receives HTTP 403 (JSON) or a redirect to `admin.dashboard` with an access-denied flash message.
- **Role Protection**: Root Owner, Super Admin, and Admin hierarchy rules in `App\Models\User` remain completely untouched.

---

## 7. Game Session Isolation

Existing `game_states` enforces a `unique` constraint on `game_id` (1 global row per game), and `teams` / `game_scores` aggregate points across `game1` and `game2` for `/final`.

Werewolf **never** writes to `games`, `teams`, `game_rounds`, `game_answers`, `game_states`, or `game_scores`. Every Werewolf room will own its own independent room record, participant list, phase timer, action submissions, and event log in dedicated `werewolf_*` tables (introduced in S2).

---

## 8. Public and Private State Separation

```mermaid
flowchart TD
    DB["Server Authoritative Room State"] --> Filter{"Authorize Caller"}
    Filter -->|"Guest Device Token"| PublicPlusPrivate["Public Room State + Caller Own Role & Active Turn Controls Only"]
    Filter -->|"Spectator / Eliminated"| PublicOnly["Public Room State + Narration + Alive/Dead Status Only"]
    Filter -->|"Admin Moderator (games perm)"| ModeratorView["Full Moderator View (Lobby, Connections, Roles, Logs)"]
```

- **Zero Client-Side Secret Leakage**: Other players' roles, night targets, and voter identities are **never** serialized into Blade `@json()` props, HTML `data-*` attributes, or general polling payloads.
- **Neutral Waiting Presentation**: During any night/special turn, inactive player responses return an identical neutral phase payload (`active_turn: false`, general narration only).

---

## 9. Realtime Communication Recommendation

### Evaluation of Options

| Criterion | 1. Adaptive Short Polling | 2. Server-Sent Events (SSE) | 3. WebSockets (Reverb / Pusher) |
|---|---|---|---|
| **Hosting Compatibility** | **High** — works on standard PHP/Apache/Nginx/Laragon/shared hosting with zero extra daemons. | **Medium-Low** — holds long-lived PHP-FPM workers open; 100 players can exhaust PHP worker pools. | **Low (Currently)** — requires persistent Node/Reverb daemon or paid Pusher plan; not installed. |
| **100-Player Load** | Predictable with lightweight state-version (`state_version` / `ETag`) checks and 304/minimal JSON responses. | Risk of PHP-FPM worker starvation at 100+ concurrent open connections. | Best raw throughput, but requires separate WebSocket server & queue worker (`QUEUE_CONNECTION=sync` currently). |
| **Reconnection & Mobile** | **Excellent** — stateless HTTP requests recover seamlessly after mobile sleep/network switch. | Moderate — browsers auto-reconnect, but proxy timeouts often drop streams. | Requires Echo/Pusher reconnect + private channel auth handshake. |
| **Private Role Security** | **Simple & Strict** — every poll authenticates `device_token` per request and returns only caller-authorized data. | Needs per-user stream or separate fetch for private data. | Needs private-channel auth (`BroadcastServiceProvider`) per room/player. |

### Recommendation: **Adaptive Short Polling with State-Version Delta Checks**
- **Mechanism**: Clients poll a lightweight room-state endpoint every **1.5s–2.5s** during active action/voting turns and **4s–5s** during passive narration/discussion, sending their `last_state_version` (or `If-None-Match` ETag) + `device_token`. When unchanged, the server returns an ultra-lightweight `304` / `{ unchanged: true }` response; when changed, it returns the caller's scoped public + private state.
- **Trade-offs**: Slight 1–2s propagation latency compared to WebSockets, which is well within Werewolf's real-life-assisted turn cadence (15s–60s–5m windows). If future hosting upgrades to a persistent WebSocket daemon (Laravel Reverb / Pusher), the polling transport layer can be swapped behind a frontend `WerewolfSync` interface without changing game logic.

---

## 10. Security Boundaries

- **Guest Identity**: High-entropy random `device_token` stored in browser storage and verified server-side per room.
- **Rate Limiting**: Throttle room-join attempts (6-digit code) to prevent brute-force room discovery.
- **Server-Side Turn Validation**: Reject submissions if phase mismatch, timer expired, room paused, player eliminated/spectator, or role mismatch.
- **Admin Routes**: Enforced via `auth:admin`, `admin`, and `admin.permission:games` with CSRF tokens.
- **XSS Protection**: All guest nicknames escaped with Blade `{{ }}` and DOM `textContent`.

---

## 11. Frontend Architecture

- Vanilla JavaScript ES Modules under `resources/js/components/game-center/werewolf/`, registered in `resources/js/app.js` when interactive features begin in S3+.
- Reuses existing `api.js` (`postJson`) and `dialog.js` (`showGameAlert`) where appropriate, without modifying `guess-me.js`, `growth-100.js`, or `universal-game.js`.

---

## 12. CSS Isolation Strategy

- All Werewolf styling lives in `resources/css/byc-growth/game-center/werewolf/werewolf.css`, imported at the end of `resources/css/app.css`.
- Global `:root` tokens in `variables.css` are **never modified**.
- Werewolf uses scoped custom properties inside `.ww-theme` / `.gc-card--werewolf` (dark maroon `#4a1c24`, dark espresso brown `#2c1d18`, deep forest obsidian `#111a15`, warm parchment `#f4efe2`) to deliver a darker forest atmosphere while maintaining BYC Growth typography (`Manrope`, `DM Sans`).

---

## 13. Future Database Integration (S2+) & Faction Separation

Session S2 implemented 6 dedicated `werewolf_*` tables (`werewolf_rooms`, `werewolf_participants`, `werewolf_role_assignments`, `werewolf_actions`, `werewolf_event_logs`, `werewolf_lovers`) along with Eloquent models in `App\Models\Werewolf\*` and persistence repositories in `App\Services\Werewolf\*`, completely decoupled from `games`, `teams`, `game_states`, and `game_scores`. Full schema details are documented in [DATA_MODEL.md](file:///c:/laragon/www/byc_growth/docs/game-center/werewolf/DATA_MODEL.md).

### Separation of Faction, Pack Membership & Abilities
- **Original Role & Faction** (`werewolf_role_assignments`): Immutable record of each player's assigned role (`werewolf`, `alpha_wolf`, `sorcerer`, `cupid`, etc.) and initial faction (`good` / `evil`).
- **Current Victory Faction** (`werewolf_participants.current_faction`): Supports `good`, `evil`, and `lovers` (Third Faction formed only on Good + Evil Cupid pairing). Cupid always remains `good`.
- **Werewolf Hunting-Group Membership** (`WerewolfPackService::isPackMember`): Determined strictly by `original_role in ['werewolf', 'alpha_wolf']` or `is_alpha_converted = true` — **never** by `current_faction` alone. Thus a Third Faction Werewolf Lover (`current_faction = 'lovers'`) remains in the hunting pack, while a Sorcerer (`evil` or `lovers`) never joins the pack.
- **Private Faction Boundaries**: Public polling and lobby responses never expose `current_faction`, Third Faction membership, or Lovers pairings.
- **Victory Evaluation & Completion Boundary (S12)**: `WerewolfVictoryService` evaluates victory strictly after S11 `night_resolution` and `day_resolution` complete (never while Witch Day-vote Death Potion, Hunter Retaliation, or Lovers chain deaths remain pending), separating faction victory counts from active killing-threat evaluation (`OQ-17`). Upon completion (`status = 'completed'`, `winning_faction`, `result_summary`, `completed_at`), all gameplay action endpoints and moderator phase advancements are blocked server-side, while public-safe completion results remain readable without leaking private roles or Lovers pairs.

---

## 14. S0–S14 Dependency Mapping

- **S0** (Spec) → **S1** (Architecture, Routes, Landing Shells) → **S2** (DB & Core Models) → **S3** (How to Play & Character Roles) → **S4** (Admin Room Config) → **S5** (Guest Join, Lobby, Spectator) → **S6** (Role Reveal) → **S7** (Moderator Engine & Neutral UI) → **S8** (Core Night Roles) → **S9** (Special Night Roles) → **S10** (Day Discussion & Voting) → **S11** (Elimination & Ability Chains) → **S12** (Win Conditions & 5-Game History) → **S13** (Responsive & Visual Polish) → **S14** (QA & Regression).

---

## 15. Technical Risks and Limitations

1. **100-Participant Polling Burst**: Mitigated via `state_version` short-circuiting and lightweight indexed queries in S2/S7.
2. **Timer Drift Across Devices**: Server stores authoritative `expires_at` UTC/Asia/Jakarta timestamps; clients render countdowns relative to server time.
3. **Browser Storage Loss**: Clearing localStorage mid-game drops the `device_token`; Admin Moderator Kick/recovery handles edge cases cleanly.
4. **Open Questions Master Register (S0–S13 Finalized)**: All 18 OQs (`OQ-01`–`OQ-18`) are **Resolved** in `WEREWOLF_SPECIFICATION.md`. S13 resolves `OQ-15` via `WerewolfRoomCleanupService` and `php artisan werewolf:cleanup-rooms` (scheduled `dailyAt('03:00')->withoutOverlapping()`): 48h human-inactive waiting rooms -> `expired` (7-day grace -> delete), per-owner (`created_by_user_id`) latest 5 completed games + 30-day minimum history age retained, and active/unresolved rooms strictly protected.
