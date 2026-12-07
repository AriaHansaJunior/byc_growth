<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverAction extends Model
{
    protected $table = 'undercover_actions';

    protected $fillable = [
        'game_id',
        'round_id',
        'actor_participant_id',
        'action_type',
        'target_participant_id',
        'metadata',
        'status',
        'deadline_at',
        'resolved_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'deadline_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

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

    public function target(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'target_participant_id');
    }
}
