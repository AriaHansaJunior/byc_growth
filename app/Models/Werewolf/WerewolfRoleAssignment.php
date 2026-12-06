<?php

namespace App\Models\Werewolf;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WerewolfRoleAssignment extends Model
{
    use HasFactory;

    protected $table = 'werewolf_role_assignments';

    protected $fillable = [
        'room_id',
        'participant_id',
        'assigned_role',
        'original_role',
        'original_faction',
        'assigned_at',
        'revealed_confirmed_at',
        'role_state',
    ];

    /**
     * Prevent secret role identity from leaking via default JSON/array serialization.
     */
    protected $hidden = [
        'assigned_role',
        'original_role',
        'original_faction',
        'role_state',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'revealed_confirmed_at' => 'datetime',
        'role_state' => 'array',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(WerewolfRoom::class, 'room_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(WerewolfParticipant::class, 'participant_id');
    }

    /**
     * Explicit private payload authorized strictly for the owning participant device.
     */
    public function toPrivateArray(): array
    {
        return [
            'participant_id' => (int) $this->participant_id,
            'assigned_role' => $this->assigned_role,
            'original_role' => $this->original_role,
            'original_faction' => $this->original_faction,
            'revealed_confirmed_at' => $this->revealed_confirmed_at?->toIso8601String(),
            'role_state' => $this->role_state ?? [],
        ];
    }
}
