<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use InvalidArgumentException;

class WerewolfParticipantRepository
{
    /**
     * Hash a raw client device token using SHA-256 before database persistence.
     */
    public static function hashDeviceToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /**
     * Persist a participant (player or spectator) in a room.
     */
    public function createParticipant(WerewolfRoom $room, array $attributes): WerewolfParticipant
    {
        $attributes['room_id'] = $room->id;

        return WerewolfParticipant::create($attributes);
    }

    /**
     * Find a participant in a room using the raw device token.
     */
    public function findByRawToken(WerewolfRoom $room, string $rawToken): ?WerewolfParticipant
    {
        return WerewolfParticipant::where('room_id', $room->id)
            ->where('device_token_hash', self::hashDeviceToken($rawToken))
            ->first();
    }

    /**
     * Persist a private role assignment for a playable participant (never for spectators).
     */
    public function assignRole(
        WerewolfParticipant $participant,
        string $role,
        string $faction,
        ?array $roleState = null
    ): WerewolfRoleAssignment {
        if ($participant->participant_type !== WerewolfParticipant::TYPE_PLAYER) {
            throw new InvalidArgumentException('Spectators cannot receive a playable role assignment.');
        }

        return WerewolfRoleAssignment::create([
            'room_id' => $participant->room_id,
            'participant_id' => $participant->id,
            'assigned_role' => $role,
            'original_role' => $role,
            'original_faction' => $faction,
            'assigned_at' => now(),
            'role_state' => $roleState,
        ]);
    }

    /**
     * Persist a Lovers relationship while preventing Cupid self-selection, self-pairing, or conflicting pairings in the same room.
     */
    public function createLoverPair(
        WerewolfRoom $room,
        WerewolfParticipant $first,
        WerewolfParticipant $second,
        ?WerewolfParticipant $cupid = null
    ): WerewolfLover {
        if ($cupid !== null && ($first->id === $cupid->id || $second->id === $cupid->id)) {
            throw new InvalidArgumentException('Cupid cannot select themselves as a Lover.');
        }

        if ($first->id === $second->id) {
            throw new InvalidArgumentException('A participant cannot be paired with themselves.');
        }

        $conflictExists = WerewolfLover::where('room_id', $room->id)
            ->where(function ($q) use ($first, $second) {
                $q->whereIn('first_lover_id', [$first->id, $second->id])
                  ->orWhereIn('second_lover_id', [$first->id, $second->id]);
            })
            ->exists();

        if ($conflictExists) {
            throw new InvalidArgumentException('One or both participants are already in a Lovers relationship in this room.');
        }

        return WerewolfLover::create([
            'room_id' => $room->id,
            'cupid_participant_id' => $cupid?->id,
            'first_lover_id' => $first->id,
            'second_lover_id' => $second->id,
            'status' => WerewolfLover::STATUS_ACTIVE,
        ]);
    }
}
