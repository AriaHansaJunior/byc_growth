<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Collection;

class WerewolfVictoryService
{
    public const FACTION_GOOD = 'good';
    public const FACTION_EVIL = 'evil';
    public const FACTION_LOVERS = 'lovers';

    public function __construct(
        protected WerewolfPackService $packService,
        protected WerewolfEventLogger $eventLogger
    ) {
    }

    /**
     * Authoritative living faction counts and independent active killing-threat metrics (OQ-17).
     */
    public function getVictorySummary(WerewolfRoom $room): array
    {
        $living = WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->with('roleAssignment')
            ->get();

        $livingGood = $living->where('current_faction', self::FACTION_GOOD)->values();
        $livingEvil = $living->where('current_faction', self::FACTION_EVIL)->values();
        $livingLovers = $living->where('current_faction', self::FACTION_LOVERS)->values();

        $livingPackMembers = $this->packService->getLivingPackMembers($room);

        $thirdFactionThreats = $livingLovers->filter(
            fn (WerewolfParticipant $participant) => $this->isActiveKillingThreat($participant)
        )->values();

        return [
            'living_good_count' => $livingGood->count(),
            'living_evil_count' => $livingEvil->count(),
            'living_lovers_count' => $livingLovers->count(),
            'total_living_players' => $living->count(),
            'living_pack_count' => $livingPackMembers->count(),
            'third_faction_killing_threats_count' => $thirdFactionThreats->count(),
            'third_faction_threat_ids' => $thirdFactionThreats->pluck('id')->map('intval')->values()->all(),
            'living_players' => $living,
            'living_good_ids' => $livingGood->pluck('id')->map('intval')->values()->all(),
            'living_evil_ids' => $livingEvil->pluck('id')->map('intval')->values()->all(),
            'living_lovers_ids' => $livingLovers->pluck('id')->map('intval')->values()->all(),
        ];
    }

    /**
     * Determine whether a living participant retains an effective offensive/killing capability.
     *
     * Does NOT treat Sorcerer, Seer, Doctor, Minion, Cupid, Mayor, or consumed abilities as killing threats.
     */
    public function isActiveKillingThreat(WerewolfParticipant $participant): bool
    {
        if (
            $participant->participant_type !== WerewolfParticipant::TYPE_PLAYER
            || $participant->participation_status !== WerewolfParticipant::STATUS_ALIVE
        ) {
            return false;
        }

        // 1. Werewolf hunting-group membership (Werewolf, Alpha Wolf, or Alpha-converted)
        if ($this->packService->isPackMember($participant)) {
            return true;
        }

        // 2. Non-converted Witch who still holds an unused Death Potion
        $assignment = $participant->roleAssignment;
        if (
            !$participant->is_alpha_converted
            && $assignment !== null
            && $assignment->original_role === 'witch'
            && empty($assignment->role_state['poison_potion_used'])
        ) {
            return true;
        }

        return false;
    }

    /**
     * Evaluate victory conditions in strict priority order without mutating room state.
     *
     * Priority:
     * 1. Third Faction (Lovers): exactly 2 living players forming an active cross-faction Lovers pair.
     * 2. Good Faction: living_evil_count === 0, third_faction_killing_threats_count === 0, living_good_count > 0.
     * 3. Evil Faction: living_evil_count > 0 && living_evil_count >= living_good_count.
     */
    public function evaluateVictory(WerewolfRoom $room): ?array
    {
        if ($room->status === WerewolfRoom::STATUS_COMPLETED || $room->winning_faction !== null) {
            return is_array($room->result_summary) ? $room->result_summary : [
                'winning_faction' => $room->winning_faction,
            ];
        }

        $summary = $this->getVictorySummary($room);

        // Priority 1: Third Faction (Lovers)
        if (
            $summary['total_living_players'] === 2
            && $summary['living_lovers_count'] === 2
        ) {
            $livingIds = $summary['living_lovers_ids'];
            sort($livingIds);

            $activePair = WerewolfLover::where('room_id', $room->id)
                ->active()
                ->get()
                ->first(function (WerewolfLover $pair) use ($livingIds) {
                    $pairIds = [(int) $pair->first_lover_id, (int) $pair->second_lover_id];
                    sort($pairIds);

                    return $pairIds === $livingIds;
                });

            if ($activePair !== null) {
                return [
                    'winning_faction' => self::FACTION_LOVERS,
                    'victory_condition' => 'third_faction_final_two',
                    'winner_participant_ids' => $livingIds,
                    'summary' => $this->publicSummaryCounts($summary),
                ];
            }
        }

        // Priority 2: Good Faction (requires at least 1 living Good player; uncovered 0-Good/0-Evil cases stay unresolved)
        if (
            $summary['living_good_count'] > 0
            && $summary['living_evil_count'] === 0
            && $summary['third_faction_killing_threats_count'] === 0
        ) {
            return [
                'winning_faction' => self::FACTION_GOOD,
                'victory_condition' => 'all_evil_and_threats_eliminated',
                'winner_participant_ids' => $summary['living_good_ids'],
                'summary' => $this->publicSummaryCounts($summary),
            ];
        }

        // Priority 3: Evil Faction (actual living Evil population parity; Third Faction is NOT added to Evil)
        if (
            $summary['living_evil_count'] > 0
            && $summary['living_evil_count'] >= $summary['living_good_count']
        ) {
            return [
                'winning_faction' => self::FACTION_EVIL,
                'victory_condition' => 'evil_parity_reached',
                'winner_participant_ids' => $summary['living_evil_ids'],
                'summary' => $this->publicSummaryCounts($summary),
            ];
        }

        return null;
    }

