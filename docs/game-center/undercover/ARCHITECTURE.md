# BYC GROWTH — UNDERCOVER
# Architecture Documentation (Session S2)

**Document Version:** 1.0 (Session S2)  
**Functional Baseline:** [UNDERCOVER_SPECIFICATION.md](./UNDERCOVER_SPECIFICATION.md)  
**Visual Design System:** [DESIGN_SYSTEM.md](./DESIGN_SYSTEM.md)  
**Global Rules:** [BYC_GROWTH_2.0_RULES.md](../../../BYC_GROWTH_2.0_RULES.md)

---

## 1. Undercover Module Boundaries

UNDERCOVER is an isolated social-deduction word game module under **BYC GROWTH**. It reuses BYC GROWTH's Laravel application shell, layouts (`layouts.app`, `layouts.admin`), and middleware conventions while keeping all Undercover routes, controllers, views, styles, SVG assets, and future services/models completely separate from Werewolf, Guess Me!, and BYC Growth 100.

- **Allowed Reuse:** Layouts, Game Center card structure, `deny.admin` guest isolation, `auth:admin` + `admin` + `admin.permission:games` authorization stack, and Vite asset bundling.
- **Forbidden Coupling:** Importing Werewolf services, sharing Werewolf role/voting/elimination logic, sharing Werewolf database tables, or modifying Guess Me! / BYC Growth 100.

---

## 2. Member Portal (Implemented in S2)

- **Route:** `GET /game-center/undercover` (`undercover.member.index`)
- **Controller:** `App\Http\Controllers\GameCenter\Undercover\UndercoverMemberController@index`
- **View:** `resources/views/game-center/undercover/index.blade.php` (extends `layouts.app`)
- **Purpose:** Introduces Undercover under the **BYC GROWTH** parent brand, explains secret word deduction, previews base roles, and displays a static disabled room-join placeholder (room joining is planned for S6).

---

## 3. Admin Host Portal (Implemented in S2)

- **Route:** `GET /admin/games/undercover` (`undercover.admin.index`)
- **Controller:** `App\Http\Controllers\GameCenter\Undercover\UndercoverAdminController@index`
- **View:** `resources/views/admin/games/undercover/index.blade.php` (extends `layouts.admin`)
- **Purpose:** Establishes the non-player Host hub with clear coming-soon entry points for Word Pair Management (S4), Create Room & Setup (S5), and Room & Lobby Control (S5–S6).

---

## 4. Route Structure

```mermaid
flowchart LR
    U["Guest / Member Browser"] -->|"deny.admin"| UM["GET /game-center/undercover (undercover.member.index)"]
    A["Admin Browser"] -->|"auth:admin + admin + admin.permission:games"| UA["GET /admin/games/undercover (undercover.admin.index)"]
    UM --> MC["UndercoverMemberController@index"]
    UA --> AC["UndercoverAdminController@index"]
```

- **Implemented in S2:** Entry-point routes (`undercover.member.index`, `undercover.admin.index`) only.
- **Planned (S4–S13):** Word Pair CRUD, Room Creation, Guest Join, Secret Card Reveal, Round/Clue progression, Voting, Elimination, Mr. White Guessing, and Final Results.

---

## 5. Controller & View Structure

- `app/Http/Controllers/GameCenter/Undercover/UndercoverMemberController.php` *(S2)*
- `app/Http/Controllers/GameCenter/Undercover/UndercoverAdminController.php` *(S2)*
- `resources/views/game-center/undercover/index.blade.php` *(S2)*
- `resources/views/admin/games/undercover/index.blade.php` *(S2)*
- Integrated into `resources/views/user/game-center.blade.php` and `resources/views/admin/games.blade.php` *(S2)*.

---

## 6. Service-Layer Plan & Implemented Services

- **Implemented in S4:**
  - `App\Services\Undercover\WordPairManagementService`: Custom word pair creation/editing, normalization validation, and non-destructive activation/deactivation.
  - `App\Services\Undercover\WordPairSelectionService`: Manual selection (active pairs, reuse allowed), Random selection (category/difficulty filtered, Room-scoped reuse avoidance with Host exhaustion notice), and immutable `undercover_games` snapshot builder.
  - `App\Http\Controllers\GameCenter\Undercover\UndercoverWordPairController`: Admin CRUD, search/filter/pagination (`/admin/games/undercover/word-pairs`).
  - `Database\Seeders\UndercoverWordPairSeeder`: Idempotent 60-pair Indonesian built-in catalog.

