<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverElimination extends Model
{
    protected $table = 'undercover_eliminations';

    public $timestamps = false;

    protected $fillable = [
        'game_id',
        'round_id',
        'participant_id',
        'elimination_cause',
        'triggered_by_participant_id',
        'source_action_id',
        'elimination_sequence',
        'is_direct_vote_elimination',
        'joy_fool_bonus_eligible',
        'created_at',
    ];

    protected $casts = [
        'elimination_sequence' => 'integer',
        'is_direct_vote_elimination' => 'boolean',
        'joy_fool_bonus_eligible' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(UndercoverRound::class, 'round_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'participant_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'triggered_by_participant_id');
    }

    public function sourceAction(): BelongsTo
    {
        return $this->belongsTo(UndercoverAction::class, 'source_action_id');
    }
}
