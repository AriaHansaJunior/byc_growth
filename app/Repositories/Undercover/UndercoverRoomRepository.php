<?php

namespace App\Repositories\Undercover;

use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomPlayer;
use App\Models\Undercover\UndercoverRoomScore;

class UndercoverRoomRepository
{
    public function findByCode(string $roomCode): ?UndercoverRoom
    {
        return UndercoverRoom::query()->where('room_code', $roomCode)->first();
    }

    public function createRoom(array $attributes): UndercoverRoom
    {
        return UndercoverRoom::query()->create($attributes);
    }

    public function findPlayerByTokenHash(int $roomId, string $tokenHash): ?UndercoverRoomPlayer
    {
        return UndercoverRoomPlayer::query()
            ->where('room_id', $roomId)
            ->where('device_token_hash', $tokenHash)
            ->first();
    }

    public function ensureRoomScore(int $roomId, int $roomPlayerId): UndercoverRoomScore
    {
        return UndercoverRoomScore::query()->firstOrCreate(
            ['room_id' => $roomId, 'room_player_id' => $roomPlayerId],
            ['total_score' => 0, 'games_played' => 0, 'games_won' => 0, 'joy_fool_bonus_total' => 0]
        );
    }
}
