<?php

namespace App\Models\Werewolf;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WerewolfParticipant extends Model
{
    use HasFactory;

    protected $table = 'werewolf_participants';

    public const TYPE_PLAYER = 'player';
    public const TYPE_SPECTATOR = 'spectator';

    public const CONN_CONNECTED = 'connected';
    public const CONN_DISCONNECTED = 'disconnected';

    public const STATUS_ALIVE = 'alive';
    public const STATUS_ELIMINATED = 'eliminated';
    public const STATUS_KICKED = 'kicked';

    protected $fillable = [
        'room_id',
        'nickname',
        'device_token_hash',
        'participant_type',
        'is_bot',
        'connection_status',
        'participation_status',
        'current_faction',
        'is_alpha_converted',
        'converted_at',
        'elimination_reason',
        'joined_at',
        'last_activity_at',
        'disconnected_at',
        'eliminated_at',
        'kicked_at',
    ];

    /**
     * Protect sensitive token hash and secret faction/role fields from automatic serialization.
     */
    protected $hidden = [
        'device_token_hash',
        'current_faction',
        'is_alpha_converted',
        'converted_at',
        'roleAssignment',
    ];

    protected $casts = [
        'is_bot' => 'boolean',
        'is_alpha_converted' => 'boolean',
        'converted_at' => 'datetime',
        'joined_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'disconnected_at' => 'datetime',
        'eliminated_at' => 'datetime',
        'kicked_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(WerewolfRoom::class, 'room_id');
    }

    public function roleAssignment(): HasOne
    {
        return $this->hasOne(WerewolfRoleAssignment::class, 'participant_id');
    }

    public function submittedActions(): HasMany
    {
        return $this->hasMany(WerewolfAction::class, 'actor_participant_id');
    }

    public function targetedActions(): HasMany
    {
        return $this->hasMany(WerewolfAction::class, 'target_participant_id');
    }

    public function scopePlayers(Builder $query): Builder
    {
        return $query->where('participant_type', self::TYPE_PLAYER);
    }

    public function scopeSpectators(Builder $query): Builder
    {
        return $query->where('participant_type', self::TYPE_SPECTATOR);
    }

    public function scopeAlive(Builder $query): Builder
    {
        return $query->where('participation_status', self::STATUS_ALIVE);
    }

    public function scopeConnected(Builder $query): Builder
    {
        return $query->where('connection_status', self::CONN_CONNECTED);
    }

    /**
     * Explicit public-safe representation (never leaks token hashes, roles, or secret faction).
     */
    public function toPublicArray(): array
    {
        return [
            'id' => (int) $this->id,
            'nickname' => $this->nickname,
            'participant_type' => $this->participant_type,
            'participation_status' => $this->participation_status,
            'is_alive' => $this->participation_status === self::STATUS_ALIVE,
        ];
    }

    /**
     * Explicit admin-moderator representation (includes join time & connection status).
     */
    public function toModeratorArray(): array
    {
        return [
            'id' => (int) $this->id,
            'nickname' => $this->nickname,
            'participant_type' => $this->participant_type,
            'is_bot' => (bool) $this->is_bot,
            'connection_status' => $this->connection_status,
            'participation_status' => $this->participation_status,
            'current_faction' => $this->current_faction,
            'is_alpha_converted' => (bool) $this->is_alpha_converted,
            'elimination_reason' => $this->elimination_reason,
            'joined_at' => $this->joined_at?->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'disconnected_at' => $this->disconnected_at?->toIso8601String(),
            'eliminated_at' => $this->eliminated_at?->toIso8601String(),
        ];
    }
}
