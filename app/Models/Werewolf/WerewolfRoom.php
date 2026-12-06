<?php

namespace App\Models\Werewolf;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WerewolfRoom extends Model
{
    use HasFactory;

    protected $table = 'werewolf_rooms';

    public const STATUS_WAITING = 'waiting';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    protected $attributes = [
        'joined_players_count' => 0,
        'status' => self::STATUS_WAITING,
        'current_phase' => 'lobby',
        'current_round' => 0,
        'is_paused' => false,
        'state_version' => 1,
    ];

    protected $fillable = [
        'room_code',
        'created_by_user_id',
        'player_capacity',
        'joined_players_count',
        'status',
        'role_distribution',
        'enabled_optional_roles',
        'phase_durations',
        'settings',
        'current_phase',
        'current_round',
        'phase_started_at',
        'phase_deadline_at',
        'is_paused',
        'paused_remaining_seconds',
        'state_version',
        'state_data',
        'winning_faction',
        'result_summary',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'player_capacity' => 'integer',
        'joined_players_count' => 'integer',
        'role_distribution' => 'array',
        'enabled_optional_roles' => 'array',
        'phase_durations' => 'array',
        'settings' => 'array',
        'current_round' => 'integer',
        'phase_started_at' => 'datetime',
        'phase_deadline_at' => 'datetime',
        'is_paused' => 'boolean',
        'paused_remaining_seconds' => 'integer',
        'state_version' => 'integer',
        'state_data' => 'array',
        'result_summary' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(WerewolfParticipant::class, 'room_id');
    }

    public function players(): HasMany
    {
        return $this->hasMany(WerewolfParticipant::class, 'room_id')
            ->where('participant_type', WerewolfParticipant::TYPE_PLAYER);
    }

    public function spectators(): HasMany
    {
        return $this->hasMany(WerewolfParticipant::class, 'room_id')
            ->where('participant_type', WerewolfParticipant::TYPE_SPECTATOR);
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(WerewolfRoleAssignment::class, 'room_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(WerewolfAction::class, 'room_id');
    }

    public function eventLogs(): HasMany
    {
        return $this->hasMany(WerewolfEventLog::class, 'room_id');
    }

    public function lovers(): HasMany
    {
        return $this->hasMany(WerewolfLover::class, 'room_id');
    }

    public function scopeJoinable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_WAITING);
    }

    public function scopeCompletedHistory(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED)
            ->orderByDesc('completed_at')
            ->orderByDesc('id');
    }
}
