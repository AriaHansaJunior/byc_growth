<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Database\Eloquent\Collection;

class WerewolfEventLogger
{
    /**
     * Record a structured event log entry with explicit visibility classification.
     */
    public function log(
        WerewolfRoom $room,
        string $eventType,
        string $phase,
        int $roundNumber = 0,
        string $visibility = WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
        ?WerewolfParticipant $actor = null,
        ?WerewolfParticipant $target = null,
        ?string $visibleToRole = null,
        ?array $metadata = null
    ): WerewolfEventLog {
        return WerewolfEventLog::create([
            'room_id' => $room->id,
            'actor_participant_id' => $actor?->id,
            'target_participant_id' => $target?->id,
            'event_type' => $eventType,
            'phase' => $phase,
            'round_number' => $roundNumber,
            'visibility' => $visibility,
            'visible_to_role' => $visibleToRole,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Retrieve public-only logs for a room.
     */
    public function getPublicLogs(WerewolfRoom $room): Collection
    {
        return WerewolfEventLog::where('room_id', $room->id)
            ->publicVisible()
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Retrieve complete chronological logs for authorized Admin Moderator review.
     */
    public function getModeratorLogs(WerewolfRoom $room): Collection
    {
        return WerewolfEventLog::where('room_id', $room->id)
            ->adminVisible()
            ->get();
    }
}
