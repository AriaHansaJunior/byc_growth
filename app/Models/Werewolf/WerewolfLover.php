<?php

namespace App\Models\Werewolf;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WerewolfLover extends Model
{
    use HasFactory;

    protected $table = 'werewolf_lovers';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_BROKEN = 'broken';
    public const STATUS_DECEASED = 'deceased';

    protected $fillable = [
        'room_id',
        'cupid_participant_id',
        'first_lover_id',
        'second_lover_id',
        'status',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(WerewolfRoom::class, 'room_id');
    }

    public function cupid(): BelongsTo
    {
        return $this->belongsTo(WerewolfParticipant::class, 'cupid_participant_id');
    }

    public function firstLover(): BelongsTo
    {
        return $this->belongsTo(WerewolfParticipant::class, 'first_lover_id');
    }

    public function secondLover(): BelongsTo
    {
        return $this->belongsTo(WerewolfParticipant::class, 'second_lover_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}
