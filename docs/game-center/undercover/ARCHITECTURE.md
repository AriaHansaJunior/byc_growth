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

## 6. Service-Layer Plan (Planned for S4–S12, Not Yet Implemented)

Future services under `App\Services\Undercover\` will be cleanly separated by responsibility:
- `WordPairService` *(S4)*
- `RoomConfigurationService` & `RoleDistributionService` *(S5)*
- `LobbyJoinService` *(S6)*
- `GameInitializationService` & `SecretCardService` *(S7)*
- `RoundProgressionService` *(S8)*
- `VotingResolutionService` *(S9)*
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
