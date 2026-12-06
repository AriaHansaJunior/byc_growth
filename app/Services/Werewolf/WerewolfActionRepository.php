<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Database\Eloquent\Collection;

class WerewolfActionRepository
{
    /**
     * Record a participant action (night action, day vote, revote, or special ability trigger).
     */
    public function recordAction(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        string $actionType,
        string $phase,
        int $roundNumber,
        ?WerewolfParticipant $target = null,
        int $voteWeight = 1,
        int $revoteAttempt = 0,
        ?array $metadata = null
    ): WerewolfAction {
        return WerewolfAction::create([
            'room_id' => $room->id,
            'actor_participant_id' => $actor->id,
            'target_participant_id' => $target?->id,
            'action_type' => $actionType,
            'phase' => $phase,
            'round_number' => $roundNumber,
            'revote_attempt' => $revoteAttempt,
            'vote_weight' => $voteWeight,
            'status' => WerewolfAction::STATUS_SUBMITTED,
            'metadata' => $metadata,
            'submitted_at' => now(),
        ]);
    }

    /**
     * Retrieve submitted actions for a specific room, phase, and round.
     */
    public function getForPhaseRound(
        WerewolfRoom $room,
        string $phase,
        int $roundNumber,
        ?string $actionType = null
    ): Collection {
        return WerewolfAction::where('room_id', $room->id)
            ->forPhaseRound($phase, $roundNumber, $actionType)
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();
    }
}