- **Implemented in S5:**
  - `App\Services\Undercover\RoleConfigurationService`: Server-side Base Role & Special Modifier validation (including joint Civilian/Undercover eligibility for Joy Fool + Mr. Meme and 2-slot Lovers capacity) + advisory composition helper.
  - `App\Services\Undercover\RoomCreationService`: Atomic `DB::transaction` creating `undercover_rooms` (unique 6-digit `room_code`, Host ownership), initial `undercover_games` (configuration + Word Pair snapshot), `undercover_game_role_configs`, and `room_created` event log.
  - `App\Http\Controllers\GameCenter\Undercover\UndercoverRoomController`: Admin Create Room form, Random Word Pair preview, Store, and Room Created confirmation with Host ownership check (`assertHostOwnsRoom`).

- **Implemented in S6:**
  - `App\Services\Undercover\UndercoverLobbyService`: Multi-device guest join under `lockForUpdate()`, 64-hex cryptographically secure device token (`X-Undercover-Token` header, `uc_device_token_{roomCode}` client key) stored strictly as SHA-256 `device_token_hash`, seamless reconnection without duplicate rows, `10s` heartbeat / `30s` disconnect timeout, `4s` player lobby polling / `3s` admin lobby polling, non-destructive leave, and Host kick with token invalidation.
  - Member routes (`deny.admin`): `POST /game-center/undercover/join` (`throttle:undercover-join`), `GET /game-center/undercover/rooms/{roomCode}/lobby`, `GET .../lobby/state`, `POST .../heartbeat`, `POST .../leave` (`throttle:undercover-token`).
  - Admin routes (`auth:admin`, `admin`, `admin.permission:games` + `assertHostOwnsRoom`): `GET /admin/games/undercover/rooms/{room}/lobby`, `GET .../lobby/status`, `POST .../players/{player}/kick`.

- **Implemented in S7:**
  - `App\Services\Undercover\GameInitializationService`: Transactional Start Game (`lockForUpdate()` on Room & Game), idempotent one-time initialization, cryptographically secure Fisher–Yates shuffle (`random_int()`), narrowest-eligibility modifier allocation (`Joy Fool -> Mr. Meme -> Lovers -> Revenger -> Ghost`), `UndercoverGameParticipant`, `UndercoverRoleAssignment`, and `UndercoverLover` persistence, transitioning Game to `secret_card_reveal`.
  - `App\Services\Undercover\SecretCardService`: Strict `X-Undercover-Token` per-player card retrieval (hiding `base_role` from Civilian/Undercover, omitting words from Mr. White, exposing `lovers_partner` solely to the two Lovers), idempotent `card_confirmed_at` confirmation, and automatic `role_reveal_completed` phase gate once all participants confirm.
  - Member routes (`deny.admin`): `GET /game-center/undercover/rooms/{roomCode}/card`, `GET .../my-card`, `POST .../my-card/confirm`.
  - Admin route (`auth:admin`, `admin`, `admin.permission:games`): `POST /admin/games/undercover/rooms/{room}/start`.

- **Implemented in S8:**
  - `App\Services\Undercover\RoundProgressionService`: Transactional Round initialization (`lockForUpdate()`), Fisher–Yates speaking order (`random_int()`) excluding Mr. White from position #1 in Round 1 (and allowing all living speakers in Round 2+, excluding eliminated players/Ghosts while keeping living Mr. Meme), Host-controlled Clue Turn completion (`clue_turn_completed` in `undercover_actions`), private `my_mr_meme_instruction` flag on the Mr. Meme player's turn only, and offline Discussion Phase (`clue_completed` -> `discussion` -> `ready_for_voting` handoff for S9).
  - Member routes (`deny.admin`): `GET /game-center/undercover/rooms/{roomCode}/play`, `GET .../play/state` (`throttle:undercover-token`).
  - Admin routes (`auth:admin`, `admin`, `admin.permission:games` + `assertHostOwnsRoom`): `POST .../rounds/start`, `POST .../rounds/complete-turn`, `POST .../rounds/end-clue`, `POST .../rounds/start-discussion`, `POST .../rounds/end-discussion`.

