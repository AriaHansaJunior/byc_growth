<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UndercoverRound extends Model
{
    protected $table = 'undercover_rounds';

    protected $fillable = [
        'game_id',
        'round_number',
        'status',
        'current_phase',
        'speaking_order',
        'current_speaker_id',
        'voting_attempt',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'round_number' => 'integer',
        'speaking_order' => 'array',
        'voting_attempt' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function currentSpeaker(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'current_speaker_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(UndercoverVote::class, 'round_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(UndercoverAction::class, 'round_id');
    }

    public function eliminations(): HasMany
    {
        return $this->hasMany(UndercoverElimination::class, 'round_id');
    }
}
