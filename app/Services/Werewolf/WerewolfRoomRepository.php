<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfRoom;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

class WerewolfRoomRepository
{
    /**
     * Persist a new Werewolf room record.
     */
    public function create(array $attributes): WerewolfRoom
    {
        return WerewolfRoom::create($attributes);
    }

    /**
     * Find a room by its 6-digit string code.
     */
    public function findByCode(string $roomCode): ?WerewolfRoom
    {
        return WerewolfRoom::where('room_code', $roomCode)->first();
    }

    /**
     * Update phase/state fields and atomically increment state_version for polling sync.
     */
    public function updatePhaseState(
        WerewolfRoom $room,
        string $phase,
        int $round,
        ?CarbonInterface $startedAt = null,
        ?CarbonInterface $deadlineAt = null,
        ?array $stateData = null
    ): WerewolfRoom {
        $room->current_phase = $phase;
        $room->current_round = $round;
        $room->phase_started_at = $startedAt;
        $room->phase_deadline_at = $deadlineAt;
        if ($stateData !== null) {
            $room->state_data = $stateData;
        }
        $room->state_version = ((int) $room->state_version) + 1;
        $room->save();

        return $room;
    }

    /**
     * Fetch the latest completed rooms (default limit: 5 per retention policy).
     */
    public function getCompletedHistory(int $limit = 5): Collection
    {
        return WerewolfRoom::completedHistory()
            ->limit($limit)
            ->get();
    }
}
