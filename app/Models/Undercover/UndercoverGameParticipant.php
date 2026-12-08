<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UndercoverGameParticipant extends Model
{
    protected $table = 'undercover_game_participants';

    protected $fillable = [
        'game_id',
        'room_player_id',
        'nickname_snapshot',
        'participation_status',
        'eliminated_at',
        'elimination_cause',
        'elimination_round',
        'is_ghost_voter',
        'card_confirmed_at',
    ];

    protected $casts = [
        'eliminated_at' => 'datetime',
        'elimination_round' => 'integer',
        'is_ghost_voter' => 'boolean',
        'card_confirmed_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function roomPlayer(): BelongsTo
    {
        return $this->belongsTo(UndercoverRoomPlayer::class, 'room_player_id');
    }

    public function roleAssignment(): HasOne
    {
        return $this->hasOne(UndercoverRoleAssignment::class, 'game_participant_id');
    }

    public function elimination(): HasOne
    {
        return $this->hasOne(UndercoverElimination::class, 'participant_id');
    }

    public function scoreAward(): HasOne
    {
        return $this->hasOne(UndercoverGameScoreAward::class, 'game_participant_id');
    }

    public function castVotes(): HasMany
    {
        return $this->hasMany(UndercoverVote::class, 'voter_participant_id');
    }
}
