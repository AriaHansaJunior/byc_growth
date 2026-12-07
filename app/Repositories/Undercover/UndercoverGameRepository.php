<?php

namespace App\Repositories\Undercover;

use App\Models\Undercover\UndercoverEventLog;
use App\Models\Undercover\UndercoverGame;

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
            ->pluck('word_pair_id')
            ->unique()
            ->values()
            ->all();
    }

    public function logEvent(array $attributes): UndercoverEventLog
    {
        return UndercoverEventLog::query()->create($attributes);
    }
}
