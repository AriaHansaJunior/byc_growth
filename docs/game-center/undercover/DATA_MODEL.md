# BYC GROWTH — UNDERCOVER
# Database & Data Model Documentation (Session S3)

**Document Version:** 1.0 (Session S3)  
**Functional Baseline:** [UNDERCOVER_SPECIFICATION.md](./UNDERCOVER_SPECIFICATION.md)  
**Architecture Reference:** [ARCHITECTURE.md](./ARCHITECTURE.md)

---

## 1. Table Inventory (16 Dedicated Tables)

All Undercover tables use the `undercover_` prefix on local MySQL (`byc_growth`, MySQL `8.4.3`) and are completely isolated from Werewolf, Guess Me!, and BYC Growth 100.

### Room-Level Ownership (Persists Across Multiple Games)
| # | Table Name | Eloquent Model | Purpose |
|---|---|---|---|
| 1 | `undercover_rooms` | `UndercoverRoom` | Persistent room identity (`room_code`), Host creator (`users.id`), lifecycle status |
| 2 | `undercover_room_players` | `UndercoverRoomPlayer` | Persistent multi-game player roster, SHA-256 `device_token_hash`, join/leave timestamps |
| 3 | `undercover_room_scores` | `UndercoverRoomScore` | Cumulative Room-level leaderboard (`total_score`, `games_played`, `games_won`, `joy_fool_bonus_total`) |

### Catalog & Game-Level Ownership (Immutable Per-Game Snapshots)
| # | Table Name | Eloquent Model | Purpose |
|---|---|---|---|
| 4 | `undercover_word_pairs` | `UndercoverWordPair` | Built-in (`built_in`) & Host (`custom`) Indonesian word pairs (`easy`/`medium`/`hard`) |
| 5 | `undercover_games` | `UndercoverGame` | Individual Game inside a Room, immutable word & configuration snapshots |
| 6 | `undercover_game_role_configs` | `UndercoverGameRoleConfig` | Normalized per-Game base role and special modifier quantities |
| 7 | `undercover_game_participants` | `UndercoverGameParticipant` | Per-Game snapshot of participating Room players, alive/eliminated state, `is_ghost_voter`, `card_confirmed_at` (added in S7 migration `000018`) |
| 8 | `undercover_role_assignments` | `UndercoverRoleAssignment` | Secret base role, optional single `special_role` modifier, and `assigned_word` |
| 9 | `undercover_lovers` | `UndercoverLover` | Single Lovers pair per Game linking two distinct participants |
| 10 | `undercover_rounds` | `UndercoverRound` | Round number, phase, `speaking_order` snapshot, `voting_attempt` |
| 11 | `undercover_votes` | `UndercoverVote` | Private votes and preserved revote attempts (`attempt_number`) |
| 12 | `undercover_actions` | `UndercoverAction` | Persisted special-role (`revenger_retaliation`, `mr_white_guess`) and Host actions |
| 13 | `undercover_eliminations` | `UndercoverElimination` | Elimination & chain-resolution history (`elimination_cause`, `elimination_sequence`, `joy_fool_bonus_eligible`) |
| 14 | `undercover_game_results` | `UndercoverGameResult` | Authoritative final result per completed Game |
| 15 | `undercover_game_score_awards` | `UndercoverGameScoreAward` | Idempotent per-Game point awards (`base_points`, `joy_fool_bonus`, `total_points`) |
| 16 | `undercover_event_logs` | `UndercoverEventLog` | Room-level & Game-level audit trail with `visibility` (`public`, `participant_private`, `host_only`, `system`) |

---

## 2. Key Architectural Guarantees

### Room ≠ Game Separation
- **Room (`undercover_rooms`):** Owns `room_code`, `undercover_room_players`, and `undercover_room_scores`. Multiple `undercover_games` can run sequentially inside one Room without resetting scores or losing departed player history.
- **Game (`undercover_games`):** Owns `total_players`, `word_pair_id`, `civilian_word_snapshot`, `undercover_word_snapshot`, `word_category_snapshot`, `word_difficulty_snapshot`, `word_source_snapshot`, `configuration_snapshot`, `undercover_game_role_configs`, and all round/vote/elimination/result records. Editing a source `undercover_word_pairs` row or starting Game #2 with different settings never mutates Game #1 snapshots.

### Single Modifier & Lovers Integrity
- `undercover_role_assignments` enforces one row per `game_participant_id` (`uc_ra_participant_uq`) with scalar `base_role` and nullable scalar `special_role` (max 1 modifier per player).
- `undercover_lovers` enforces at most one pair per Game (`uc_lovers_game_uq`), and both `UndercoverLover` model hooks and MySQL `BEFORE INSERT` / `BEFORE UPDATE` triggers (`trg_uc_lovers_validate_ins`, `trg_uc_lovers_validate_upd`) reject identical participant IDs or cross-game participants.
- `undercover_votes` enforces self-voting prohibition at both the Eloquent layer (`UndercoverVote`) and MySQL `BEFORE INSERT` / `BEFORE UPDATE` triggers (`trg_uc_votes_no_self_vote_ins`, `trg_uc_votes_no_self_vote_upd`), ensuring even direct query-builder writes cannot bypass the rule.

### Secret Data Isolation
- `$hidden` on `UndercoverRoomPlayer`, `UndercoverGame`, `UndercoverRoleAssignment`, `UndercoverVote`, and `UndercoverLover` prevents accidental Eloquent array/JSON leaks, **and** is paired with mandatory server-side authorization in S7/S9 endpoints (verifying `device_token_hash` so players only ever access their own `base_role`, `special_role`, `assigned_word`, and Lovers partner).

### Word Pair Validation
- `UndercoverWordPair` enforces non-empty words and rejects identical `civilian_word` and `undercover_word` after case-insensitive trimming.
- `undercover_games` indexes `(room_id, word_pair_id)` (`uc_games_room_wp_idx`) so Random Word Pair selection can efficiently query prior usage within a Room.

---

## 3. Persistence Repositories (S3 Scope)

Located under `app/Repositories/Undercover/` (pure data-access helpers, zero gameplay logic):
- `UndercoverRoomRepository`
- `UndercoverGameRepository`
- `UndercoverWordPairRepository`

---

## 4. Migration Execution Result

All 16 migrations (`2026_12_07_000001` through `2026_12_07_000016`) executed cleanly in **Batch 5** against local MySQL database `byc_growth` (`8.4.3`), with zero pending migrations and zero modifications to existing tables.
