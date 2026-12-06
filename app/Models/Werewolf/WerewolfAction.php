<?php

namespace App\Models\Werewolf;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WerewolfAction extends Model
{
    use HasFactory;

    protected $table = 'werewolf_actions';

    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_TIMED_OUT = 'timed_out';

    protected $fillable = [
        'room_id',
        'actor_participant_id',
        'target_participant_id',
        'action_type',
        'phase',
        'round_number',
        'revote_attempt',
        'vote_weight',
        'status',
        'result',
        'metadata',
        'submitted_at',
    ];

    protected $casts = [
        'round_number' => 'integer',
        'revote_attempt' => 'integer',
        'vote_weight' => 'integer',
        'metadata' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(WerewolfRoom::class, 'room_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(WerewolfParticipant::class, 'actor_participant_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(WerewolfParticipant::class, 'target_participant_id');
    }

    public function scopeForPhaseRound(Builder $query, string $phase, int $roundNumber, ?string $actionType = null): Builder
    {
        $query->where('phase', $phase)->where('round_number', $roundNumber);
        if ($actionType !== null) {
            $query->where('action_type', $actionType);
        }

        return $query;
    }
}
