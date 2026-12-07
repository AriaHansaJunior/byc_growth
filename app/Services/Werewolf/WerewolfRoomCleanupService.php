<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WerewolfRoomCleanupService
{
    public const WAITING_ROOM_EXPIRE_HOURS = 48;
    public const EXPIRED_ROOM_DELETE_DAYS = 7;
    public const COMPLETED_GAME_RETENTION_LIMIT = 5;
    public const COMPLETED_GAME_MIN_AGE_DAYS = 30;
    public const DEFAULT_CHUNK_SIZE = 50;

    public function __construct(
        protected WerewolfEventLogger $eventLogger
    ) {
    }

    /**
     * Determine the authoritative last human-activity timestamp for a waiting room.
     *
     * Excludes automatic polling and heartbeats (last_activity_at) so idle browser tabs
     * do not keep abandoned waiting rooms alive indefinitely.
     */
    public function getLastHumanActivityAt(WerewolfRoom $room): Carbon
    {
        $candidates = array_filter([
            $room->created_at,
            $room->updated_at,
        ]);

        $latestParticipantCreated = WerewolfParticipant::where('room_id', $room->id)->max('created_at');
        if ($latestParticipantCreated !== null) {
            $candidates[] = Carbon::parse($latestParticipantCreated);
        }

        usort($candidates, fn (Carbon $a, Carbon $b) => $b->getTimestamp() <=> $a->getTimestamp());

        return $candidates[0] ?? now();
    }

    /**
     * Identify unstarted waiting rooms with no human activity for >= 48 hours.
     */
    public function getExpiredWaitingRoomCandidates(): Collection
    {
        $cutoff = now()->subHours(self::WAITING_ROOM_EXPIRE_HOURS);

        return WerewolfRoom::where('status', WerewolfRoom::STATUS_WAITING)
            ->whereNull('started_at')
            ->where('current_phase', 'lobby')
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (WerewolfRoom $room) => $this->getLastHumanActivityAt($room)->lte($cutoff))
            ->values();
    }

    /**
     * Identify already-expired rooms past the 7-day recovery grace period.
     */
    public function getDeletableExpiredRoomCandidates(): Collection
    {
        $cutoff = now()->subDays(self::EXPIRED_ROOM_DELETE_DAYS);

        return WerewolfRoom::where('status', WerewolfRoom::STATUS_EXPIRED)
            ->whereNull('started_at')
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Split genuinely completed games per owner (created_by_user_id):
     * - Retain the latest 5 completed games per owner (ordered by completed_at DESC, id DESC)
     * - Retain any completed game finished within the last 30 days
     * - Only games outside the owner's latest 5 AND older than 30 days are prunable.
     *
     * @return array{retained: Collection, prunable: Collection}
     */
    public function getCompletedRetentionSplit(
        int $retainLimit = self::COMPLETED_GAME_RETENTION_LIMIT,
        int $minAgeDays = self::COMPLETED_GAME_MIN_AGE_DAYS
    ): array {
        $ageCutoff = now()->subDays($minAgeDays);

        $completed = WerewolfRoom::where('status', WerewolfRoom::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->whereNotNull('winning_faction')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get();

        $retained = collect();
        $prunable = collect();

        $groupedByOwner = $completed->groupBy(
            fn (WerewolfRoom $room) => $room->created_by_user_id !== null
                ? 'user_' . $room->created_by_user_id
                : 'unowned'
        );

        foreach ($groupedByOwner as $ownerRooms) {
            $ownerRooms->values()->each(function (WerewolfRoom $room, int $index) use ($retainLimit, $ageCutoff, $retained, $prunable) {
                $withinLatestFive = $index < $retainLimit;
                $withinThirtyDays = $room->completed_at !== null && $room->completed_at->gt($ageCutoff);

                if ($withinLatestFive || $withinThirtyDays) {
                    $retained->push($room);
                } else {
                    $prunable->push($room);
                }
            });
        }

        return [
            'retained' => $retained->values(),
            'prunable' => $prunable->values(),
        ];
    }

    /**
     * Execute lifecycle cleanup (or dry-run inspection without mutating the database).
     */
    public function runCleanup(bool $dryRun = false, int $chunkSize = self::DEFAULT_CHUNK_SIZE): array
    {
        $chunkSize = max(1, $chunkSize);
        $waitingCandidates = $this->getExpiredWaitingRoomCandidates();
        $expiredDeleteCandidates = $this->getDeletableExpiredRoomCandidates();
        $retentionSplit = $this->getCompletedRetentionSplit();
        $retainedIds = $retentionSplit['retained']->pluck('id')->map('intval')->all();
        $prunableCompleted = $retentionSplit['prunable'];

        $summary = [
            'dry_run' => $dryRun,
            'waiting_expired_candidates' => $waitingCandidates->count(),
            'expired_deleted_candidates' => $expiredDeleteCandidates->count(),
            'completed_retained_count' => $retentionSplit['retained']->count(),
            'completed_prunable_candidates' => $prunableCompleted->count(),
            'total_candidates' => $waitingCandidates->count() + $expiredDeleteCandidates->count() + $prunableCompleted->count(),
            'waiting_expired_processed' => 0,
            'expired_deleted_processed' => 0,
            'completed_deleted_processed' => 0,
            'failed_room_ids' => [],
        ];

        if ($dryRun) {
            return $summary;
        }

        // 1. Mark abandoned waiting rooms (>= 48h without human activity) as 'expired'
        $waitingCutoff = now()->subHours(self::WAITING_ROOM_EXPIRE_HOURS);
        foreach ($waitingCandidates->chunk($chunkSize) as $chunk) {
            foreach ($chunk as $candidate) {
                try {
                    $expired = DB::transaction(function () use ($candidate, $waitingCutoff) {
                        /** @var WerewolfRoom|null $locked */
                        $locked = WerewolfRoom::where('id', $candidate->id)->lockForUpdate()->first();
                        if (
                            $locked === null
                            || $locked->status !== WerewolfRoom::STATUS_WAITING
                            || $locked->started_at !== null
                            || $locked->current_phase !== 'lobby'
                        ) {
                            return false;
                        }

                        if ($this->getLastHumanActivityAt($locked)->gt($waitingCutoff)) {
                            return false;
                        }

                        $locked->status = WerewolfRoom::STATUS_EXPIRED;
                        $locked->state_version = ((int) $locked->state_version) + 1;
                        $locked->save();

                        $this->eventLogger->log(
                            $locked,
                            'room_expired',
                            'lobby',
                            0,
                            WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                            null,
                            null,
                            null,
                            ['ttl_hours' => self::WAITING_ROOM_EXPIRE_HOURS]
                        );

                        return true;
                    });

                    if ($expired) {
                        $summary['waiting_expired_processed']++;
                    }
                } catch (\Throwable $e) {
                    $summary['failed_room_ids'][] = (int) $candidate->id;
                    Log::error('werewolf.cleanup.waiting_expire_failed', [
                        'room_id' => $candidate->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        // 2. Permanently delete expired rooms past the 7-day recovery grace period
        $expiredDeleteCutoff = now()->subDays(self::EXPIRED_ROOM_DELETE_DAYS);
        foreach ($expiredDeleteCandidates->chunk($chunkSize) as $chunk) {
            foreach ($chunk as $candidate) {
                try {
                    $deleted = DB::transaction(function () use ($candidate, $expiredDeleteCutoff) {
                        /** @var WerewolfRoom|null $locked */
                        $locked = WerewolfRoom::where('id', $candidate->id)->lockForUpdate()->first();
                        if (
                            $locked === null
                            || $locked->status !== WerewolfRoom::STATUS_EXPIRED
                            || $locked->started_at !== null
                            || $locked->updated_at === null
                            || $locked->updated_at->gt($expiredDeleteCutoff)
                        ) {
                            return false;
                        }

                        $locked->delete();

                        return true;
                    });

                    if ($deleted) {
                        $summary['expired_deleted_processed']++;
                    }
                } catch (\Throwable $e) {
                    $summary['failed_room_ids'][] = (int) $candidate->id;
                    Log::error('werewolf.cleanup.expired_delete_failed', [
                        'room_id' => $candidate->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        // 3. Prune completed rooms beyond latest 5 per owner AND older than 30 days
        $minAgeCutoff = now()->subDays(self::COMPLETED_GAME_MIN_AGE_DAYS);
        foreach ($prunableCompleted->chunk($chunkSize) as $chunk) {
            foreach ($chunk as $candidate) {
                try {
                    $deleted = DB::transaction(function () use ($candidate, $retainedIds, $minAgeCutoff) {
                        /** @var WerewolfRoom|null $locked */
                        $locked = WerewolfRoom::where('id', $candidate->id)->lockForUpdate()->first();
                        if (
                            $locked === null
                            || $locked->status !== WerewolfRoom::STATUS_COMPLETED
                            || $locked->completed_at === null
                            || $locked->winning_faction === null
                            || $locked->completed_at->gt($minAgeCutoff)
                            || in_array((int) $locked->id, $retainedIds, true)
                        ) {
                            return false;
                        }

                        $locked->delete();

                        return true;
                    });

                    if ($deleted) {
                        $summary['completed_deleted_processed']++;
                    }
                } catch (\Throwable $e) {
                    $summary['failed_room_ids'][] = (int) $candidate->id;
                    Log::error('werewolf.cleanup.completed_prune_failed', [
                        'room_id' => $candidate->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        Log::info('werewolf.cleanup.completed', $summary);

        return $summary;
    }
}
