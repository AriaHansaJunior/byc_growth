<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverRoomScore extends Model
{
    protected $table = 'undercover_room_scores';

    protected $fillable = [
        'room_id',
        'room_player_id',
        'total_score',
        'games_played',
        'games_won',
        'joy_fool_bonus_total',
    ];

    protected $casts = [
        'total_score' => 'integer',
        'games_played' => 'integer',
        'games_won' => 'integer',
        'joy_fool_bonus_total' => 'integer',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(UndercoverRoom::class, 'room_id');
    }

    public function roomPlayer(): BelongsTo
    {
        return $this->belongsTo(UndercoverRoomPlayer::class, 'room_player_id');
    }
}