    /**
     * Evaluate victory on a locked room after S11 resolution completes and persist completion idempotently.
     */
    public function evaluateAndCompleteIfWon(WerewolfRoom $lockedRoom, string $sourcePhase, int $round): ?array
    {
        if ($lockedRoom->status === WerewolfRoom::STATUS_COMPLETED || $lockedRoom->winning_faction !== null) {
            return is_array($lockedRoom->result_summary) ? $lockedRoom->result_summary : null;
        }

        $evaluation = $this->evaluateVictory($lockedRoom);
        if ($evaluation === null) {
            return null;
        }

        $completedAt = now();
        $resultSummary = [
            'winning_faction' => $evaluation['winning_faction'],
            'victory_condition' => $evaluation['victory_condition'],
            'winner_participant_ids' => $evaluation['winner_participant_ids'],
            'final_round' => $round,
            'source_phase' => $sourcePhase,
            'counts' => $evaluation['summary'],
            'completed_at' => $completedAt->toIso8601String(),
            'idempotency_key' => "victory_{$sourcePhase}_{$round}",
        ];

        $stateData = $lockedRoom->state_data ?? [];
        $stateData['victory'] = $resultSummary;
        $stateData['awaiting_handler'] = false;
        $stateData['awaiting_handler_phase'] = null;
        $stateData['public_announcements'][] = [
            'type' => 'game_completed',
            'winning_faction' => $evaluation['winning_faction'],
            'message' => $this->victoryAnnouncementText($evaluation['winning_faction']),
            'round' => $round,
        ];

        $lockedRoom->status = WerewolfRoom::STATUS_COMPLETED;
        $lockedRoom->winning_faction = $evaluation['winning_faction'];
        $lockedRoom->result_summary = $resultSummary;
        $lockedRoom->completed_at = $completedAt;
        $lockedRoom->is_paused = false;
        $lockedRoom->paused_remaining_seconds = null;
        $lockedRoom->phase_deadline_at = null;
        $lockedRoom->state_data = $stateData;
        $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
        $lockedRoom->save();

        $this->eventLogger->log(
            $lockedRoom,
            'game_completed',
            $sourcePhase,
            $round,
            WerewolfEventLog::VISIBILITY_PUBLIC,
            null,
            null,
            null,
            [
                'winning_faction' => $evaluation['winning_faction'],
                'victory_condition' => $evaluation['victory_condition'],
                'final_round' => $round,
                'counts' => $evaluation['summary'],
            ]
        );

        return $resultSummary;
    }

    public function victoryAnnouncementText(string $winningFaction): string
    {
        return match ($winningFaction) {
            self::FACTION_GOOD => 'Good Faction wins! All Werewolves and active threats have been eliminated.',
            self::FACTION_EVIL => 'Evil Faction wins! The Werewolves have achieved parity with the village.',
            self::FACTION_LOVERS => 'Lovers (Third Faction) win! The bound pair are the final two survivors.',
            default => 'The match has concluded.',
        };
    }

    private function publicSummaryCounts(array $summary): array
    {
        return [
            'living_good_count' => $summary['living_good_count'],
            'living_evil_count' => $summary['living_evil_count'],
            'living_lovers_count' => $summary['living_lovers_count'],
            'total_living_players' => $summary['total_living_players'],
            'living_pack_count' => $summary['living_pack_count'],
            'third_faction_killing_threats_count' => $summary['third_faction_killing_threats_count'],
        ];
    }
}
