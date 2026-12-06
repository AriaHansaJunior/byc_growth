<?php

namespace App\Models\Werewolf;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WerewolfEventLog extends Model
{
    use HasFactory;

    protected $table = 'werewolf_event_logs';

    public const VISIBILITY_PUBLIC = 'public';
    public const VISIBILITY_ROLE_PRIVATE = 'role_private';
    public const VISIBILITY_ADMIN_ONLY = 'admin_only';

    protected $fillable = [
        'room_id',
        'actor_participant_id',
        'target_participant_id',
        'event_type',
        'phase',
        'round_number',
        'visibility',
        'visible_to_role',
        'metadata',
        'occurred_at',
    ];

    protected $casts = [
        'round_number' => 'integer',
        'metadata' => 'array',
        'occurred_at' => 'datetime',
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

    public function scopePublicVisible(Builder $query): Builder
    {
        return $query->where('visibility', self::VISIBILITY_PUBLIC);
    }

    public function scopeAdminVisible(Builder $query): Builder
    {
        return $query->orderBy('occurred_at')->orderBy('id');
    }
}
