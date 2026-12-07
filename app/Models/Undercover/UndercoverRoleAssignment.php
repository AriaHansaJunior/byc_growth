<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverRoleAssignment extends Model
{
    protected $table = 'undercover_role_assignments';

    protected $fillable = [
        'game_id',
        'game_participant_id',
        'base_role',
        'special_role',
        'assigned_word',
        'original_assignment',
    ];

    protected $hidden = [
        'base_role',
        'special_role',
        'assigned_word',
        'original_assignment',
    ];

    protected $casts = [
        'original_assignment' => 'array',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'game_participant_id');
    }
}