- **Implemented in S9:**
  - `App\Services\Undercover\VotingResolutionService`: Transactional private voting (`lockForUpdate()`), server-enforced max `60s` deadline (`config('undercover.voting_duration_seconds')`, lazy finalization via `finalizeIfDeadlineExpired()` on `playState` / `lobby` / `lobbyStatus` / `closeVoting` without background cron dependency, while late `submitVote()` is strictly rejected against server `deadline_at`), Ghost-inclusive voter eligibility, living-only candidate validation, self-vote prohibition, abstention tracking, single `revote` (Attempt 2) restricted to tied-highest candidates while preserving Attempt 1 votes, and handoff to `ready_for_elimination` (S10) or `ready_for_next_round` without executing eliminations.
  - Member route (`deny.admin`): `POST /game-center/undercover/rooms/{roomCode}/vote` (`throttle:undercover-token`).
  - Admin routes (`auth:admin`, `admin`, `admin.permission:games` + `assertHostOwnsRoom`): `POST .../voting/start`, `POST .../voting/close`.

- **Planned (S10–S12, Not Yet Implemented):**
  - `EliminationChainService` *(S10)*
  - `MrWhiteGuessService` & `VictoryScoringService` *(S11–S12)*

---

## 7. Frontend Asset Structure & CSS Isolation

- **CSS:** `resources/css/byc-growth/undercover/` (`variables.css`, `typography.css`, `components.css`, `cards.css`, `responsive.css`), imported in `resources/css/app.css`.
- **Namespace Isolation:** All Undercover tokens use `--uc-*` and all styles are scoped under `.uc-theme` / `.uc-page`, ensuring zero impact on Werewolf, Guess Me!, BYC Growth 100, or global BYC GROWTH styles.
- **SVGs:** `public/assets/images/undercover/{brand,roles,modifiers}/`.
- **JS (Planned S5+):** `resources/js/components/game-center/undercover/` (not yet created in S2).

---

## 8. BYC GROWTH Brand Hierarchy

Mandatory brand hierarchy across all Undercover pages:
- **Parent Brand:** **BYC GROWTH** (official `public/assets/images/byc-logo.png`, clearly visible in `.uc-brand-lockup` and `.uc-brand-footer`).
- **Game Identity:** **UNDERCOVER** — *"A Social Deduction Game by BYC GROWTH"* (`BYC GROWTH presents UNDERCOVER`).
- Main website branding remains completely unchanged.

---

## 9. Middleware & Authorization Boundaries

- **Member/Guest Entry:** Wrapped in `deny.admin`, allowing passwordless guest access while blocking admin sessions from acting as players on member routes.
- **Admin Host Entry:** Wrapped in `auth:admin`, `admin`, and `admin.permission:games`, preserving existing admin hierarchy and permissions.
- **Information Isolation:** Member landing page never exposes Host-only controls or private game data.

---

## 10. Database Boundary & Ownership (Implemented in S3)

- **Schema & Models:** 16 `undercover_*` tables and corresponding `App\Models\Undercover\*` models plus `App\Repositories\Undercover\*` persistence helpers are implemented and documented in [DATA_MODEL.md](./DATA_MODEL.md).
- **Room-Level Ownership:** Room code, Host reference, multi-game player roster (`undercover_room_players`), and cumulative leaderboard scores (`undercover_room_scores`).
- **Game-Level Ownership:** Immutable Word Pair & configuration snapshots (`undercover_games`, `undercover_game_role_configs`), per-game participants, secret role assignments, Lovers, rounds, votes, eliminations, actions, results, and score awards.
- **Guest Identity & Privacy (Enforced at Schema/Model Level in S3; Endpoints Planned S6–S7):** `device_token_hash` (SHA-256) and secret role/word/vote/lover fields are marked `$hidden` on Eloquent models.

---

## 11. S0–S14 Integration Roadmap

- **S0:** Final Specification & Game Rules *(Completed)*
- **S1:** Visual Identity & Design System *(Completed)*
- **S2:** Architecture & Game Center Integration *(Current Session)*
- **S3:** Database & Persistence Foundation *(Planned)*
- **S4–S14:** Word Pairs, Room Setup, Joining, Secret Cards, Rounds, Voting, Elimination, Mr. White, Multi-game Scoring, Retention, and Final Audit *(Planned)*

