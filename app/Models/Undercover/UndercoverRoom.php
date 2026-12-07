<?php

namespace App\Models\Undercover;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UndercoverRoom extends Model
{
    protected $table = 'undercover_rooms';

    protected $fillable = [
        'created_by_user_id',
        'room_code',
        'status',
        'last_activity_at',
        'closed_at',
    ];

    protected $casts = [
        'last_activity_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function players(): HasMany
    {
        return $this->hasMany(UndercoverRoomPlayer::class, 'room_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(UndercoverRoomScore::class, 'room_id');
    }

    public function games(): HasMany
    {
        return $this->hasMany(UndercoverGame::class, 'room_id');
    }

    public function eventLogs(): HasMany
    {
        return $this->hasMany(UndercoverEventLog::class, 'room_id');
    }
}
