<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverGameResult extends Model
{
    protected $table = 'undercover_game_results';

    protected $fillable = [
        'game_id',
        'result_type',
        'winning_factions',
        'winner_participant_ids',
        'final_round',
        'result_summary',
        'completed_at',
    ];

    protected $casts = [
        'winning_factions' => 'array',
        'winner_participant_ids' => 'array',
        'final_round' => 'integer',
        'result_summary' => 'array',
        'completed_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }
}
