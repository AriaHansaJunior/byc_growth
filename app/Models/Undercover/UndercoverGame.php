<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UndercoverGame extends Model
{
    protected $table = 'undercover_games';

    protected $fillable = [
        'room_id',
        'game_number',
        'status',
        'total_players',
        'word_pair_id',
        'word_selection_mode',
        'civilian_word_snapshot',
        'undercover_word_snapshot',
        'word_category_snapshot',
        'word_difficulty_snapshot',
        'word_source_snapshot',
        'configuration_snapshot',
        'current_round_number',
        'current_phase',
        'winning_result_id',
        'started_at',
        'completed_at',
    ];

    protected $hidden = [
        'civilian_word_snapshot',
        'undercover_word_snapshot',
    ];

    protected $casts = [
        'game_number' => 'integer',
        'total_players' => 'integer',
        'configuration_snapshot' => 'array',
        'current_round_number' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(UndercoverRoom::class, 'room_id');
    }

    public function wordPair(): BelongsTo
    {
        return $this->belongsTo(UndercoverWordPair::class, 'word_pair_id');
    }

    public function roleConfigs(): HasMany
    {
        return $this->hasMany(UndercoverGameRoleConfig::class, 'game_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(UndercoverGameParticipant::class, 'game_id');
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UndercoverRoleAssignment::class, 'game_id');
    }

    public function lovers(): HasOne
    {
        return $this->hasOne(UndercoverLover::class, 'game_id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(UndercoverRound::class, 'game_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(UndercoverAction::class, 'game_id');
    }

    public function eliminations(): HasMany
    {
        return $this->hasMany(UndercoverElimination::class, 'game_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(UndercoverGameResult::class, 'game_id');
    }

    public function scoreAwards(): HasMany
    {
        return $this->hasMany(UndercoverGameScoreAward::class, 'game_id');
    }
}
