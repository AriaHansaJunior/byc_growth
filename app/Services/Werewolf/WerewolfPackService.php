<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WerewolfPackService
{
    public const ACTION_WEREWOLF_VOTE = 'werewolf_kill_vote';
    public const ACTION_WEREWOLF_FALLBACK = 'werewolf_fallback_target';
    public const ACTION_ALPHA_CONVERSION = 'alpha_conversion';
    public const ACTION_ALPHA_SKIP = 'alpha_conversion_skipped';

    public function __construct(
        protected WerewolfActionRepository $actionRepository,
        protected WerewolfEventLogger $eventLogger
    ) {
    }

    /**
     * Check whether a living player belongs to the active Werewolf hunting group.
     * Excludes Sorcerer, Minion, eliminated players, and spectators.
     */
    public function isPackMember(WerewolfParticipant $participant): bool
    {
        if (
            $participant->participant_type !== WerewolfParticipant::TYPE_PLAYER
            || $participant->participation_status !== WerewolfParticipant::STATUS_ALIVE
        ) {
            return false;
        }

        if ($participant->is_alpha_converted) {
            return true;
        }

        $assignment = $participant->roleAssignment;
        if ($assignment === null) {
            $assignment = WerewolfRoleAssignment::where('room_id', $participant->room_id)
                ->where('participant_id', $participant->id)
                ->first();
        }

        return $assignment !== null && in_array($assignment->original_role, ['werewolf', 'alpha_wolf'], true);
    }

    /**
     * Return all living members of the Werewolf hunting group in a room.
     */
    public function getLivingPackMembers(WerewolfRoom $room): Collection
    {
        return WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->with('roleAssignment')
            ->get()
            ->filter(fn (WerewolfParticipant $p) => $this->isPackMember($p))
            ->values();
    }

    /**
     * Return all eligible living targets (actual players outside the Werewolf hunting group).
     */
    public function getEligibleTargets(WerewolfRoom $room, ?WerewolfParticipant $actor = null): Collection
    {
        $packIds = $this->getLivingPackMembers($room)->pluck('id')->all();

        return WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->when(!empty($packIds), fn ($q) => $q->whereNotIn('id', $packIds))
            ->when($actor !== null, fn ($q) => $q->where('id', '!=', $actor->id))
            ->orderBy('nickname')
            ->get();
    }

    /**
     * Submit an individual Werewolf target vote, resolve consensus/tie revote, and advance when ready.
     *
     * @throws ValidationException
     */
    public function submitWerewolfTarget(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        int $targetParticipantId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $actor, $targetParticipantId, $moderatorService) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedActor */
            $lockedActor = WerewolfParticipant::where('id', $actor->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE
                || $lockedRoom->current_phase !== WerewolfModeratorService::PHASE_NIGHT_WEREWOLF
            ) {
                throw ValidationException::withMessages([
                    'phase' => ['Werewolf target selection is not active right now.'],
                ]);
            }

            if ($lockedRoom->is_paused) {
                throw ValidationException::withMessages([
                    'room' => ['The game is currently paused.'],
                ]);
            }

            if (!$this->isPackMember($lockedActor)) {
                throw ValidationException::withMessages([
                    'actor' => ['You are not part of the Werewolf hunting group.'],
                ]);
            }

            $eligibleTargets = $this->getEligibleTargets($lockedRoom, $lockedActor);
            /** @var WerewolfParticipant|null $target */
            $target = $eligibleTargets->firstWhere('id', $targetParticipantId);

            if ($target === null) {
                throw ValidationException::withMessages([
                    'target_participant_id' => ['Selected target is not eligible.'],
                ]);
            }

            $round = max(1, (int) $lockedRoom->current_round);
            $stateData = $lockedRoom->state_data ?? [];
            $nightState = $stateData['night_werewolf'][$round] ?? [
                'attempt' => 1,
                'status' => 'pending',
                'selected_victim_id' => null,
                'resolution_mode' => null,
                'alpha_decision' => null,
            ];

            if (($nightState['status'] ?? 'pending') === 'resolved') {
                throw ValidationException::withMessages([
                    'phase' => ['Werewolf victim selection for this night has already been finalized.'],
                ]);
            }

            $attempt = (int) ($nightState['attempt'] ?? 1);

            $alreadyVoted = WerewolfAction::where('room_id', $lockedRoom->id)
                ->where('phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF)
                ->where('round_number', $round)
                ->where('revote_attempt', $attempt)
                ->where('actor_participant_id', $lockedActor->id)
                ->where('action_type', self::ACTION_WEREWOLF_VOTE)
                ->exists();

            if ($alreadyVoted) {
                throw ValidationException::withMessages([
                    'target_participant_id' => ['You have already submitted your vote for this attempt.'],
                ]);
            }

            $this->actionRepository->recordAction(
                $lockedRoom,
                $lockedActor,
                self::ACTION_WEREWOLF_VOTE,
                WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
                $round,
                $target,
                1,
                $attempt,
                ['target_nickname' => $target->nickname]
            );

            $packMembers = $this->getLivingPackMembers($lockedRoom);
            $packIds = $packMembers->pluck('id')->all();

            $attemptVotes = WerewolfAction::where('room_id', $lockedRoom->id)
                ->where('phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF)
                ->where('round_number', $round)
                ->where('revote_attempt', $attempt)
                ->where('action_type', self::ACTION_WEREWOLF_VOTE)
                ->whereIn('actor_participant_id', $packIds)
                ->get();

            // Wait until all living pack members have submitted
            if ($attemptVotes->count() < count($packIds)) {
                $stateData['night_werewolf'][$round] = $nightState;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                return $lockedRoom->fresh();
            }

            // Tally votes
            $tally = [];
            foreach ($attemptVotes as $vote) {
                $tid = (int) $vote->target_participant_id;
                $tally[$tid] = ($tally[$tid] ?? 0) + max(1, (int) $vote->vote_weight);
            }

            $maxVotes = max($tally);
            $topTargets = array_keys(array_filter($tally, fn (int $c) => $c === $maxVotes));

            if (count($topTargets) > 1) {
                // Tie -> start revote attempt, keep phase in night_werewolf, reset timer
                $nextAttempt = $attempt + 1;
                $nightState['attempt'] = $nextAttempt;
                $nightState['status'] = 'revote';
                $nightState['tied_target_ids'] = $topTargets;

                $roleTurnSecs = max(
                    1,
                    (int) (($lockedRoom->phase_durations ?? [])['role_turn'] ?? WerewolfRoleTemplateService::DEFAULT_DURATIONS['role_turn'])
                );

                $stateData['night_werewolf'][$round] = $nightState;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->phase_started_at = now();
                $lockedRoom->phase_deadline_at = now()->addSeconds($roleTurnSecs);
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                $this->eventLogger->log(
                    $lockedRoom,
                    'werewolf_vote_tied',
                    WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
                    $round,
                    WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                    null,
                    null,
                    null,
                    [
                        'attempt' => $attempt,
                        'next_attempt' => $nextAttempt,
                        'tied_target_ids' => $topTargets,
                    ]
                );

                return $lockedRoom->fresh();
            }

            // Unique highest vote -> finalize victim & advance
            $winnerTargetId = (int) $topTargets[0];
            WerewolfAction::whereIn('id', $attemptVotes->pluck('id')->all())
                ->update([
                    'status' => WerewolfAction::STATUS_RESOLVED,
                    'result' => 'consensus_selected',
                ]);

            $nightState['status'] = 'resolved';
            $nightState['selected_victim_id'] = $winnerTargetId;
            $nightState['resolution_mode'] = 'consensus';
            $stateData['night_werewolf'][$round] = $nightState;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            $winnerTarget = WerewolfParticipant::find($winnerTargetId);
            $this->eventLogger->log(
                $lockedRoom,
                'werewolf_target_selected',
                WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
                $round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                $winnerTarget,
                null,
                [
                    'attempt' => $attempt,
                    'resolution_mode' => 'consensus',
                    'target_nickname' => $winnerTarget?->nickname,
                ]
            );

            return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
        });
    }

    /**
     * S7 Phase Handler Gate callback for night_werewolf.
     */
    public function handleWerewolfPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        $stateData = $lockedRoom->state_data ?? [];
        $nightState = $stateData['night_werewolf'][$round] ?? [
            'attempt' => 1,
            'status' => 'pending',
            'selected_victim_id' => null,
            'resolution_mode' => null,
        ];

        if (($nightState['status'] ?? 'pending') === 'resolved' && !empty($nightState['selected_victim_id'])) {
            return true;
        }

        if ($trigger !== 'timer_expired') {
            return false;
        }

        // Timeout fallback: CSPRNG random selection among eligible living players
        $eligibleTargets = $this->getEligibleTargets($lockedRoom);
        if ($eligibleTargets->isEmpty()) {
            $nightState['status'] = 'no_target';
            $nightState['selected_victim_id'] = null;
            $stateData['night_werewolf'][$round] = $nightState;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'werewolf_no_eligible_target',
                WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
                $round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY
            );

            return false;
        }

        $chosenIndex = random_int(0, $eligibleTargets->count() - 1);
        /** @var WerewolfParticipant $fallbackTarget */
        $fallbackTarget = $eligibleTargets->values()->get($chosenIndex);

        $packLead = $this->getLivingPackMembers($lockedRoom)->first();
        if ($packLead !== null) {
            $action = $this->actionRepository->recordAction(
                $lockedRoom,
                $packLead,
                self::ACTION_WEREWOLF_FALLBACK,
                WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
                $round,
                $fallbackTarget,
                1,
                (int) ($nightState['attempt'] ?? 1),
                ['target_nickname' => $fallbackTarget->nickname, 'reason' => 'timeout_fallback']
            );
            $action->status = WerewolfAction::STATUS_TIMED_OUT;
            $action->result = 'random_fallback';
            $action->save();
        }

        $nightState['status'] = 'resolved';
        $nightState['selected_victim_id'] = (int) $fallbackTarget->id;
        $nightState['resolution_mode'] = 'random_fallback';
        $stateData['night_werewolf'][$round] = $nightState;
        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();

        $this->eventLogger->log(
            $lockedRoom,
            'werewolf_random_fallback',
            WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
            $round,
            WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
            null,
            $fallbackTarget,
            null,
            ['target_nickname' => $fallbackTarget->nickname]
        );

        return true;
    }

    /**
     * Submit Alpha Wolf conversion decision (Use Conversion or Do Not Use).
     *
     * @throws ValidationException
     */
    public function submitAlphaDecision(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        bool $useConversion,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $actor, $useConversion, $moderatorService) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedActor */
            $lockedActor = WerewolfParticipant::where('id', $actor->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE
                || $lockedRoom->current_phase !== WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF
            ) {
                throw ValidationException::withMessages([
                    'phase' => ['Alpha Wolf decision is not active right now.'],
                ]);
            }

            if ($lockedRoom->is_paused) {
                throw ValidationException::withMessages([
                    'room' => ['The game is currently paused.'],
                ]);
            }

            /** @var WerewolfRoleAssignment|null $alphaAssignment */
            $alphaAssignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('participant_id', $lockedActor->id)
                ->lockForUpdate()
                ->first();

            if (
                $alphaAssignment === null
                || $alphaAssignment->original_role !== 'alpha_wolf'
                || $lockedActor->participant_type !== WerewolfParticipant::TYPE_PLAYER
                || $lockedActor->participation_status !== WerewolfParticipant::STATUS_ALIVE
            ) {
                throw ValidationException::withMessages([
                    'actor' => ['Only the living original Alpha Wolf may make this decision.'],
                ]);
            }

            $roleState = $alphaAssignment->role_state ?? [];
            if ((bool) ($roleState['conversion_used'] ?? false)) {
                throw ValidationException::withMessages([
                    'conversion' => ['Alpha Wolf conversion has already been used in this match.'],
                ]);
            }

            $round = max(1, (int) $lockedRoom->current_round);
            $stateData = $lockedRoom->state_data ?? [];
            $nightState = $stateData['night_werewolf'][$round] ?? [];
            $decisionsByActor = $nightState['alpha_decisions_by_actor'] ?? [];

            if (!empty($nightState['alpha_decision']) || isset($decisionsByActor[(int) $lockedActor->id])) {
                throw ValidationException::withMessages([
                    'conversion' => ['Alpha Wolf decision for this night has already been recorded.'],
                ]);
            }

            $victimId = (int) ($nightState['selected_victim_id'] ?? 0);
            /** @var WerewolfParticipant|null $victim */
            $victim = WerewolfParticipant::where('id', $victimId)
                ->where('room_id', $lockedRoom->id)
                ->where('participation_status', WerewolfParticipant::STATUS_ALIVE)
                ->lockForUpdate()
                ->first();

            if ($victim === null) {
                throw ValidationException::withMessages([
                    'target' => ['No valid pending victim is available for conversion.'],
                ]);
            }

            if (!$useConversion) {
                $action = $this->actionRepository->recordAction(
                    $lockedRoom,
                    $lockedActor,
                    self::ACTION_ALPHA_SKIP,
                    WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF,
                    $round,
                    $victim
                );
                $action->status = WerewolfAction::STATUS_RESOLVED;
                $action->result = 'skipped';
                $action->save();

                $decisionsByActor[(int) $lockedActor->id] = 'skipped';
                $nightState['alpha_decisions_by_actor'] = $decisionsByActor;

                $pendingOtherAlpha = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                    ->where('original_role', 'alpha_wolf')
                    ->whereHas('participant', function ($q) {
                        $q->where('participant_type', WerewolfParticipant::TYPE_PLAYER)
                            ->where('participation_status', WerewolfParticipant::STATUS_ALIVE);
                    })
                    ->get()
                    ->contains(function (WerewolfRoleAssignment $a) use ($decisionsByActor) {
                        $pid = (int) $a->participant_id;
                        if (isset($decisionsByActor[$pid])) {
                            return false;
                        }
                        return !((bool) (($a->role_state ?? [])['conversion_used'] ?? false));
                    });

                if (!$pendingOtherAlpha) {
                    $nightState['alpha_decision'] = 'skipped';
                }

                $stateData['night_werewolf'][$round] = $nightState;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                $this->eventLogger->log(
                    $lockedRoom,
                    'alpha_conversion_skipped',
                    WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF,
                    $round,
                    WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                    $lockedActor,
                    $victim,
                    null,
                    ['target_nickname' => $victim->nickname]
                );

                if (!$pendingOtherAlpha) {
                    return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
                }

                return $lockedRoom->fresh();
            }

            // Execute one-time Alpha conversion while preserving original_role & original_faction
            $roleState['conversion_used'] = true;
            $alphaAssignment->role_state = $roleState;
            $alphaAssignment->save();

            $victimAssignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('participant_id', $victim->id)
                ->first();

            $victim->current_faction = 'evil';
            $victim->is_alpha_converted = true;
            $victim->converted_at = now();
            $victim->save();

            // Update internal room faction counts accurately
            $livingPlayers = WerewolfParticipant::where('room_id', $lockedRoom->id)
                ->players()
                ->alive()
                ->get();
            $goodCount = $livingPlayers->where('current_faction', 'good')->count();
            $evilCount = $livingPlayers->where('current_faction', 'evil')->count();
            $loversCount = $livingPlayers->where('current_faction', 'lovers')->count();
            $settings = $lockedRoom->settings ?? [];
            $settings['good_count'] = $goodCount;
            $settings['evil_count'] = $evilCount;
            $settings['lovers_count'] = $loversCount;
            $lockedRoom->settings = $settings;

            $action = $this->actionRepository->recordAction(
                $lockedRoom,
                $lockedActor,
                self::ACTION_ALPHA_CONVERSION,
                WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF,
                $round,
                $victim
            );
            $action->status = WerewolfAction::STATUS_RESOLVED;
            $action->result = 'converted';
            $action->save();

            $decisionsByActor[(int) $lockedActor->id] = 'converted';
            $nightState['alpha_decisions_by_actor'] = $decisionsByActor;
            $nightState['alpha_decision'] = 'converted';
            $nightState['converted_participant_id'] = (int) $victim->id;
            $stateData['night_werewolf'][$round] = $nightState;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'alpha_conversion_executed',
                WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF,
                $round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                $lockedActor,
                $victim,
                null,
                [
                    'alpha_nickname' => $lockedActor->nickname,
                    'target_nickname' => $victim->nickname,
                    'target_original_role' => $victimAssignment?->original_role,
                    'target_original_faction' => $victimAssignment?->original_faction,
                    'good_count' => $goodCount,
                    'evil_count' => $evilCount,
                ]
            );

            return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
        });
    }

    /**
     * S7 Phase Handler Gate callback for night_alpha_wolf.
     */
    public function handleAlphaPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        $stateData = $lockedRoom->state_data ?? [];
        $nightState = $stateData['night_werewolf'][$round] ?? [];

        if (!empty($nightState['alpha_decision'])) {
            return true;
        }

        if ($trigger !== 'timer_expired') {
            return false;
        }

        // Timeout skips conversion without consuming Alpha's one-time ability
        $nightState['alpha_decision'] = 'timeout_skipped';
        $stateData['night_werewolf'][$round] = $nightState;
        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();

        $this->eventLogger->log(
            $lockedRoom,
            'alpha_conversion_timeout_skipped',
            WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF,
            $round,
            WerewolfEventLog::VISIBILITY_ADMIN_ONLY
        );

        return true;
    }
}
