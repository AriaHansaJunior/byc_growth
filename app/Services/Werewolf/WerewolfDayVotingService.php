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

class WerewolfDayVotingService
{
    public const ACTION_DAY_VOTE = 'day_vote';
    public const ACTION_MAYOR_CLAIM = 'mayor_claim';

    public function __construct(
        protected WerewolfActionRepository $actionRepository,
        protected WerewolfEventLogger $eventLogger
    ) {
    }

    /**
     * Return all living eligible voters / targets in a room.
     */
    public function getLivingPlayers(WerewolfRoom $room): Collection
    {
        return WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->orderBy('nickname')
            ->get();
    }

    /**
     * Return eligible daytime voting targets for a specific voter (excludes self per OQ-13).
     */
    public function getEligibleTargets(WerewolfRoom $room, WerewolfParticipant $voter): Collection
    {
        return $this->getLivingPlayers($room)
            ->filter(fn (WerewolfParticipant $p) => (int) $p->id !== (int) $voter->id)
            ->values();
    }

    /**
     * Determine authoritative vote weight for a living player (Mayor = 2 hidden, 4 claimed; others = 1).
     */
    public function getVoteWeight(WerewolfParticipant $voter): int
    {
        if ($voter->is_alpha_converted) {
            return 1;
        }

        $assignment = $voter->roleAssignment ?? WerewolfRoleAssignment::where('room_id', $voter->room_id)
            ->where('participant_id', $voter->id)
            ->first();

        if ($assignment === null || $assignment->original_role !== 'mayor') {
            return 1;
        }

        $claimed = (bool) ($assignment->role_state['claimed'] ?? false);

        return $claimed ? 4 : 2;
    }

    /**
     * Check whether the participant is an un-claimed living Mayor eligible to reveal during Day phases.
     */
    public function canClaimMayor(WerewolfRoom $room, WerewolfParticipant $participant): bool
    {
        if (
            $room->status !== WerewolfRoom::STATUS_ACTIVE
            || !in_array($room->current_phase, [WerewolfModeratorService::PHASE_DAY_DISCUSSION, WerewolfModeratorService::PHASE_DAY_VOTING], true)
            || $participant->participant_type !== WerewolfParticipant::TYPE_PLAYER
            || $participant->participation_status !== WerewolfParticipant::STATUS_ALIVE
            || $participant->is_alpha_converted
        ) {
            return false;
        }

        $assignment = $participant->roleAssignment ?? WerewolfRoleAssignment::where('room_id', $room->id)
            ->where('participant_id', $participant->id)
            ->first();

        if ($assignment === null || $assignment->original_role !== 'mayor') {
            return false;
        }

        return !((bool) ($assignment->role_state['claimed'] ?? false));
    }

