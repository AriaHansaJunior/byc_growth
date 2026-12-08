<?php

namespace App\Models\Undercover;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UndercoverRoomPlayer extends Model
{
    protected $table = 'undercover_room_players';

    protected $fillable = [
        'room_id',
        'user_id',
        'nickname',
        'is_bot',
        'device_token_hash',
        'participation_status',
        'joined_at',
        'last_activity_at',
        'left_at',
    ];

    protected $hidden = [
        'device_token_hash',
    ];

    protected $casts = [
        'is_bot' => 'boolean',
        'joined_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'left_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(UndercoverRoom::class, 'room_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function roomScore(): HasOne
    {
        return $this->hasOne(UndercoverRoomScore::class, 'room_player_id');
    }

    public function gameParticipations(): HasMany
    {
        return $this->hasMany(UndercoverGameParticipant::class, 'room_player_id');
    }

    public function scoreAwards(): HasMany
    {
        return $this->hasMany(UndercoverGameScoreAward::class, 'room_player_id');
    }
}
