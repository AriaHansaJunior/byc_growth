<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndercoverGameRoleConfig extends Model
{
    protected $table = 'undercover_game_role_configs';

    protected $fillable = [
        'game_id',
        'configuration_type',
        'role_key',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }
}
