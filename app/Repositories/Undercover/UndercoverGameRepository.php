<?php

namespace App\Repositories\Undercover;

use App\Models\Undercover\UndercoverEventLog;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverRoom;

class UndercoverGameRepository
{
    public function createGame(array $attributes): UndercoverGame
    {
        return UndercoverGame::query()->create($attributes);
    }

    public function usedWordPairIdsForRoom(int $roomId): array
    {
        return UndercoverGame::query()
            ->where('room_id', $roomId)
            ->whereNotNull('word_pair_id')
            ->where('status', '!=', 'cancelled')
            ->where('civilian_word_snapshot', '!=', '')
            ->pluck('word_pair_id')
            ->unique()
            ->values()
            ->all();
    }

    public function logEvent(array $attributes): UndercoverEventLog
    {
        $log = UndercoverEventLog::query()->create($attributes);

        $eventType = $attributes['event_type'] ?? null;
        if (!empty($attributes['room_id']) && !in_array($eventType, ['room_expired', 'room_closed'], true)) {
            UndercoverRoom::query()
                ->whereKey($attributes['room_id'])
                ->whereNotIn('status', ['closed', 'expired'])
                ->update(['last_activity_at' => $attributes['created_at'] ?? now()]);
        }

        return $log;
    }
}
