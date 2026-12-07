# BYC GROWTH — WEREWOLF
# Database & Data Model Documentation (Session S2)

**Document Version:** 1.0 (Session S2)  
**Functional Baseline:** [WEREWOLF_SPECIFICATION.md](file:///c:/laragon/www/byc_growth/docs/game-center/werewolf/WEREWOLF_SPECIFICATION.md)  
**Architecture Reference:** [ARCHITECTURE.md](file:///c:/laragon/www/byc_growth/docs/game-center/werewolf/ARCHITECTURE.md)

---

## 1. Table Inventory

The Werewolf module uses **6 dedicated tables** with the `werewolf_` prefix, completely isolated from existing `games`, `game_states`, `teams`, `game_rounds`, `game_answers`, and `game_scores` tables:

| # | Table Name | Eloquent Model | Conceptual Entities Covered |
|---|---|---|---|
| 1 | `werewolf_rooms` | `App\Models\Werewolf\WerewolfRoom` | Room / Game Session, Game State / Phase State, Completed Game History |
| 2 | `werewolf_participants` | `App\Models\Werewolf\WerewolfParticipant` | Guest Participant, Spectator, Connection & Participation Lifecycle |
| 3 | `werewolf_role_assignments` | `App\Models\Werewolf\WerewolfRoleAssignment` | Private Role Assignment, Original Role Identity, Role-Specific State |
| 4 | `werewolf_actions` | `App\Models\Werewolf\WerewolfAction` | Night Actions, Daytime Votes, Weighted Mayor Votes, Revotes |
| 5 | `werewolf_event_logs` | `App\Models\Werewolf\WerewolfEventLog` | Public, Role-Private, and Admin-Only Chronological Event Logs |
| 6 | `werewolf_lovers` | `App\Models\Werewolf\WerewolfLover` | Cupid Lovers Relationships |

### Consolidation Decision (Why 6 Tables Instead of 8)
- **Room + State + History (`werewolf_rooms`)**: Each room has strictly one active phase state (`1:1`), and completed rooms serve as the single authoritative source of history together with their child records (`participants`, `role_assignments`, `actions`, `event_logs`, `lovers`). Merging these into `werewolf_rooms` avoids redundant snapshot tables and keeps 5-game retention deletion atomic via `cascadeOnDelete`.

---

## 2. Purpose of Each Table

1. **`werewolf_rooms`**: Stores room identity (`room_code`), configuration (`player_capacity`, `role_distribution`, `enabled_optional_roles`, `phase_durations`), live phase state (`current_phase`, `current_round`, `phase_started_at`, `phase_deadline_at`, `is_paused`, `state_version`, `state_data`), and completion result (`winning_faction`, `completed_at`).
2. **`werewolf_participants`**: Stores guest players and spectators independent of `users` and `members`, separating `connection_status` from `participation_status` (`alive`/`eliminated`/`kicked`) and tracking `current_faction` + Alpha conversion independently from original role.
3. **`werewolf_role_assignments`**: Stores secret role assignments (`assigned_role`, `original_role`, `original_faction`, `role_state`) in a separate table from `werewolf_participants` so general participant queries never leak secret roles. Spectators never receive rows here.
4. **`werewolf_actions`**: Stores individual participant submissions across Night turns, Day votes, revotes, Mayor weights, and triggered abilities without forcing unanimity or majority constraints in the database.
5. **`werewolf_event_logs`**: Stores structured chronological events classified by `visibility` (`public`, `role_private`, `admin_only`) for the Admin Moderator console and completed match history.
6. **`werewolf_lovers`**: Stores Cupid-created Lover pairs per room with unique constraints preventing conflicting relationships.

---

## 3. Column Descriptions, Data Types & Constraints

### 3.1 `werewolf_rooms`
| Column | Type | Nullable | Default / Notes |
|---|---|---|---|
| `id` | `bigint unsigned` | No | Primary Key (`AUTO_INCREMENT`) |
| `room_code` | `varchar(6)` | No | **Unique** 6-digit string (preserves leading zeros) |
| `created_by_user_id` | `bigint unsigned` | Yes | FK → `users.id` (`nullOnDelete`) |
| `player_capacity` | `smallint unsigned` | No | Configured player capacity |
| `joined_players_count` | `smallint unsigned` | No | `0` |
| `status` | `varchar(20)` | No | `'waiting'` (`waiting`, `active`, `completed`, `cancelled`, `expired`) |
| `role_distribution` | `json` | No | Exact role allocation map |
| `enabled_optional_roles` | `json` | Yes | List of enabled optional roles |
| `phase_durations` | `json` | No | Configured timers per phase |
| `settings` | `json` | Yes | Additional custom room settings |
| `current_phase` | `varchar(40)` | No | `'lobby'` |
| `current_round` | `smallint unsigned` | No | `0` |
| `phase_started_at` | `timestamp` | Yes | Phase start timestamp |
| `phase_deadline_at` | `timestamp` | Yes | Phase expiration timestamp |
| `is_paused` | `boolean` | No | `false` |
| `paused_remaining_seconds` | `int unsigned` | Yes | Remaining seconds while paused |
| `state_version` | `bigint unsigned` | No | `1` (incremented on state changes for polling sync) |
| `state_data` | `json` | Yes | Active phase metadata (e.g., revote candidates) |
| `winning_faction` | `varchar(20)` | Yes | `'good'`, `'evil'`, or `'lovers'` on completion |
| `result_summary` | `json` | Yes | Persistent S12 completion summary (`winning_faction`, `victory_condition`, `winner_participant_ids`, `final_round`, `source_phase`, `counts`, `completed_at`, `idempotency_key`) |
| `started_at` | `timestamp` | Yes | Game start timestamp |
| `completed_at` | `timestamp` | Yes | Game completion timestamp |
| `created_at`, `updated_at` | `timestamp` | Yes | Laravel timestamps |

### 3.2 `werewolf_participants`
| Column | Type | Nullable | Default / Notes |
|---|---|---|---|
| `id` | `bigint unsigned` | No | Primary Key |
| `room_id` | `bigint unsigned` | No | FK → `werewolf_rooms.id` (`cascadeOnDelete`) |
| `nickname` | `varchar(60)` | No | Unique per `room_id` |
| `device_token_hash` | `varchar(64)` | No | SHA-256 hash; unique per `room_id`; `$hidden` |
| `participant_type` | `varchar(20)` | No | `'player'` or `'spectator'` |
| `connection_status` | `varchar(20)` | No | `'connected'` or `'disconnected'` |
| `participation_status` | `varchar(20)` | No | `'alive'`, `'eliminated'`, or `'kicked'` |
| `current_faction` | `varchar(20)` | Yes | `'good'` or `'evil'` (`$hidden` in public serialization) |
| `is_alpha_converted` | `boolean` | No | `false` (`$hidden`) |
| `converted_at` | `timestamp` | Yes | Conversion timestamp (`$hidden`) |
| `elimination_reason` | `varchar(60)` | Yes | Cause of elimination |
| `joined_at` | `timestamp` | No | `CURRENT_TIMESTAMP` |
| `last_activity_at` | `timestamp` | Yes | Last seen timestamp |
| `disconnected_at` | `timestamp` | Yes | Disconnect timestamp |
| `eliminated_at` | `timestamp` | Yes | Elimination timestamp |
| `kicked_at` | `timestamp` | Yes | Kick timestamp |
| `created_at`, `updated_at` | `timestamp` | Yes | Laravel timestamps |

### 3.3 `werewolf_role_assignments`
| Column | Type | Nullable | Default / Notes |
|---|---|---|---|
| `id` | `bigint unsigned` | No | Primary Key |
| `room_id` | `bigint unsigned` | No | FK → `werewolf_rooms.id` (`cascadeOnDelete`) |
| `participant_id` | `bigint unsigned` | No | FK → `werewolf_participants.id` (`cascadeOnDelete`), **Unique** |
| `assigned_role` | `varchar(30)` | No | Active role (`$hidden`) |
| `original_role` | `varchar(30)` | No | Preserved permanently (`$hidden`) |
| `original_faction` | `varchar(20)` | No | `'good'` or `'evil'` (`$hidden`) |
| `assigned_at` | `timestamp` | No | `CURRENT_TIMESTAMP` |
| `revealed_confirmed_at` | `timestamp` | Yes | Timestamp player confirmed reading role |
| `role_state` | `json` | Yes | Role-specific state (`$hidden`) |
| `created_at`, `updated_at` | `timestamp` | Yes | Laravel timestamps |

### 3.4 `werewolf_actions`
| Column | Type | Nullable | Default / Notes |
|---|---|---|---|
| `id` | `bigint unsigned` | No | Primary Key |
| `room_id` | `bigint unsigned` | No | FK → `werewolf_rooms.id` (`cascadeOnDelete`) |
| `actor_participant_id` | `bigint unsigned` | No | FK → `werewolf_participants.id` (`cascadeOnDelete`) |
| `target_participant_id` | `bigint unsigned` | Yes | FK → `werewolf_participants.id` (`nullOnDelete`) |
| `action_type` | `varchar(40)` | No | Action identifier (`werewolf_vote`, `day_vote`, etc.) |
| `phase` | `varchar(40)` | No | Phase name |
| `round_number` | `smallint unsigned` | No | `1` |
| `revote_attempt` | `tinyint unsigned` | No | `0` |
| `vote_weight` | `tinyint unsigned` | No | `1` (supports Mayor `2`/`3`) |
| `status` | `varchar(20)` | No | `'submitted'` |
| `result` | `varchar(60)` | Yes | Outcome tag |
| `metadata` | `json` | Yes | Action-specific payload |
| `submitted_at` | `timestamp` | No | `CURRENT_TIMESTAMP` |
| `created_at`, `updated_at` | `timestamp` | Yes | Laravel timestamps |

### 3.5 `werewolf_event_logs`
| Column | Type | Nullable | Default / Notes |
|---|---|---|---|
| `id` | `bigint unsigned` | No | Primary Key |
| `room_id` | `bigint unsigned` | No | FK → `werewolf_rooms.id` (`cascadeOnDelete`) |
| `actor_participant_id` | `bigint unsigned` | Yes | FK → `werewolf_participants.id` (`nullOnDelete`) |
| `target_participant_id` | `bigint unsigned` | Yes | FK → `werewolf_participants.id` (`nullOnDelete`) |
| `event_type` | `varchar(50)` | No | Event name |
| `phase` | `varchar(40)` | No | Phase name |
| `round_number` | `smallint unsigned` | No | `0` |
| `visibility` | `varchar(20)` | No | `'admin_only'` (`public`, `role_private`, `admin_only`) |
| `visible_to_role` | `varchar(30)` | Yes | Target role when `role_private` |
| `metadata` | `json` | Yes | Structured event details |
| `occurred_at` | `timestamp` | No | `CURRENT_TIMESTAMP` |
| `created_at`, `updated_at` | `timestamp` | Yes | Laravel timestamps |

### 3.6 `werewolf_lovers`
| Column | Type | Nullable | Default / Notes |
|---|---|---|---|
| `id` | `bigint unsigned` | No | Primary Key |
| `room_id` | `bigint unsigned` | No | FK → `werewolf_rooms.id` (`cascadeOnDelete`) |
| `cupid_participant_id` | `bigint unsigned` | Yes | FK → `werewolf_participants.id` (`nullOnDelete`) |
| `first_lover_id` | `bigint unsigned` | No | FK → `werewolf_participants.id` (`cascadeOnDelete`) |
| `second_lover_id` | `bigint unsigned` | No | FK → `werewolf_participants.id` (`cascadeOnDelete`) |
| `status` | `varchar(20)` | No | `'active'` (`active`, `broken`, `deceased`) |
| `created_at`, `updated_at` | `timestamp` | Yes | Laravel timestamps |

---

## 4. Primary Keys, Foreign Keys, Unique Constraints & Indexes

- **Primary Keys**: Standard `id` (`bigint unsigned`) on all 6 tables.
- **Unique Constraints**:
  - `werewolf_rooms`: `room_code`
  - `werewolf_participants`: `ww_participants_room_nick_unique` (`room_id`, `nickname`), `ww_participants_room_token_unique` (`room_id`, `device_token_hash`)
  - `werewolf_role_assignments`: `ww_roles_participant_unique` (`participant_id`)
  - `werewolf_lovers`: `ww_lovers_room_first_unique` (`room_id`, `first_lover_id`), `ww_lovers_room_second_unique` (`room_id`, `second_lover_id`)
- **Indexes**:
  - `werewolf_rooms`: `ww_rooms_status_idx`, `ww_rooms_history_idx` (`status`, `completed_at`), `ww_rooms_phase_idx`
  - `werewolf_participants`: `ww_participants_state_idx` (`room_id`, `participant_type`, `participation_status`), `ww_participants_conn_idx` (`room_id`, `connection_status`)
  - `werewolf_role_assignments`: `ww_roles_room_role_idx`, `ww_roles_room_faction_idx`
  - `werewolf_actions`: `ww_actions_room_phase_idx`, `ww_actions_actor_idx`, `ww_actions_target_idx`
  - `werewolf_event_logs`: `ww_logs_room_vis_idx`, `ww_logs_room_time_idx`
  - `werewolf_lovers`: `ww_lovers_room_status_idx`

---

## 5. Cascade and Deletion Behavior

- Deleting a **`WerewolfRoom`** cascades (`cascadeOnDelete`) to all child `werewolf_participants`, `werewolf_role_assignments`, `werewolf_actions`, `werewolf_event_logs`, and `werewolf_lovers` rows—enabling clean 5-game retention cleanup without orphaned records.
- Deleting a **`WerewolfParticipant`** (e.g., kicking a player in Lobby before start) cascades to their `role_assignment`, `submitted_actions`, and `lovers` rows, while historical references (`target_participant_id` on `werewolf_actions`, `actor/target` on `werewolf_event_logs`, `cupid_participant_id` on `werewolf_lovers`) safely `nullOnDelete`.
- Deleting an Admin **`User`** sets `werewolf_rooms.created_by_user_id` to `NULL` (`nullOnDelete`) without destroying game history.

---

## 6. Eloquent Relationship Diagram

```mermaid
erDiagram
    users ||--o{ werewolf_rooms : "creates (nullable)"
    werewolf_rooms ||--o{ werewolf_participants : "has many"
    werewolf_rooms ||--o{ werewolf_role_assignments : "has many"
    werewolf_rooms ||--o{ werewolf_actions : "has many"
    werewolf_rooms ||--o{ werewolf_event_logs : "has many"
    werewolf_rooms ||--o{ werewolf_lovers : "has many"
    werewolf_participants ||--o| werewolf_role_assignments : "has one (players only)"
    werewolf_participants ||--o{ werewolf_actions : "submits / targets"
    werewolf_participants ||--o{ werewolf_event_logs : "actor / target"
    werewolf_participants ||--o{ werewolf_lovers : "paired in"
```

---

## 7. Private and Public Information Boundaries

- `WerewolfParticipant::$hidden` hides `device_token_hash`, `current_faction`, `is_alpha_converted`, `converted_at`, and `roleAssignment` from automatic `toArray()` / `toJson()`. Explicit helpers `toPublicArray()` and `toModeratorArray()` enforce strict field whitelists.
- `WerewolfRoleAssignment::$hidden` hides `assigned_role`, `original_role`, `original_faction`, and `role_state` from default serialization, exposing them only via `toPrivateArray()` for the owning participant device or authorized moderator views.
- `WerewolfEventLog` classifies every log entry with `visibility` (`public`, `role_private`, `admin_only`) and optional `visible_to_role` so frontend queries can filter strictly by caller authorization.

---

## 8. Room & Participant Lifecycles

- **Room Statuses**: `waiting` → `active` → `completed` (or `cancelled` / `expired`). `state_version` increments monotonically on every phase/state mutation for delta polling synchronization.
- **Participant Lifecycles**:
  - `participant_type`: `player` vs `spectator` (`WerewolfParticipantRepository::assignRole` throws `InvalidArgumentException` if called on a spectator).
  - `connection_status`: `connected` vs `disconnected` (tracked independently of `participation_status`).
  - `participation_status`: `alive`, `eliminated`, or `kicked`.

---

## 9. Game History Retention Design

- Completed games remain in `werewolf_rooms` (`status = 'completed'`, `completed_at` timestamp, `winning_faction`) alongside their relational child records—avoiding duplicated snapshot tables.
- When 5-game retention enforcement runs in **S13** (`WerewolfRoomCleanupService` / `werewolf:cleanup-rooms`), completed games are evaluated per owner (`created_by_user_id`), retaining each owner's 5 most recent completed rooms (`completed_at DESC, id DESC`) plus any game completed within the last 30 days. Older completed rooms beyond both thresholds automatically cascade (`cascadeOnDelete`) to remove all associated participants, role assignments, actions, event logs, and lover pairs. Waiting rooms with 48h of no human activity are marked `expired`, then permanently deleted after a 7-day grace period. Active and unresolved rooms are never touched.

---

## 10. Design Decisions for Gameplay Questions & Reconciled OQs

- **Multiple-Role Voting (`OQ-03`, `OQ-04`)**: `werewolf_actions` stores individual submissions with `revote_attempt` and `vote_weight`, imposing no DB-level unanimity or majority lock so either rule can be supported cleanly.
- **Alpha Conversion vs Cupid Third Faction (`OQ-07`, `OQ-08`, `OQ-17`, `OQ-18`)**: `original_role` and `original_faction` live in `werewolf_role_assignments`, while `current_faction` (`'good'`, `'evil'`, `'lovers'`) and `is_alpha_converted` live on `werewolf_participants`. Under resolved `OQ-18` (Option B), Witch Heal prevents death without reverting `is_alpha_converted` or `current_faction = 'evil'`. This cleanly separates:
  1. **Original Role & Original Faction** (`werewolf_role_assignments`)
  2. **Current Victory Faction** (`werewolf_participants.current_faction`: `good`, `evil`, or `lovers`)
  3. **Werewolf Hunting-Group Membership** (`original_role in ['werewolf', 'alpha_wolf']` or `is_alpha_converted = true`, independent of `current_faction`)
  4. **Effective Ability Eligibility** (`role_state` + `is_alpha_converted`, where Alpha conversion disables original special role abilities while Cupid cross-faction pairing preserves original role abilities)
- **Lovers Conflict Guard (`OQ-10`, `OQ-11`, `OQ-12`)**: `werewolf_lovers` enforces per-room uniqueness on `first_lover_id` and `second_lover_id`, and `WerewolfParticipantRepository::createLoverPair()` prevents Cupid self-selection, self-pairing, or cross-column duplicate pairings in the same room.