    /**
     * Manually reveal Mayor identity once during Day Discussion/Voting to raise vote weight from 2 to 4.
     *
     * @throws ValidationException
     */
    public function claimMayorIdentity(WerewolfRoom $room, WerewolfParticipant $actor): WerewolfRoom
    {
        return DB::transaction(function () use ($room, $actor) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedActor */
            $lockedActor = WerewolfParticipant::where('id', $actor->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$this->canClaimMayor($lockedRoom, $lockedActor)) {
                throw ValidationException::withMessages([
                    'mayor' => ['Mayor identity cannot be claimed right now or has already been revealed.'],
                ]);
            }

            /** @var WerewolfRoleAssignment $assignment */
            $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('participant_id', $lockedActor->id)
                ->lockForUpdate()
                ->firstOrFail();

            $roleState = $assignment->role_state ?? [];
            $roleState['claimed'] = true;
            $roleState['claimed_at'] = now()->toIso8601String();
            $assignment->role_state = $roleState;
            $assignment->save();

            $round = max(1, (int) $lockedRoom->current_round);
            $action = $this->actionRepository->recordAction(
                $lockedRoom,
                $lockedActor,
                self::ACTION_MAYOR_CLAIM,
                $lockedRoom->current_phase,
                $round,
                null,
                4,
                0,
                ['nickname' => $lockedActor->nickname]
            );
            $action->status = WerewolfAction::STATUS_RESOLVED;
            $action->result = 'mayor_claimed';
            $action->save();

            $stateData = $lockedRoom->state_data ?? [];
            $stateData['public_announcements'][] = [
                'type' => 'mayor_revealed',
                'mayor_nickname' => $lockedActor->nickname,
                'message' => "{$lockedActor->nickname} has publicly claimed the Mayor title (4 votes)!",
                'round' => $round,
            ];
            $lockedRoom->state_data = $stateData;
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'mayor_revealed',
                $lockedRoom->current_phase,
                $round,
                WerewolfEventLog::VISIBILITY_PUBLIC,
                $lockedActor,
                null,
                null,
                ['nickname' => $lockedActor->nickname]
            );

            return $lockedRoom->fresh();
        });
    }

    /**
     * Submit an individual daytime elimination vote, tally weights, handle ties/revotes, and hand off to day_resolution.
     *
     * @throws ValidationException
     */
    public function submitDayVote(
        WerewolfRoom $room,
        WerewolfParticipant $voter,
        ?int $targetId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $voter, $targetId, $moderatorService) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedVoter */
            $lockedVoter = WerewolfParticipant::where('id', $voter->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE
                || $lockedRoom->current_phase !== WerewolfModeratorService::PHASE_DAY_VOTING
            ) {
                throw ValidationException::withMessages(['phase' => ['Daytime voting is not active right now.']]);
            }

            if ($lockedRoom->is_paused) {
                throw ValidationException::withMessages(['room' => ['The game is currently paused.']]);
            }

            if (
                $lockedVoter->participant_type !== WerewolfParticipant::TYPE_PLAYER
                || $lockedVoter->participation_status !== WerewolfParticipant::STATUS_ALIVE
            ) {
                throw ValidationException::withMessages(['voter' => ['Only living players may vote.']]);
            }

            $isAbstain = $targetId === null || $targetId <= 0;
            $target = null;

            if (!$isAbstain) {
                if ($targetId === (int) $lockedVoter->id) {
                    throw ValidationException::withMessages(['target_participant_id' => ['You cannot vote for yourself.']]);
                }

                $eligibleTargets = $this->getEligibleTargets($lockedRoom, $lockedVoter);
                /** @var WerewolfParticipant|null $target */
                $target = $eligibleTargets->firstWhere('id', $targetId);
                if ($target === null) {
                    throw ValidationException::withMessages(['target_participant_id' => ['Selected voting target is not eligible.']]);
                }
            }

            $round = max(1, (int) $lockedRoom->current_round);
            $stateData = $lockedRoom->state_data ?? [];
            $voteState = $stateData['day_voting'][$round] ?? [
                'attempt' => 1,
                'status' => 'pending',
            ];

            if (($voteState['status'] ?? 'pending') === 'resolved') {
                throw ValidationException::withMessages(['phase' => ['Daytime voting for this round has already concluded.']]);
            }

            $attempt = (int) ($voteState['attempt'] ?? 1);

            $alreadyVoted = WerewolfAction::where('room_id', $lockedRoom->id)
                ->where('phase', WerewolfModeratorService::PHASE_DAY_VOTING)
                ->where('round_number', $round)
                ->where('revote_attempt', $attempt)
                ->where('actor_participant_id', $lockedVoter->id)
                ->where('action_type', self::ACTION_DAY_VOTE)
                ->exists();

            if ($alreadyVoted) {
                throw ValidationException::withMessages(['target_participant_id' => ['You have already submitted your vote for this attempt.']]);
            }

            $weight = $this->getVoteWeight($lockedVoter);

            $action = $this->actionRepository->recordAction(
                $lockedRoom,
                $lockedVoter,
                self::ACTION_DAY_VOTE,
                WerewolfModeratorService::PHASE_DAY_VOTING,
                $round,
                $target,
                $weight,
                $attempt,
                $isAbstain
                    ? ['abstained' => true]
                    : ['target_nickname' => $target->nickname]
            );
            if ($isAbstain) {
                $action->result = 'abstain';
                $action->save();
            }

            $livingPlayers = $this->getLivingPlayers($lockedRoom);
            $livingIds = $livingPlayers->pluck('id')->all();

            $attemptVotes = WerewolfAction::where('room_id', $lockedRoom->id)
                ->where('phase', WerewolfModeratorService::PHASE_DAY_VOTING)
                ->where('round_number', $round)
                ->where('revote_attempt', $attempt)
                ->where('action_type', self::ACTION_DAY_VOTE)
                ->whereIn('actor_participant_id', $livingIds)
                ->get();

            if ($attemptVotes->count() < count($livingIds)) {
                $stateData['day_voting'][$round] = $voteState;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                return $lockedRoom->fresh();
            }

            $resolved = $this->tallyAndResolveOrRevote($lockedRoom, $round, $attempt, $attemptVotes, $livingPlayers);

            if ($resolved) {
                return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
            }

            return $lockedRoom->fresh();
        });
    }

    /**
     * S7 Phase Handler Gate callback for day_voting.
     */
    public function handleDayVotingPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        $stateData = $lockedRoom->state_data ?? [];
        if (!empty($stateData['day_resolution'][$round]['idempotency_key'] ?? null)) {
            return true;
        }

        if ($trigger !== 'timer_expired') {
            return false;
        }

        $attempt = (int) ($stateData['day_voting'][$round]['attempt'] ?? 1);
        $livingPlayers = $this->getLivingPlayers($lockedRoom);
        $livingIds = $livingPlayers->pluck('id')->all();

        $attemptVotes = WerewolfAction::where('room_id', $lockedRoom->id)
            ->where('phase', WerewolfModeratorService::PHASE_DAY_VOTING)
            ->where('round_number', $round)
            ->where('revote_attempt', $attempt)
            ->where('action_type', self::ACTION_DAY_VOTE)
            ->whereIn('actor_participant_id', $livingIds)
            ->get();

        // Abstention rule (OQ-14): non-voters/disconnected players abstain on timeout
        if ($attemptVotes->isEmpty()) {
            $stateData['day_voting'][$round] = [
                'attempt' => $attempt,
                'status' => 'resolved',
            ];
            $stateData['day_resolution'][$round] = [
                'room_id' => (int) $lockedRoom->id,
                'round' => $round,
                'attempt' => $attempt,
                'selected_candidate_id' => null,
                'selected_candidate_nickname' => null,
                'vote_totals' => [],
                'abstentions' => count($livingIds),
                'outcome' => 'no_elimination_abstain',
                'status' => 'pending_resolution',
                'completed_at' => now()->toIso8601String(),
                'idempotency_key' => "day_{$round}_attempt_{$attempt}_abstain",
            ];
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'day_voting_completed',
                WerewolfModeratorService::PHASE_DAY_VOTING,
                $round,
                WerewolfEventLog::VISIBILITY_PUBLIC,
                null,
                null,
                null,
                ['outcome' => 'no_elimination_abstain']
            );

            return true;
        }

        return $this->tallyAndResolveOrRevote($lockedRoom, $round, $attempt, $attemptVotes, $livingPlayers);
    }

    /**
     * Tally weighted votes, trigger revote on tie, or persist S11 day_resolution handoff on unique winner.
     */
    private function tallyAndResolveOrRevote(
        WerewolfRoom $lockedRoom,
        int $round,
        int $attempt,
        Collection $attemptVotes,
        Collection $livingPlayers
    ): bool {
        $tally = [];
        $abstainWeight = 0;
        $abstainCount = 0;
        foreach ($attemptVotes as $vote) {
            if ($vote->target_participant_id === null) {
                $abstainWeight += max(1, (int) $vote->vote_weight);
                $abstainCount++;
                continue;
            }
            $tid = (int) $vote->target_participant_id;
            $tally[$tid] = ($tally[$tid] ?? 0) + max(1, (int) $vote->vote_weight);
        }

        $stateData = $lockedRoom->state_data ?? [];
        $maxVotes = !empty($tally) ? max($tally) : 0;

        // If everyone skipped/abstained or skip votes >= highest candidate vote, skip elimination today
        if (empty($tally) || $abstainWeight >= $maxVotes) {
            WerewolfAction::whereIn('id', $attemptVotes->pluck('id')->all())
                ->whereNotNull('target_participant_id')
                ->update([
                    'status' => WerewolfAction::STATUS_RESOLVED,
                    'result' => 'day_vote_skipped',
                ]);

            $stateData['day_voting'][$round] = [
                'attempt' => $attempt,
                'status' => 'resolved',
            ];
            $stateData['day_resolution'][$round] = [
                'room_id' => (int) $lockedRoom->id,
                'round' => $round,
                'attempt' => $attempt,
                'selected_candidate_id' => null,
                'selected_candidate_nickname' => null,
                'vote_totals' => [],
                'abstentions' => $abstainCount + max(0, $livingPlayers->count() - $attemptVotes->count()),
                'outcome' => 'no_elimination_abstain',
                'status' => 'pending_resolution',
                'completed_at' => now()->toIso8601String(),
                'idempotency_key' => "day_{$round}_attempt_{$attempt}_abstain",
            ];
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'day_voting_completed',
                WerewolfModeratorService::PHASE_DAY_VOTING,
                $round,
                WerewolfEventLog::VISIBILITY_PUBLIC,
                null,
                null,
                null,
                ['outcome' => 'no_elimination_abstain']
            );

            return true;
        }

        arsort($tally);
        $topTargetIds = array_keys(array_filter($tally, fn (int $c) => $c === $maxVotes));

        if (count($topTargetIds) > 1) {
            $nextAttempt = $attempt + 1;
            $stateData['day_voting'][$round] = [
                'attempt' => $nextAttempt,
                'status' => 'revote',
                'tied_target_ids' => $topTargetIds,
            ];

            $votingSecs = max(
                1,
                (int) (($lockedRoom->phase_durations ?? [])['voting'] ?? WerewolfNarrationCatalog::DEFAULT_VOTING_SECONDS)
            );

            $lockedRoom->state_data = $stateData;
            $lockedRoom->phase_started_at = now();
            $lockedRoom->phase_deadline_at = now()->addSeconds($votingSecs);
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'day_vote_tied',
                WerewolfModeratorService::PHASE_DAY_VOTING,
                $round,
                WerewolfEventLog::VISIBILITY_PUBLIC,
                null,
                null,
                null,
                ['attempt' => $attempt, 'next_attempt' => $nextAttempt]
            );

            return false;
        }

        $winnerId = (int) $topTargetIds[0];
        /** @var WerewolfParticipant|null $winner */
        $winner = $livingPlayers->firstWhere('id', $winnerId);

        WerewolfAction::whereIn('id', $attemptVotes->pluck('id')->all())
            ->update([
                'status' => WerewolfAction::STATUS_RESOLVED,
                'result' => 'day_candidate_selected',
            ]);

        $sortedTotals = [];
        foreach ($tally as $tid => $votesCount) {
            $candidate = $livingPlayers->firstWhere('id', $tid);
            $sortedTotals[] = [
                'participant_id' => (int) $tid,
                'nickname' => $candidate?->nickname ?? 'Unknown',
                'votes' => (int) $votesCount,
            ];
        }

        $stateData['day_voting'][$round] = [
            'attempt' => $attempt,
            'status' => 'resolved',
            'selected_candidate_id' => $winnerId,
        ];

        $stateData['day_resolution'][$round] = [
            'room_id' => (int) $lockedRoom->id,
            'round' => $round,
            'attempt' => $attempt,
            'selected_candidate_id' => $winnerId,
            'selected_candidate_nickname' => $winner?->nickname,
            'vote_totals' => $sortedTotals,
            'abstentions' => max(0, $livingPlayers->count() - $attemptVotes->count()),
            'outcome' => 'candidate_selected',
            'status' => 'pending_elimination',
            'completed_at' => now()->toIso8601String(),
            'idempotency_key' => "day_{$round}_attempt_{$attempt}",
        ];

        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();

        $this->eventLogger->log(
            $lockedRoom,
            'day_voting_completed',
            WerewolfModeratorService::PHASE_DAY_VOTING,
            $round,
            WerewolfEventLog::VISIBILITY_PUBLIC,
            null,
            $winner,
            null,
            [
                'selected_candidate_nickname' => $winner?->nickname,
                'vote_totals' => $sortedTotals,
            ]
        );

        return true;
    }
}
