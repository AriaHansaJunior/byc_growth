<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverGameScoreAward extends Model
{
    protected $table = 'undercover_game_score_awards';

    public $timestamps = false;

    protected $fillable = [
        'game_id',
        'game_participant_id',
        'room_player_id',
        'base_points',
        'joy_fool_bonus',
        'total_points',
        'result_type',
        'award_classification',
        'awarded_at',
        'created_at',
    ];

    protected $casts = [
        'base_points' => 'integer',
        'joy_fool_bonus' => 'integer',
        'total_points' => 'integer',
        'awarded_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function gameParticipant(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'game_participant_id');
    }

    public function roomPlayer(): BelongsTo
    {
        return $this->belongsTo(UndercoverRoomPlayer::class, 'room_player_id');
    }
}
