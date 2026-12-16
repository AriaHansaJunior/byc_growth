<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WerewolfEliminationService
{
    public const ACTION_HUNTER_RETALIATION = 'hunter_retaliation';
    public const ACTION_WITCH_DAY_POISON = 'witch_day_poison';
    public const SPECIAL_DEATH_TIMEOUT_SECONDS = 60;

    public function __construct(
        protected WerewolfActionRepository $actionRepository,
        protected WerewolfEventLogger $eventLogger,
        protected WerewolfSpecialRoleService $specialRoleService,
        protected WerewolfPackService $packService,
        protected WerewolfVictoryService $victoryService
    ) {
    }

    /**
     * S7 Phase Handler Gate for night_resolution.
     */
    public function handleNightResolutionGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        $stateData = $lockedRoom->state_data ?? [];
        $res = $stateData['night_resolution'][$round] ?? null;

        if (!is_array($res)) {
            $res = $this->specialRoleService->computeNightActionSummary($lockedRoom, $round);
            $stateData = $lockedRoom->state_data ?? [];
        }

        if (($res['status'] ?? null) === 'completed') {
            return true;
        }

        if (!empty($res['pending_witch_id'])) {
            $witchDeadline = !empty($res['witch_deadline_at']) ? Carbon::parse($res['witch_deadline_at']) : null;
            if ($witchDeadline === null || now()->lt($witchDeadline)) {
                return false;
            }

            $handledWitchIds = array_map('intval', $res['handled_witch_ids'] ?? []);
            $handledWitchIds[] = (int) $res['pending_witch_id'];
            $res['handled_witch_ids'] = array_values(array_unique($handledWitchIds));
            $res['pending_witch_id'] = null;
            $res['witch_timed_out'] = true;
            $res['status'] = 'witch_decision_recorded';
            $stateData['night_resolution'][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();
        }

        if (!empty($res['pending_hunter_id'])) {
            $deadline = !empty($res['hunter_deadline_at']) ? Carbon::parse($res['hunter_deadline_at']) : null;
            if ($deadline === null || now()->lt($deadline)) {
                return false;
            }

            $this->markHunterRetaliationTimedOut($lockedRoom, (int) $res['pending_hunter_id']);
            $res['pending_hunter_id'] = null;
            $res['hunter_timed_out'] = true;
            $stateData['night_resolution'][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();
        }

        $pendingIds = array_map('intval', $res['pending_eliminations'] ?? []);
        $wolfVictimId = isset($res['werewolf_victim_id']) ? (int) $res['werewolf_victim_id'] : null;
        $poisonedIds = array_map(
            'intval',
            $res['witch_poisoned_ids'] ?? (isset($res['witch_poisoned_id']) ? [$res['witch_poisoned_id']] : [])
        );

        $eliminatedRecords = $res['eliminated_records'] ?? [];

        foreach ($pendingIds as $pid) {
            $killedByWolf = ($pid === $wolfVictimId)
                && empty($res['alpha_converted'])
                && empty($res['prevented_by_doctor'])
                && empty($res['prevented_by_witch_heal']);
            $cause = (in_array($pid, $poisonedIds, true) && !$killedByWolf)
                ? 'witch_poison'
                : 'werewolf_attack';
            $this->eliminateWithLoversChain($lockedRoom, $pid, $cause, 'night_resolution', $round, $eliminatedRecords);
        }

        // Check if any newly eliminated player is a Witch with an unused Death Potion
        $handledWitchIds = array_map('intval', $res['handled_witch_ids'] ?? []);
        $pendingWitchId = $this->findPendingWitchId($lockedRoom, $eliminatedRecords, $handledWitchIds);
        if ($pendingWitchId !== null) {
            $witchDeadline = now()->addSeconds(self::SPECIAL_DEATH_TIMEOUT_SECONDS);
            $res['status'] = 'awaiting_witch_death_potion';
            $res['pending_witch_id'] = $pendingWitchId;
            $res['witch_deadline_at'] = $witchDeadline->toIso8601String();
            $res['eliminated_records'] = $eliminatedRecords;
            $stateData['night_resolution'][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->phase_deadline_at = $witchDeadline;
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            return false;
        }

        // Check if any newly eliminated player is an eligible Hunter who has not retaliated yet
        $pendingHunterId = $this->findPendingHunterId($lockedRoom, $eliminatedRecords);
        if ($pendingHunterId !== null) {
            $hunterDeadline = now()->addSeconds(self::SPECIAL_DEATH_TIMEOUT_SECONDS);
            $res['status'] = 'awaiting_hunter';
            $res['pending_hunter_id'] = $pendingHunterId;
            $res['hunter_deadline_at'] = $hunterDeadline->toIso8601String();
            $res['eliminated_records'] = $eliminatedRecords;
            $stateData['night_resolution'][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->phase_deadline_at = $hunterDeadline;
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            return false;
        }

        return $this->finalizeNightResolution($lockedRoom, $round, $res, $eliminatedRecords);
    }

    /**
     * S7 Phase Handler Gate for day_resolution.
     */
    public function handleDayResolutionGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        $stateData = $lockedRoom->state_data ?? [];
        $res = $stateData['day_resolution'][$round] ?? null;

        if (!is_array($res)) {
            return false;
        }

        if (in_array($res['status'] ?? null, ['completed', 'completed_stale'], true)) {
            return true;
        }

        if (($res['outcome'] ?? null) === 'no_elimination_abstain' || empty($res['selected_candidate_id'])) {
            $res['status'] = 'completed';
            $res['eliminated_records'] = [];
            $stateData['day_resolution'][$round] = $res;
            $stateData['public_announcements'][] = [
                'type' => 'day_elimination',
                'message' => 'No one was eliminated by today\'s vote.',
                'round' => $round,
            ];
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'day_resolution_completed',
                WerewolfModeratorService::PHASE_DAY_RESOLUTION,
                $round,
                WerewolfEventLog::VISIBILITY_PUBLIC,
                null,
                null,
                null,
                ['outcome' => 'no_elimination']
            );

            $this->victoryService->evaluateAndCompleteIfWon(
                $lockedRoom,
                WerewolfModeratorService::PHASE_DAY_RESOLUTION,
                $round
            );

            return true;
        }

        if (!empty($res['pending_hunter_id'])) {
            $deadline = !empty($res['hunter_deadline_at']) ? Carbon::parse($res['hunter_deadline_at']) : null;
            if ($deadline === null || now()->lt($deadline)) {
                return false;
            }

            $this->markHunterRetaliationTimedOut($lockedRoom, (int) $res['pending_hunter_id']);
            $res['pending_hunter_id'] = null;
            $res['hunter_timed_out'] = true;

            return $this->finalizeDayResolution($lockedRoom, $round, $res, $res['eliminated_records'] ?? []);
        }

        $candidateId = (int) $res['selected_candidate_id'];
        /** @var WerewolfParticipant|null $candidate */
        $candidate = WerewolfParticipant::where('id', $candidateId)
            ->where('room_id', $lockedRoom->id)
            ->players()
            ->first();

        $eliminatedRecords = $res['eliminated_records'] ?? [];

        // If candidate is already dead before processing began (stale)
        if ($candidate === null || ($candidate->participation_status !== WerewolfParticipant::STATUS_ALIVE && empty($eliminatedRecords))) {
            $res['status'] = 'completed_stale';
            $stateData['day_resolution'][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            return true;
        }

        // Witch Day-vote Death Potion exception (60s window; early-return without bumping state_version on repeated polls)
        if (($res['status'] ?? null) === 'awaiting_witch_death_potion' && empty($res['witch_day_decision'])) {
            $witchDeadline = !empty($res['witch_deadline_at']) ? Carbon::parse($res['witch_deadline_at']) : null;
            if ($witchDeadline === null || now()->lt($witchDeadline)) {
                return false;
            }

            $res['witch_day_decision'] = 'timed_out_skipped';
            $res['pending_witch_id'] = null;
            $res['status'] = 'witch_decision_recorded';
            $stateData['day_resolution'][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();
        } elseif (empty($res['witch_day_decision']) && $candidate->participation_status === WerewolfParticipant::STATUS_ALIVE) {
            $witchState = $this->specialRoleService->getWitchEliminationPotionState($candidate);
            if ($witchState['can_use_death_potion']) {
                $witchDeadline = now()->addSeconds(self::SPECIAL_DEATH_TIMEOUT_SECONDS);
                $res['status'] = 'awaiting_witch_death_potion';
                $res['pending_witch_id'] = (int) $candidate->id;
                $res['witch_deadline_at'] = $witchDeadline->toIso8601String();
                $stateData['day_resolution'][$round] = $res;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->phase_deadline_at = $witchDeadline;
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                return false;
            }
        }

        // Execute Day-vote candidate elimination + Lovers chain
        if ($candidate->participation_status === WerewolfParticipant::STATUS_ALIVE) {
            $this->eliminateWithLoversChain($lockedRoom, $candidate->id, 'day_vote', 'day_resolution', $round, $eliminatedRecords);
        }

        // Execute Witch Day-vote Death Potion target if used
        if (!empty($res['witch_day_poison_target_id'])) {
            $this->eliminateWithLoversChain(
                $lockedRoom,
                (int) $res['witch_day_poison_target_id'],
                'witch_poison',
                'day_resolution',
                $round,
                $eliminatedRecords
            );
        }

        // Check for Hunter retaliation among newly eliminated players
        $pendingHunterId = $this->findPendingHunterId($lockedRoom, $eliminatedRecords);
        if ($pendingHunterId !== null) {
            $hunterDeadline = now()->addSeconds(self::SPECIAL_DEATH_TIMEOUT_SECONDS);
            $res['status'] = 'awaiting_hunter';
            $res['pending_hunter_id'] = $pendingHunterId;
            $res['hunter_deadline_at'] = $hunterDeadline->toIso8601String();
            $res['eliminated_records'] = $eliminatedRecords;
            $stateData['day_resolution'][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->phase_deadline_at = $hunterDeadline;
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            return false;
        }

        return $this->finalizeDayResolution($lockedRoom, $round, $res, $eliminatedRecords);
    }

    /**
     * Submit Witch's last-breath Death Potion (or skip) upon elimination during Night or Day resolution.
     *
     * @throws ValidationException
     */
    public function submitWitchDayDeathPotion(
        WerewolfRoom $room,
        WerewolfParticipant $witch,
        ?int $targetId,
        bool $skip,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $witch, $targetId, $skip, $moderatorService) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedWitch */
            $lockedWitch = WerewolfParticipant::where('id', $witch->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            $phase = $lockedRoom->current_phase;
            if (
                $lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE
                || !in_array($phase, [WerewolfModeratorService::PHASE_NIGHT_RESOLUTION, WerewolfModeratorService::PHASE_DAY_RESOLUTION], true)
            ) {
                throw ValidationException::withMessages(['witch' => ['Witch last-breath potion window is not active right now.']]);
            }

            $round = max(1, (int) $lockedRoom->current_round);
            $resKey = $phase === WerewolfModeratorService::PHASE_NIGHT_RESOLUTION ? 'night_resolution' : 'day_resolution';
            $stateData = $lockedRoom->state_data ?? [];
            $res = $stateData[$resKey][$round] ?? [];

            if (
                ($res['status'] ?? null) !== 'awaiting_witch_death_potion'
                || (int) ($res['pending_witch_id'] ?? 0) !== (int) $lockedWitch->id
            ) {
                throw ValidationException::withMessages(['witch' => ['Witch last-breath potion window is not active for you.']]);
            }

            $witchState = $this->specialRoleService->getWitchEliminationPotionState($lockedWitch);
            if (!$witchState['can_use_death_potion']) {
                throw ValidationException::withMessages(['witch' => ['Death Potion is not available.']]);
            }

            $handledWitchIds = array_map('intval', $res['handled_witch_ids'] ?? []);
            $handledWitchIds[] = (int) $lockedWitch->id;
            $res['handled_witch_ids'] = array_values(array_unique($handledWitchIds));

            if ($skip) {
                $res['witch_day_decision'] = 'skipped';
                $res['pending_witch_id'] = null;
            } else {
                if ($targetId === null || $targetId === (int) $lockedWitch->id) {
                    throw ValidationException::withMessages(['target_participant_id' => ['Select another living player to poison.']]);
                }

                $target = WerewolfParticipant::where('id', $targetId)
                    ->where('room_id', $lockedRoom->id)
                    ->players()
                    ->alive()
                    ->lockForUpdate()
                    ->first();

                if ($target === null) {
                    throw ValidationException::withMessages(['target_participant_id' => ['Selected target is not eligible.']]);
                }

                /** @var WerewolfRoleAssignment $assignment */
                $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                    ->where('participant_id', $lockedWitch->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $roleState = $assignment->role_state ?? [];
                $roleState['poison_potion_used'] = true;
                $assignment->role_state = $roleState;
                $assignment->save();

                $action = $this->actionRepository->recordAction(
                    $lockedRoom,
                    $lockedWitch,
                    self::ACTION_WITCH_DAY_POISON,
                    $phase,
                    $round,
                    $target
                );
                $action->status = WerewolfAction::STATUS_RESOLVED;
                $action->result = 'poisoned';
                $action->save();

                if ($resKey === 'night_resolution') {
                    $eliminatedRecords = $res['eliminated_records'] ?? [];
                    $this->eliminateWithLoversChain($lockedRoom, (int) $target->id, 'witch_poison', $phase, $round, $eliminatedRecords);
                    $res['eliminated_records'] = $eliminatedRecords;
                } else {
                    $res['witch_day_poison_target_id'] = (int) $target->id;
                }

                $res['witch_day_decision'] = 'poisoned';
                $res['pending_witch_id'] = null;
            }

            $res['status'] = 'witch_decision_recorded';
            $stateData[$resKey][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            $completed = $resKey === 'night_resolution'
                ? $this->handleNightResolutionGate($lockedRoom, 'action_completed')
                : $this->handleDayResolutionGate($lockedRoom, 'action_completed');

            if ($completed) {
                return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
            }

            return $lockedRoom->fresh();
        });
    }

    /**
     * Submit Hunter retaliation target after Hunter is eliminated during Night or Day resolution.
     *
     * @throws ValidationException
     */
    public function submitHunterRetaliation(
        WerewolfRoom $room,
        WerewolfParticipant $hunter,
        int $targetId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $hunter, $targetId, $moderatorService) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedHunter */
            $lockedHunter = WerewolfParticipant::where('id', $hunter->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            $phase = $lockedRoom->current_phase;
            if (
                $lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE
                || !in_array($phase, [WerewolfModeratorService::PHASE_NIGHT_RESOLUTION, WerewolfModeratorService::PHASE_DAY_RESOLUTION], true)
            ) {
                throw ValidationException::withMessages(['hunter' => ['Hunter retaliation is not active right now.']]);
            }

            $round = max(1, (int) $lockedRoom->current_round);
            $key = $phase === WerewolfModeratorService::PHASE_NIGHT_RESOLUTION ? 'night_resolution' : 'day_resolution';
            $stateData = $lockedRoom->state_data ?? [];
            $res = $stateData[$key][$round] ?? [];

            if (($res['status'] ?? null) !== 'awaiting_hunter' || (int) ($res['pending_hunter_id'] ?? 0) !== (int) $lockedHunter->id) {
                throw ValidationException::withMessages(['hunter' => ['Hunter retaliation is not pending for you.']]);
            }

            /** @var WerewolfRoleAssignment $assignment */
            $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('participant_id', $lockedHunter->id)
                ->lockForUpdate()
                ->firstOrFail();

            $roleState = $assignment->role_state ?? [];
            if ($assignment->original_role !== 'hunter' || $lockedHunter->is_alpha_converted || !empty($roleState['retaliation_used'])) {
                throw ValidationException::withMessages(['hunter' => ['Hunter retaliation has already been used or is unavailable.']]);
            }

            if ($targetId === (int) $lockedHunter->id) {
                throw ValidationException::withMessages(['target_participant_id' => ['Hunter cannot target themselves.']]);
            }

            $target = WerewolfParticipant::where('id', $targetId)
                ->where('room_id', $lockedRoom->id)
                ->players()
                ->alive()
                ->lockForUpdate()
                ->first();

            if ($target === null) {
                throw ValidationException::withMessages(['target_participant_id' => ['Selected retaliation target is not eligible.']]);
            }

            $roleState['retaliation_used'] = true;
            $assignment->role_state = $roleState;
            $assignment->save();

            $action = $this->actionRepository->recordAction(
                $lockedRoom,
                $lockedHunter,
                self::ACTION_HUNTER_RETALIATION,
                $phase,
                $round,
                $target
            );
            $action->status = WerewolfAction::STATUS_RESOLVED;
            $action->result = 'hunter_eliminated_target';
            $action->save();

            $eliminatedRecords = $res['eliminated_records'] ?? [];
            $this->eliminateWithLoversChain($lockedRoom, $target->id, 'hunter_retaliation', $phase, $round, $eliminatedRecords);

            $res['pending_hunter_id'] = null;
            $res['eliminated_records'] = $eliminatedRecords;
            $stateData[$key][$round] = $res;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            // Check if the Hunter's target (or their Lover) was ANOTHER Hunter (multi-Hunter guard)
            $nextHunterId = $this->findPendingHunterId($lockedRoom, $eliminatedRecords);
            if ($nextHunterId !== null) {
                $nextDeadline = now()->addSeconds(self::SPECIAL_DEATH_TIMEOUT_SECONDS);
                $res['status'] = 'awaiting_hunter';
                $res['pending_hunter_id'] = $nextHunterId;
                $res['hunter_deadline_at'] = $nextDeadline->toIso8601String();
                $stateData[$key][$round] = $res;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->phase_deadline_at = $nextDeadline;
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                return $lockedRoom->fresh();
            }

            if ($key === 'night_resolution') {
                $this->finalizeNightResolution($lockedRoom, $round, $res, $eliminatedRecords);
            } else {
                $this->finalizeDayResolution($lockedRoom, $round, $res, $eliminatedRecords);
            }

            return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
        });
    }

    /**
     * Authoritative S12 victory-evaluation boundary snapshot.
     */
    public function getPostResolutionSummary(WerewolfRoom $room): array
    {
        $living = WerewolfParticipant::where('room_id', $room->id)->players()->alive()->get();
        $livingPackCount = $this->packService->getLivingPackMembers($room)->count();
        $activePairs = WerewolfLover::where('room_id', $room->id)->active()->count();

        return [
            'living_good_count' => $living->where('current_faction', 'good')->count(),
            'living_evil_count' => $living->where('current_faction', 'evil')->count(),
            'living_lovers_count' => $living->where('current_faction', 'lovers')->count(),
            'living_pack_count' => $livingPackCount,
            'active_lover_pairs_count' => $activePairs,
            'total_living_players' => $living->count(),
        ];
    }

    /**
     * Eliminate a participant idempotently and immediately cascade to any living Lover partner.
     */
    private function eliminateWithLoversChain(
        WerewolfRoom $lockedRoom,
        int $participantId,
        string $cause,
        string $phase,
        int $round,
        array &$eliminatedRecords
    ): void {
        /** @var WerewolfParticipant|null $target */
        $target = WerewolfParticipant::where('id', $participantId)
            ->where('room_id', $lockedRoom->id)
            ->players()
            ->lockForUpdate()
            ->first();

        if ($target === null || $target->participation_status !== WerewolfParticipant::STATUS_ALIVE) {
            return;
        }

        $target->participation_status = WerewolfParticipant::STATUS_ELIMINATED;
        $target->elimination_reason = $cause;
        $target->eliminated_at = now();
        $target->save();

        $eliminatedRecords[] = [
            'participant_id' => (int) $target->id,
            'nickname' => $target->nickname,
            'cause' => $cause,
            'is_chain' => $cause === 'lovers_chain',
        ];

        $this->eventLogger->log(
            $lockedRoom,
            'participant_eliminated',
            $phase,
            $round,
            WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
            null,
            $target,
            null,
            [
                'nickname' => $target->nickname,
                'cause' => $cause,
                'is_chain' => $cause === 'lovers_chain',
            ]
        );

        // Lovers Chain Elimination (applies to Good+Good, Evil+Evil, and Good+Evil)
        $pair = WerewolfLover::where('room_id', $lockedRoom->id)
            ->active()
            ->where(function ($q) use ($target) {
                $q->where('first_lover_id', $target->id)
                    ->orWhere('second_lover_id', $target->id);
            })
            ->lockForUpdate()
            ->first();

        if ($pair !== null) {
            $pair->status = WerewolfLover::STATUS_DECEASED;
            $pair->save();

            $partnerId = (int) $pair->first_lover_id === (int) $target->id
                ? (int) $pair->second_lover_id
                : (int) $pair->first_lover_id;

            $this->eliminateWithLoversChain($lockedRoom, $partnerId, 'lovers_chain', $phase, $round, $eliminatedRecords);
        }
    }

    private function findPendingWitchId(WerewolfRoom $lockedRoom, array $eliminatedRecords, array $handledWitchIds = []): ?int
    {
        foreach ($eliminatedRecords as $rec) {
            $pid = (int) ($rec['participant_id'] ?? 0);
            if ($pid <= 0 || in_array($pid, $handledWitchIds, true)) {
                continue;
            }
            $participant = WerewolfParticipant::find($pid);
            if ($participant === null) {
                continue;
            }
            $witchState = $this->specialRoleService->getWitchEliminationPotionState($participant);
            if ($witchState['can_use_death_potion']) {
                return $pid;
            }
        }

        return null;
    }

    private function findPendingHunterId(WerewolfRoom $lockedRoom, array $eliminatedRecords): ?int
    {
        foreach ($eliminatedRecords as $rec) {
            $pid = (int) ($rec['participant_id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            $participant = WerewolfParticipant::find($pid);
            $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('participant_id', $pid)
                ->first();

            if (
                $participant !== null
                && $assignment !== null
                && $assignment->original_role === 'hunter'
                && !$participant->is_alpha_converted
                && empty($assignment->role_state['retaliation_used'])
            ) {
                return $pid;
            }
        }

        return null;
    }

    private function markHunterRetaliationTimedOut(WerewolfRoom $lockedRoom, int $hunterId): void
    {
        /** @var WerewolfRoleAssignment|null $assignment */
        $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
            ->where('participant_id', $hunterId)
            ->lockForUpdate()
            ->first();

        if ($assignment !== null) {
            $roleState = $assignment->role_state ?? [];
            $roleState['retaliation_used'] = true;
            $roleState['retaliation_timed_out'] = true;
            $assignment->role_state = $roleState;
            $assignment->save();
        }
    }

    private function finalizeNightResolution(WerewolfRoom $lockedRoom, int $round, array $res, array $eliminatedRecords): bool
    {
        $res['status'] = 'completed';
        $res['eliminated_records'] = $eliminatedRecords;
        $res['completed_at'] = now()->toIso8601String();

        $stateData = $lockedRoom->state_data ?? [];
        $stateData['night_resolution'][$round] = $res;

        $names = array_values(array_unique(array_column($eliminatedRecords, 'nickname')));
        $eliminatedIds = array_values(array_unique(array_map('intval', array_column($eliminatedRecords, 'participant_id'))));
        $eliminatedEvents = array_values(array_map(fn (array $rec) => [
            'participant_id' => (int) ($rec['participant_id'] ?? 0),
            'nickname' => (string) ($rec['nickname'] ?? ''),
            'cause' => (string) ($rec['cause'] ?? 'werewolf_attack'),
        ], $eliminatedRecords));
        $narrationText = empty($names)
            ? 'No one was eliminated last night.'
            : 'Eliminated last night: ' . implode(', ', $names) . '.';

        $stateData['public_announcements'][] = [
            'type' => 'night_deaths',
            'message' => $narrationText,
            'eliminated_ids' => $eliminatedIds,
            'eliminated_events' => $eliminatedEvents,
            'round' => $round,
        ];

        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();
        $this->syncFactionCounts($lockedRoom);

        $this->eventLogger->log(
            $lockedRoom,
            'night_resolution_completed',
            WerewolfModeratorService::PHASE_NIGHT_RESOLUTION,
            $round,
            WerewolfEventLog::VISIBILITY_PUBLIC,
            null,
            null,
            null,
            ['eliminated_nicknames' => $names]
        );

        $this->victoryService->evaluateAndCompleteIfWon(
            $lockedRoom,
            WerewolfModeratorService::PHASE_NIGHT_RESOLUTION,
            $round
        );

        return true;
    }

    private function finalizeDayResolution(WerewolfRoom $lockedRoom, int $round, array $res, array $eliminatedRecords): bool
    {
        $res['status'] = 'completed';
        $res['eliminated_records'] = $eliminatedRecords;
        $res['completed_at'] = now()->toIso8601String();

        $stateData = $lockedRoom->state_data ?? [];
        $stateData['day_resolution'][$round] = $res;

        $names = array_values(array_unique(array_column($eliminatedRecords, 'nickname')));
        $eliminatedIds = array_values(array_unique(array_map('intval', array_column($eliminatedRecords, 'participant_id'))));
        $eliminatedEvents = array_values(array_map(fn (array $rec) => [
            'participant_id' => (int) ($rec['participant_id'] ?? 0),
            'nickname' => (string) ($rec['nickname'] ?? ''),
            'cause' => (string) ($rec['cause'] ?? 'day_vote'),
        ], $eliminatedRecords));
        $narrationText = empty($names)
            ? 'No one was eliminated today.'
            : 'Eliminated today: ' . implode(', ', $names) . '.';

        $stateData['public_announcements'][] = [
            'type' => 'day_elimination',
            'message' => $narrationText,
            'eliminated_ids' => $eliminatedIds,
            'eliminated_events' => $eliminatedEvents,
            'round' => $round,
        ];

        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();
        $this->syncFactionCounts($lockedRoom);

        $this->eventLogger->log(
            $lockedRoom,
            'day_resolution_completed',
            WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            $round,
            WerewolfEventLog::VISIBILITY_PUBLIC,
            null,
            null,
            null,
            ['eliminated_nicknames' => $names]
        );

        $this->victoryService->evaluateAndCompleteIfWon(
            $lockedRoom,
            WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            $round
        );

        return true;
    }

    private function syncFactionCounts(WerewolfRoom $lockedRoom): void
    {
        $living = WerewolfParticipant::where('room_id', $lockedRoom->id)->players()->alive()->get();
        $settings = $lockedRoom->settings ?? [];
        $settings['good_count'] = $living->where('current_faction', 'good')->count();
        $settings['evil_count'] = $living->where('current_faction', 'evil')->count();
        $settings['lovers_count'] = $living->where('current_faction', 'lovers')->count();
        $lockedRoom->settings = $settings;
        $lockedRoom->save();
    }
}
