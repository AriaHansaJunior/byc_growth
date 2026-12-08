<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomPlayer;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoomLifecycleService
{
    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected UndercoverGameRepository $games
    ) {
    }

    /**
     * Explicitly close a Room by its owning Host when no Game is currently active.
     * Preserves all historical games, results, score awards, and room scores.
     * Idempotent when already closed.
     */
    public function closeRoom(User $host, UndercoverRoom $room): UndercoverRoom
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): UndercoverRoom {
            $lockedRoom = UndercoverRoom::query()
                ->whereKey($room->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->status === 'expired') {
                throw ValidationException::withMessages([
                    'room' => ['Room yang sudah kedaluwarsa tidak dapat ditutup kembali.'],
                ]);
            }

            if ($lockedRoom->status === 'closed') {
                return $lockedRoom;
            }

            $hasActiveGame = UndercoverGame::query()
                ->where('room_id', $lockedRoom->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->exists();

            if ($hasActiveGame) {
                throw ValidationException::withMessages([
                    'room' => ['Tidak dapat menutup Room saat masih terdapat Game yang sedang aktif.'],
                ]);
            }

            $now = now();
            $lockedRoom->update([
                'status' => 'closed',
                'closed_at' => $now,
                'last_activity_at' => $now,
            ]);

            $this->revokeRoomTokens($lockedRoom->id, 'revoked');

            $this->games->logEvent([
                'room_id' => $lockedRoom->id,
                'game_id' => null,
                'round_id' => null,
                'actor_participant_id' => null,
                'event_type' => 'room_closed',
                'visibility' => 'public',
                'metadata' => [
                    'closed_at' => $now->toIso8601String(),
                ],
                'created_at' => $now,
            ]);

            return $lockedRoom->fresh();
        });
    }

    /**
     * Mark a Room as expired.
     * Note: Used directly for explicit/manual expiration (blocks active games unless 24h inactivity applies).
     */
    public function markRoomExpired(UndercoverRoom $room, bool $allowActiveInactivity = false, ?CarbonInterface $now = null): UndercoverRoom
    {
        $now ??= now();

        return DB::transaction(function () use ($room, $allowActiveInactivity, $now): UndercoverRoom {
            $lockedRoom = UndercoverRoom::query()
                ->whereKey($room->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->status === 'expired') {
                return $lockedRoom;
            }

            if (!$allowActiveInactivity) {
                $hasActiveGame = UndercoverGame::query()
                    ->where('room_id', $lockedRoom->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveGame) {
                    throw ValidationException::withMessages([
                        'room' => ['Room dengan Game aktif tidak dapat ditandai kedaluwarsa sebelum batas inaktivitas 24 jam.'],
                    ]);
                }
            }

            $lockedRoom->update([
                'status' => 'expired',
                'closed_at' => $lockedRoom->closed_at ?? $now,
            ]);

            $this->revokeRoomTokens($lockedRoom->id, 'expired');

            $this->games->logEvent([
                'room_id' => $lockedRoom->id,
                'game_id' => null,
                'round_id' => null,
                'actor_participant_id' => null,
                'event_type' => 'room_expired',
                'visibility' => 'host_only',
                'metadata' => [
                    'expired_at' => $now->toIso8601String(),
                ],
                'created_at' => $now,
            ]);

            return $lockedRoom->fresh();
        });
    }

    /**
     * Execute UC-OQ-03 Room Expiration & Completed Game Pruning safely and idempotently.
     *
     * Rules enforced:
     * 1. Waiting Rooms (never played) expire after 6h from created_at (heartbeat does not extend).
     * 2. Played Rooms expire after 24h inactivity from last_activity_at (active games remain protected from deletion).
     * 3. Closed/Expired Rooms within the 7-day grace period are never pruned or hard-deleted.
     * 4. Completed Games are pruned ONLY when BOTH > 30 days old AND outside the 20 newest completed games.
     * 5. undercover_room_scores is NEVER deleted or altered by pruning.
     *
     * @return array<string, mixed>
     */
    public function runCleanup(?CarbonInterface $now = null): array
    {
        $now ??= now();

        $waitingTtlHours = (int) config('undercover.retention.waiting_room_ttl_hours', 6);
        $activeInactivityHours = (int) config('undercover.retention.active_room_inactivity_hours', 24);
        $graceDays = (int) config('undercover.retention.expired_grace_period_days', 7);
        $retainCount = (int) config('undercover.retention.completed_games_retain_count', 20);
        $retainDays = (int) config('undercover.retention.completed_games_retain_days', 30);

        $waitingCutoff = $now->copy()->subHours($waitingTtlHours);
        $inactivityCutoff = $now->copy()->subHours($activeInactivityHours);
        $graceCutoff = $now->copy()->subDays($graceDays);
        $retainDateCutoff = $now->copy()->subDays($retainDays);

        $expiredWaitingCount = 0;
        $expiredInactiveCount = 0;
        $prunedGamesCount = 0;

        // 1. Expire Waiting Rooms (never played) older than 6 hours from created_at
        $waitingCandidates = UndercoverRoom::query()
            ->where('status', 'waiting')
            ->where('created_at', '<=', $waitingCutoff)
            ->whereDoesntHave('games', fn ($q) => $q->where('status', '!=', 'setup'))
            ->pluck('id');

        foreach ($waitingCandidates as $roomId) {
            $expired = DB::transaction(function () use ($roomId, $waitingCutoff, $now): bool {
                $lockedRoom = UndercoverRoom::query()->whereKey($roomId)->lockForUpdate()->first();
                if (!$lockedRoom || $lockedRoom->status !== 'waiting' || $lockedRoom->created_at->greaterThan($waitingCutoff)) {
                    return false;
                }
                if ($lockedRoom->games()->where('status', '!=', 'setup')->exists()) {
                    return false;
                }

                $lockedRoom->update([
                    'status' => 'expired',
                    'closed_at' => $now,
                ]);
                $this->revokeRoomTokens($lockedRoom->id, 'expired');
                $this->games->logEvent([
                    'room_id' => $lockedRoom->id,
                    'game_id' => null,
                    'round_id' => null,
                    'actor_participant_id' => null,
                    'event_type' => 'room_expired',
                    'visibility' => 'host_only',
                    'metadata' => ['reason' => 'waiting_room_ttl_6h', 'expired_at' => $now->toIso8601String()],
                    'created_at' => $now,
                ]);

                return true;
            });

            if ($expired) {
                $expiredWaitingCount++;
            }
        }

        // 2. Expire Played Rooms with 24h inactivity (active Games are NOT deleted)
        $inactiveCandidates = UndercoverRoom::query()
            ->whereNotIn('status', ['closed', 'expired'])
            ->whereHas('games', fn ($q) => $q->where('status', '!=', 'setup'))
            ->where(function ($q) use ($inactivityCutoff): void {
                $q->where('last_activity_at', '<=', $inactivityCutoff)
                    ->orWhere(function ($sub) use ($inactivityCutoff): void {
                        $sub->whereNull('last_activity_at')
                            ->where('created_at', '<=', $inactivityCutoff);
                    });
            })
            ->pluck('id');

        foreach ($inactiveCandidates as $roomId) {
            $expired = DB::transaction(function () use ($roomId, $inactivityCutoff, $now): bool {
                $lockedRoom = UndercoverRoom::query()->whereKey($roomId)->lockForUpdate()->first();
                if (!$lockedRoom || in_array($lockedRoom->status, ['closed', 'expired'], true)) {
                    return false;
                }
                $activityAt = $lockedRoom->last_activity_at ?? $lockedRoom->created_at;
                if ($activityAt->greaterThan($inactivityCutoff)) {
                    return false;
                }

                $lockedRoom->update([
                    'status' => 'expired',
                    'closed_at' => $now,
                ]);
                $this->revokeRoomTokens($lockedRoom->id, 'expired');
                $this->games->logEvent([
                    'room_id' => $lockedRoom->id,
                    'game_id' => null,
                    'round_id' => null,
                    'actor_participant_id' => null,
                    'event_type' => 'room_expired',
                    'visibility' => 'host_only',
                    'metadata' => ['reason' => 'inactivity_24h', 'expired_at' => $now->toIso8601String()],
                    'created_at' => $now,
                ]);

                return true;
            });

            if ($expired) {
                $expiredInactiveCount++;
            }
        }

        // 3. Prune Completed Games outside 20 newest AND older than 30 days (respecting 7-day grace period)
        $roomIdsWithManyGames = UndercoverRoom::query()
            ->whereHas('games', fn ($q) => $q->where('status', 'completed'))
            ->pluck('id');

        foreach ($roomIdsWithManyGames as $roomId) {
            $prunedGamesCount += DB::transaction(function () use ($roomId, $graceCutoff, $retainCount, $retainDateCutoff): int {
                $lockedRoom = UndercoverRoom::query()->whereKey($roomId)->lockForUpdate()->first();
                if (!$lockedRoom) {
                    return 0;
                }

                // Do not prune during the 7-day grace period of closed/expired rooms
                if (in_array($lockedRoom->status, ['closed', 'expired'], true)) {
                    $transitionAt = $lockedRoom->closed_at;
                    if ($transitionAt === null || $transitionAt->greaterThan($graceCutoff)) {
                        return 0;
                    }
                }

                $completedGames = UndercoverGame::query()
                    ->where('room_id', $lockedRoom->id)
                    ->where('status', 'completed')
                    ->orderByDesc('completed_at')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();

                if ($completedGames->count() <= $retainCount) {
                    return 0;
                }

                $pruned = 0;
                foreach ($completedGames->slice($retainCount) as $oldGame) {
                    if ($oldGame->status !== 'completed') {
                        continue;
                    }
                    if ($oldGame->completed_at === null || $oldGame->completed_at->greaterThanOrEqualTo($retainDateCutoff)) {
                        continue;
                    }

                    // Clear winning_result_id FK first, then delete the game.
                    // undercover_room_scores has NO FK to undercover_games and remains 100% intact.
                    $oldGame->update(['winning_result_id' => null]);
                    $oldGame->delete();
                    $pruned++;
                }

                return $pruned;
            });
        }

        return [
            'executed' => true,
            'expired_waiting_rooms' => $expiredWaitingCount,
            'expired_inactive_rooms' => $expiredInactiveCount,
            'pruned_completed_games' => $prunedGamesCount,
            'deleted_rooms' => 0,
        ];
    }

    /**
     * Backward-compatible alias returning cleanup execution summary.
     *
     * @return array<string, mixed>
     */
    public function evaluateSafeCleanup(?CarbonInterface $now = null): array
    {
        return $this->runCleanup($now);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildHostLifecyclePayload(UndercoverRoom $room): array
    {
        $hasActiveGame = UndercoverGame::query()
            ->where('room_id', $room->id)
            ->where('status', 'active')
            ->exists();

        return [
            'room_status' => $room->status,
            'last_activity_at' => $room->last_activity_at?->toIso8601String(),
            'closed_at' => $room->closed_at?->toIso8601String(),
            'has_active_game' => $hasActiveGame,
            'can_close' => !$hasActiveGame && !in_array($room->status, ['closed', 'expired'], true),
            'uc_oq_03_status' => 'resolved',
            'retention_policy' => config('undercover.retention'),
        ];
    }

    protected function revokeRoomTokens(int $roomId, string $prefix): void
    {
        $players = UndercoverRoomPlayer::query()
            ->where('room_id', $roomId)
            ->get();

        foreach ($players as $player) {
            $player->update([
                'device_token_hash' => hash('sha256', "{$prefix}-{$player->id}-" . bin2hex(random_bytes(16))),
            ]);
        }
    }
}
