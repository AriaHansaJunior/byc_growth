<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverEventLog extends Model
{
    protected $table = 'undercover_event_logs';

    public $timestamps = false;

    protected $fillable = [
        'room_id',
        'game_id',
        'round_id',
        'actor_participant_id',
        'event_type',
        'visibility',
        'metadata',
        'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(UndercoverRoom::class, 'room_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(UndercoverRound::class, 'round_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'actor_participant_id');
    }
}
