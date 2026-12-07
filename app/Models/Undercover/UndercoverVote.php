<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class UndercoverVote extends Model
{
    protected $table = 'undercover_votes';

    protected $fillable = [
        'game_id',
        'round_id',
        'attempt_number',
        'voter_participant_id',
        'target_participant_id',
        'submitted_at',
    ];

    protected $hidden = [
        'voter_participant_id',
        'target_participant_id',
    ];

    protected $casts = [
        'attempt_number' => 'integer',
        'submitted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $vote): void {
            if ($vote->target_participant_id !== null && (int) $vote->voter_participant_id === (int) $vote->target_participant_id) {
                throw new InvalidArgumentException('Self-voting is not allowed.');
            }
        });
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(UndercoverRound::class, 'round_id');
    }

    public function voter(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'voter_participant_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'target_participant_id');
    }
}
