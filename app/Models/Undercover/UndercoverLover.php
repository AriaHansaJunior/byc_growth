<?php

namespace App\Models\Undercover;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class UndercoverLover extends Model
{
    protected $table = 'undercover_lovers';

    protected $fillable = [
        'game_id',
        'first_participant_id',
        'second_participant_id',
        'status',
    ];

    protected $attributes = [
        'status' => 'active',
    ];

    protected $hidden = [
        'first_participant_id',
        'second_participant_id',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $lover): void {
            if ((int) $lover->first_participant_id === (int) $lover->second_participant_id) {
                throw new InvalidArgumentException('Lovers must be two different participants.');
            }

            $first = UndercoverGameParticipant::query()->find($lover->first_participant_id);
            $second = UndercoverGameParticipant::query()->find($lover->second_participant_id);

            if (!$first || !$second || (int) $first->game_id !== (int) $lover->game_id || (int) $second->game_id !== (int) $lover->game_id) {
                throw new InvalidArgumentException('Both Lovers participants must belong to the same game.');
            }
        });
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(UndercoverGame::class, 'game_id');
    }

    public function firstParticipant(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'first_participant_id');
    }

    public function secondParticipant(): BelongsTo
    {
        return $this->belongsTo(UndercoverGameParticipant::class, 'second_participant_id');
    }
}