---

## 12. S10 — Elimination Cascade & Special Role Mechanics (Implemented)

- **Service:** `App\Services\Undercover\EliminationCascadeService`
- **Entry Gate:** Host triggers `POST /admin/games/undercover/rooms/{room}/eliminations/resolve` only when `game.current_phase === 'ready_for_elimination'` (using the `selected_participant_id` stored by S9's resolved `voting_attempt` action). Idempotent under `DB::transaction()` + `lockForUpdate()`.
- **Deterministic Cascade Order:**
  1. Eliminate voted target (`elimination_cause = 'direct_vote'`, `is_direct_vote_elimination = true`), set `participation_status = 'eliminated'` and `is_ghost_voter = true`, record `joy_fool_bonus_eligible = true` only when `special_role === 'joy_fool'` and `direct_vote`, and publish `player_eliminated` (role & special role only, never secret words).
  2. **Lovers Chain:** If the eliminated player is part of an active `undercover_lovers` pair, immediately eliminate the living partner (`elimination_cause = 'lovers_chain'`, `is_direct_vote_elimination = false`, `joy_fool_bonus_eligible = false`) and mark the pair `broken`.
  3. **Sequential Revenger Retaliation:** Each eliminated `revenger` queues a `revenger_retaliation` action (`status = 'pending'`). Exactly **one** action opens at a time (`status = 'active'`, `deadline_at = now() + 30s`) while living targets exist; if zero living targets remain, it is marked `skipped`. The active Revenger submits a living non-self target via `POST /game-center/undercover/rooms/{roomCode}/revenger/retaliate` (`X-Undercover-Token`). Expired 30s deadlines are finalized lazily on `playState` / `lobby` / `lobbyStatus` (`status = 'timed_out'`).
- **S11 Handoff:** When zero `active` or `pending` Revenger actions remain, the round is marked `completed` and `game.current_phase` transitions to `ready_for_victory_check` (S11 handles Mr. White Guessing and Victory Evaluation).

---

## 13. S11 — Mr. White Guessing & Victory Evaluation (Implemented)

- **Service:** `App\Services\Undercover\VictoryAndGuessingService`
- **Entry Gate:** Host triggers `POST /admin/games/undercover/rooms/{room}/victory/evaluate` when `game.current_phase === 'ready_for_victory_check'`. Idempotent under `DB::transaction()` + `lockForUpdate()`.
- **Sequential Mr. White Guessing (`30s` server deadline):**
  - Collects eliminated `mr_white` participants from `undercover_eliminations` (ordered strictly by `elimination_sequence` ASC) who have not yet been queued for `mr_white_guess` in the current game.
  - Opens exactly **one** `mr_white_guess` action (`status = 'active'`, `deadline_at = now() + 30s`) at a time.
  - Player submits via `POST /game-center/undercover/rooms/{roomCode}/mr-white/guess` (`X-Undercover-Token`).
  - Normalization & Validation: `trim`, collapse internal whitespace, case-insensitive (`mb_strtolower`), and `levenshtein($normGuess, $normCivilianSnapshot) <= 1` against `undercover_games.civilian_word_snapshot`.
  - **Correct Guess:** Immediately awards `mr_white_guess_victory` to the entire Mr. White team (`winner_participant_ids` = all `mr_white` participants), cancels remaining `pending` guesses, and sets `game.status = 'completed'`.
  - **Wrong / Timeout:** Marks action `wrong` or `timed_out` (lazy server-side check on `playState`, `lobby`, `lobbyStatus`, and `submitMrWhiteGuess`), then opens the next Mr. White or runs Victory Evaluation.
- **Victory Evaluation Priority (after Priority 1 Mr. White Correct Guess & Priority 2 Pending Effects):**
  1. **Priority 3 — Lovers Third Faction (Last 2 Standing):** Cross-faction Lovers (`good`+`evil`) win (`lovers_third_faction_victory`, `winning_factions = ['lovers']`) when `total_living === 2` and both living players are the Lovers pair (no Last 3 Standing). Same-faction Lovers (`good`+`good` or `evil`+`evil`) remain in their original faction.
  2. **Priority 4 — Normal Faction Victory (Third Faction excluded from original faction counts & `winner_participant_ids`):**
     - **Infiltrator Victory (`living_civilian <= 1` and `living_undercover >= 1 || living_mr_white >= 1`):** `joint_infiltrator_victory`, `mr_white_victory`, or `undercover_victory`.
     - **Civilian Victory (`living_undercover === 0 && living_mr_white === 0 && living_lovers_third_faction === 0`):** `civilian_victory`.
  3. **Priority 5 — Draw (`total_living === 0`):** `result_type = 'draw'`, `winning_factions = []`.
  4. **Continue:** Transitions `game.current_phase = 'ready_for_next_round'` when no terminal condition is met.
- **Result Persistence:** Stored once in `undercover_game_results` (`uc_results_game_uq`) and linked via `undercover_games.winning_result_id`. No scoring or leaderboard updates are performed in S11 (deferred to S12).

---

## 14. S12 — Multi-Game Scoring & Final Results (Implemented)

- **Service:** `App\Services\Undercover\ScoringAndLeaderboardService`
- **Host Finalization:** `POST /admin/games/undercover/rooms/{room}/scoring/finalize` (`auth:admin`, `admin`, `admin.permission:games`, `assertHostOwnsRoom()`), idempotent under `DB::transaction()` + `lockForUpdate()`.
- **Scoring Rules:**
  - Winning Base Faction Points (awarded to all winning-faction participants, living or eliminated): `Civilian +2`, `Undercover +10`, `Mr. White +6`.
  - **Joy Fool Bonus (`+4`):** Awarded strictly from `undercover_eliminations.joy_fool_bonus_eligible` (`direct_vote` only; `0` for `lovers_chain` / `revenger_chain`), retained on loss and Draw.
  - **Same-Faction Lovers:** Score with their original faction.
  - **Cross-Faction Lovers (`UC-OQ-06`):** `lovers_third_faction_victory` awards **+8 points** to each member of the winning Cross-Faction Lovers pair (independent of original Base Role; non-Lovers receive `0` from this victory), classified as `Cross-Faction Lovers`, and finalizes `scoring_status = 'finalized'`.
- **Persistence & Cumulative Leaderboard:**
  - Per-game awards stored once per participant in `undercover_game_score_awards` (`uc_gsa_game_part_uq`).
  - Room cumulative scores atomically accumulated into `undercover_room_scores` (`uc_rs_room_player_uq`), retaining departed players (`left`/`kicked`), initializing new players at `0`, excluding Host, and assigning equal rank for tied `total_score`.

---

## 15. S13 — Room Lifecycle & Data Retention (Implemented — UC-OQ-03 Resolved)

- **Service & Scheduler:** `App\Services\Undercover\RoomLifecycleService` + `App\Console\Commands\UndercoverCleanupRoomsCommand` (`undercover:cleanup-rooms`, scheduled every 5 minutes via `everyFiveMinutes()->withoutOverlapping()` in `app/Console/Kernel.php`). Deployment requires a system cron running `php artisan schedule:run` every minute.
- **UC-OQ-03 Parameters (`config/undercover.php`):**
  - `waiting_room_ttl_hours = 6` (measured from `created_at`; heartbeat does not extend).
  - `active_room_inactivity_hours = 24` (measured from `last_activity_at`, updated by heartbeat & `UndercoverGameRepository::logEvent()`; active Games are never deleted).
  - `expired_grace_period_days = 7` (from `closed_at`; no pruning or hard-delete during grace period).
  - `completed_games_retain_count = 20` and `completed_games_retain_days = 30` (Completed Games are pruned only when **both** outside the 20 newest and older than 30 days).
  - **Room Score Protection:** `undercover_room_scores` has no FK to `undercover_games` and is never deleted or recalculated during game pruning; Rooms are not automatically hard-deleted.
- **Centralized Player Guard:** `UndercoverLobbyService::authenticatePlayer()` and `joinRoom()` throw `UndercoverRoomStatusException` (HTTP `403`, `code = 'ROOM_CLOSED'` or `'ROOM_EXPIRED'`) across all Player endpoints. Host retains read access during the grace period.
