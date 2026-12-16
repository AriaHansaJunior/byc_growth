<?php

namespace App\Services\Werewolf;

use App\Models\User;
use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WerewolfModeratorService
{
    public const PHASE_ROLE_REVEAL = 'role_reveal';
    public const PHASE_CUPID = 'cupid';
    public const PHASE_NIGHT_INTRO = 'night_intro';
    public const PHASE_NIGHT_WEREWOLF = 'night_werewolf';
    public const PHASE_NIGHT_ALPHA_WOLF = 'night_alpha_wolf';
    public const PHASE_NIGHT_WITCH = 'night_witch';
    public const PHASE_NIGHT_DOCTOR = 'night_doctor';
    public const PHASE_NIGHT_SEER = 'night_seer';
    public const PHASE_NIGHT_SORCERER = 'night_sorcerer';
    public const PHASE_NIGHT_RESOLUTION = 'night_resolution';
    public const PHASE_DAYBREAK = 'daybreak';
    public const PHASE_DAY_DISCUSSION = 'day_discussion';
    public const PHASE_DAY_VOTING = 'day_voting';
    public const PHASE_DAY_RESOLUTION = 'day_resolution';

    private const NIGHT_SEQUENCE = [
        self::PHASE_NIGHT_INTRO,
        self::PHASE_NIGHT_WEREWOLF,
        self::PHASE_NIGHT_ALPHA_WOLF,
        self::PHASE_NIGHT_WITCH,
        self::PHASE_NIGHT_DOCTOR,
        self::PHASE_NIGHT_SEER,
        self::PHASE_NIGHT_SORCERER,
        self::PHASE_NIGHT_RESOLUTION,
        self::PHASE_DAYBREAK,
        self::PHASE_DAY_DISCUSSION,
        self::PHASE_DAY_VOTING,
        self::PHASE_DAY_RESOLUTION,
    ];

    public const SAFE_AUTOMATIC_PHASES = [
        self::PHASE_NIGHT_INTRO,
        self::PHASE_DAYBREAK,
        self::PHASE_DAY_DISCUSSION,
    ];

    public const HANDLER_DEPENDENT_PHASES = [
        self::PHASE_CUPID,
        self::PHASE_NIGHT_WEREWOLF,
        self::PHASE_NIGHT_ALPHA_WOLF,
        self::PHASE_NIGHT_WITCH,
        self::PHASE_NIGHT_DOCTOR,
        self::PHASE_NIGHT_SEER,
        self::PHASE_NIGHT_SORCERER,
        self::PHASE_NIGHT_RESOLUTION,
        self::PHASE_DAY_VOTING,
        self::PHASE_DAY_RESOLUTION,
    ];

    /** @var array<string, callable(WerewolfRoom, string): bool> */
    protected array $phaseHandlers = [];

    public function __construct(
        protected WerewolfNarrationCatalog $narrationCatalog,
        protected WerewolfRoomRepository $roomRepository,
        protected WerewolfEventLogger $eventLogger,
        protected WerewolfPackService $packService,
        protected WerewolfSpecialRoleService $specialRoleService,
        protected WerewolfDayVotingService $dayVotingService
    ) {
    }

    /**
     * Register a gameplay completion handler for a handler-dependent phase (S8–S12).
     * Handler receives (WerewolfRoom $lockedRoom, string $trigger) and returns true if ready to advance.
     */
    public function registerPhaseHandler(string $phase, callable $handler): void
    {
        $this->phaseHandlers[$phase] = $handler;
    }

    public function hasPhaseHandler(string $phase): bool
    {
        return isset($this->phaseHandlers[$phase]);
    }

    public function isSafeAutomaticPhase(string $phase): bool
    {
        return in_array($phase, self::SAFE_AUTOMATIC_PHASES, true);
    }

    public function isHandlerDependentPhase(string $phase): bool
    {
        return in_array($phase, self::HANDLER_DEPENDENT_PHASES, true);
    }

    /**
     * Determine whether the current phase has a completed/safe handler allowing advancement.
     */
    protected function canAdvancePhase(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        if ($this->isSafeAutomaticPhase($lockedRoom->current_phase)) {
            return true;
        }

        if ($this->hasPhaseHandler($lockedRoom->current_phase)) {
            return (bool) ($this->phaseHandlers[$lockedRoom->current_phase])($lockedRoom, $trigger);
        }

        return false;
    }

    /**
     * Evaluate expired deadlines (or unstarted Cupid/Night 1 timers) atomically under row lock.
     */
    public function syncAndAdvanceIfExpired(WerewolfRoom $room): WerewolfRoom
    {
        if (
            $room->status !== WerewolfRoom::STATUS_ACTIVE
            || $room->is_paused
            || $room->current_phase === self::PHASE_ROLE_REVEAL
        ) {
            return $room;
        }

        if ($room->phase_deadline_at !== null && now()->lt($room->phase_deadline_at)) {
            return app(WerewolfBotService::class)->processPendingBotActions($room, $this);
        }

        $synced = DB::transaction(function () use ($room) {
            /** @var WerewolfRoom $locked */
            $locked = WerewolfRoom::where('id', $room->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $locked->status !== WerewolfRoom::STATUS_ACTIVE
                || $locked->is_paused
                || $locked->current_phase === self::PHASE_ROLE_REVEAL
            ) {
                return $locked;
            }

            // Initialize timer if S6 handed off to 'cupid' or 'night_1' without starting the clock
            if ($locked->phase_started_at === null) {
                if ($locked->current_phase === 'night_1') {
                    return $this->enterPhase($locked, self::PHASE_NIGHT_INTRO, 1);
                }

                if ($locked->current_phase === self::PHASE_CUPID) {
                    return $this->enterPhase($locked, self::PHASE_CUPID, 0);
                }

                return $this->enterPhase($locked, $locked->current_phase, max(1, (int) $locked->current_round));
            }

            if ($locked->phase_deadline_at !== null && now()->lt($locked->phase_deadline_at)) {
                return $locked;
            }

            if (!$this->canAdvancePhase($locked, 'timer_expired')) {
                $stateData = $locked->state_data ?? [];
                if (!($stateData['awaiting_handler'] ?? false)) {
                    $stateData['awaiting_handler'] = true;
                    $stateData['awaiting_handler_phase'] = $locked->current_phase;
                    $locked->state_data = $stateData;
                    $locked->state_version = ((int) $locked->state_version) + 1;
                    $locked->save();
                }

                return $locked;
            }

            return $this->advanceToNextPhase($locked, 'timer_expired');
        });

        return app(WerewolfBotService::class)->processPendingBotActions($synced, $this);
    }

    /**
     * Transition a locked room into a specific phase with server-authoritative timestamps.
     */
    public function enterPhase(WerewolfRoom $lockedRoom, string $nextPhase, int $nextRound): WerewolfRoom
    {
        $fromPhase = $lockedRoom->current_phase;
        $lockedRoom->current_phase = $nextPhase;
        $lockedRoom->current_round = $nextRound;

        $timing = $this->narrationCatalog->getPhaseTiming($lockedRoom, $nextPhase);
        $startedAt = now();
        $deadlineAt = $startedAt->copy()->addSeconds($timing['total_seconds']);

        $lockedRoom->is_paused = false;
        $lockedRoom->paused_remaining_seconds = null;

        $stateData = array_merge($lockedRoom->state_data ?? [], [
            'last_timing' => $timing,
            'awaiting_handler' => false,
            'awaiting_handler_phase' => null,
        ]);

        $this->roomRepository->updatePhaseState(
            $lockedRoom,
            $nextPhase,
            $nextRound,
            $startedAt,
            $deadlineAt,
            $stateData
        );

        $this->eventLogger->log(
            $lockedRoom,
            'phase_transitioned',
            $nextPhase,
            $nextRound,
            WerewolfEventLog::VISIBILITY_PUBLIC,
            null,
            null,
            null,
            [
                'from' => $fromPhase,
                'to' => $nextPhase,
                'duration_seconds' => $timing['total_seconds'],
            ]
        );

        return $lockedRoom->fresh();
    }

    /**
     * Determine and enter the next eligible phase in the Night/Day lifecycle.
     */
    public function advanceToNextPhase(WerewolfRoom $lockedRoom, string $reason = 'auto'): WerewolfRoom
    {
        // Stop advancing if a win condition / completion has been reached (S12 integration point)
        if ($lockedRoom->status === WerewolfRoom::STATUS_COMPLETED || $lockedRoom->winning_faction !== null) {
            return $lockedRoom;
        }

        [$nextPhase, $nextRound] = $this->resolveNextPhase($lockedRoom);

        return $this->enterPhase($lockedRoom, $nextPhase, $nextRound);
    }

    /**
     * Resolve the next eligible [phase, round] pair, skipping ineligible optional role turns.
     */
    public function resolveNextPhase(WerewolfRoom $room): array
    {
        $current = $room->current_phase;
        $round = max(1, (int) $room->current_round);

        if ($current === self::PHASE_CUPID || $current === 'night_1') {
            return [self::PHASE_NIGHT_INTRO, 1];
        }

        if ($current === self::PHASE_DAY_RESOLUTION) {
            return [self::PHASE_NIGHT_INTRO, $round + 1];
        }

        $idx = array_search($current, self::NIGHT_SEQUENCE, true);
        if ($idx === false) {
            return [self::PHASE_NIGHT_INTRO, $round];
        }

        for ($i = $idx + 1; $i < count(self::NIGHT_SEQUENCE); $i++) {
            $candidate = self::NIGHT_SEQUENCE[$i];
            if ($this->isPhaseEligible($room, $candidate)) {
                return [$candidate, $round];
            }
        }

        // Resolution-window special triggers (Witch Day-vote Death Potion & Hunter Retaliation)
        if ($participant->participant_type === WerewolfParticipant::TYPE_PLAYER) {
            if ($room->current_phase === self::PHASE_DAY_RESOLUTION) {
                $dayRes = $room->state_data['day_resolution'][$round] ?? [];
                if (
                    ($dayRes['status'] ?? null) === 'awaiting_witch_death_potion'
                    && (int) ($dayRes['pending_witch_id'] ?? 0) === (int) $participant->id
                ) {
                    $isActiveForMe = true;
                    $privatePrompt = 'You have been selected for elimination. Choose one living player for your remaining Death Potion, or skip.';
                    $actionMode = 'witch_day_poison';
                    $actionPayload = [
                        'eligible_targets' => WerewolfParticipant::where('room_id', $room->id)
                            ->players()
                            ->alive()
                            ->where('id', '!=', $participant->id)
                            ->orderBy('nickname')
                            ->get()
                            ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                            ->values()
                            ->all(),
                    ];
                }
            }

            if (in_array($room->current_phase, [self::PHASE_NIGHT_RESOLUTION, self::PHASE_DAY_RESOLUTION], true)) {
                $resKey = $room->current_phase === self::PHASE_NIGHT_RESOLUTION ? 'night_resolution' : 'day_resolution';
                $resBlock = $room->state_data[$resKey][$round] ?? [];
                if (
                    ($resBlock['status'] ?? null) === 'awaiting_hunter'
                    && (int) ($resBlock['pending_hunter_id'] ?? 0) === (int) $participant->id
                ) {
                    $isActiveForMe = true;
                    $privatePrompt = 'You have been eliminated! As Hunter, choose one living player to take down with you.';
                    $actionMode = 'hunter_retaliation';
                    $actionPayload = [
                        'eligible_targets' => WerewolfParticipant::where('room_id', $room->id)
                            ->players()
                            ->alive()
                            ->where('id', '!=', $participant->id)
                            ->orderBy('nickname')
                            ->get()
                            ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                            ->values()
                            ->all(),
                    ];
                }
            }
        }

        return [self::PHASE_NIGHT_INTRO, $round + 1];
    }

    /**
     * Check whether an optional role phase has an eligible living player and unused required ability.
     */
    public function isPhaseEligible(WerewolfRoom $room, string $phase): bool
    {
        $roleMap = [
            self::PHASE_CUPID => 'cupid',
            self::PHASE_NIGHT_ALPHA_WOLF => 'alpha_wolf',
            self::PHASE_NIGHT_WITCH => 'witch',
            self::PHASE_NIGHT_DOCTOR => 'doctor',
            self::PHASE_NIGHT_SEER => 'seer',
            self::PHASE_NIGHT_SORCERER => 'sorcerer',
        ];

        if (!isset($roleMap[$phase])) {
            return true;
        }

        $roleKey = $roleMap[$phase];
        $configured = (int) (($room->role_distribution ?? [])[$roleKey] ?? 0);
        if ($configured < 1) {
            return false;
        }

        $livingAssignments = WerewolfRoleAssignment::where('room_id', $room->id)
            ->where('original_role', $roleKey)
            ->whereHas('participant', function ($q) use ($roleKey) {
                $q->where('participant_type', WerewolfParticipant::TYPE_PLAYER)
                    ->where('participation_status', WerewolfParticipant::STATUS_ALIVE);
                if ($roleKey !== 'alpha_wolf') {
                    $q->where('is_alpha_converted', false);
                }
            })
            ->get();

        if ($livingAssignments->isEmpty()) {
            return false;
        }

        if ($roleKey === 'alpha_wolf') {
            return $livingAssignments->contains(
                fn (WerewolfRoleAssignment $a) => !((bool) ($a->role_state['conversion_used'] ?? false))
            );
        }

        if ($roleKey === 'witch') {
            return $livingAssignments->contains(
                fn (WerewolfRoleAssignment $a) =>
                    !((bool) ($a->role_state['heal_potion_used'] ?? false))
                    || !((bool) ($a->role_state['poison_potion_used'] ?? false))
            );
        }

        return true;
    }

    /**
     * Pause the active phase, freezing remaining seconds atomically.
     *
     * @throws ValidationException
     */
    public function pauseGame(WerewolfRoom $room, User $admin): WerewolfRoom
    {
        return DB::transaction(function () use ($room, $admin) {
            /** @var WerewolfRoom $locked */
            $locked = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WerewolfRoom::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['room' => ['Only an active game can be paused.']]);
            }

            if ($locked->is_paused) {
                throw ValidationException::withMessages(['room' => ['The game is already paused.']]);
            }

            $remaining = $locked->phase_deadline_at !== null
                ? max(0, (int) now()->diffInSeconds($locked->phase_deadline_at, false))
                : 0;

            $locked->is_paused = true;
            $locked->paused_remaining_seconds = $remaining;
            $locked->state_version = ((int) $locked->state_version) + 1;
            $locked->save();

            $this->eventLogger->log(
                $locked,
                'game_paused',
                $locked->current_phase,
                (int) $locked->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                null,
                null,
                [
                    'admin_id' => $admin->id,
                    'admin_name' => $admin->name,
                    'remaining_seconds' => $remaining,
                ]
            );

            return $locked->fresh();
        });
    }

    /**
     * Resume a paused phase by recalculating phase_deadline_at from paused_remaining_seconds.
     *
     * @throws ValidationException
     */
    public function resumeGame(WerewolfRoom $room, User $admin): WerewolfRoom
    {
        return DB::transaction(function () use ($room, $admin) {
            /** @var WerewolfRoom $locked */
            $locked = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WerewolfRoom::STATUS_ACTIVE || !$locked->is_paused) {
                throw ValidationException::withMessages(['room' => ['The game is not currently paused.']]);
            }

            $remaining = max(1, (int) ($locked->paused_remaining_seconds ?? 1));
            $now = now();

            $locked->is_paused = false;
            $locked->paused_remaining_seconds = null;
            $locked->phase_started_at = $now;
            $locked->phase_deadline_at = $now->copy()->addSeconds($remaining);
            $locked->state_version = ((int) $locked->state_version) + 1;
            $locked->save();

            $this->eventLogger->log(
                $locked,
                'game_resumed',
                $locked->current_phase,
                (int) $locked->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                null,
                null,
                [
                    'admin_id' => $admin->id,
                    'admin_name' => $admin->name,
                    'restored_remaining_seconds' => $remaining,
                ]
            );

            return $locked->fresh();
        });
    }

    /**
     * Skip the current phase (blocked during role_reveal to protect confirmation integrity).
     *
     * @throws ValidationException
     */
    public function skipCurrentPhase(WerewolfRoom $room, User $admin): WerewolfRoom
    {
        return DB::transaction(function () use ($room, $admin) {
            /** @var WerewolfRoom $locked */
            $locked = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WerewolfRoom::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['room' => ['Only an active game phase can be skipped.']]);
            }

            if ($locked->current_phase === self::PHASE_ROLE_REVEAL) {
                throw ValidationException::withMessages([
                    'room' => ['Cannot skip Role Reveal while waiting for players to confirm their secret roles.'],
                ]);
            }

            if (in_array($locked->current_phase, [self::PHASE_NIGHT_RESOLUTION, self::PHASE_DAY_RESOLUTION], true)) {
                throw ValidationException::withMessages([
                    'room' => ["Cannot skip {$locked->current_phase} because resolution outcomes must be processed by the elimination engine."],
                ]);
            }

            if ($this->isHandlerDependentPhase($locked->current_phase) && !$this->canAdvancePhase($locked, 'admin_skip')) {
                throw ValidationException::withMessages([
                    'room' => ["Cannot skip {$locked->current_phase} because its required gameplay handler is not implemented or its action remains unresolved."],
                ]);
            }

            $fromPhase = $locked->current_phase;
            $updated = $this->advanceToNextPhase($locked, 'admin_skip');

            $this->eventLogger->log(
                $updated,
                'phase_skipped',
                $updated->current_phase,
                (int) $updated->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                null,
                null,
                [
                    'admin_id' => $admin->id,
                    'admin_name' => $admin->name,
                    'from_phase' => $fromPhase,
                    'to_phase' => $updated->current_phase,
                ]
            );

            return $updated;
        });
    }

    /**
     * Fast-forward Day Discussion directly to Day Voting without creating any automatic votes.
     *
     * @throws ValidationException
     */
    public function proceedToVoting(WerewolfRoom $room, User $admin): WerewolfRoom
    {
        return DB::transaction(function () use ($room, $admin) {
            /** @var WerewolfRoom $locked */
            $locked = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WerewolfRoom::STATUS_ACTIVE || $locked->current_phase !== self::PHASE_DAY_DISCUSSION) {
                throw ValidationException::withMessages([
                    'room' => ['Fast-forward to voting is only available during Day Discussion.'],
                ]);
            }

            $updated = $this->enterPhase($locked, self::PHASE_DAY_VOTING, max(1, (int) $locked->current_round));

            $this->eventLogger->log(
                $updated,
                'discussion_fast_forwarded',
                self::PHASE_DAY_VOTING,
                (int) $updated->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                null,
                null,
                [
                    'admin_id' => $admin->id,
                    'admin_name' => $admin->name,
                ]
            );

            return $updated;
        });
    }

    /**
     * Build the anti-cheating gated state payload for an authenticated player or spectator.
     */
    public function buildPlayerPhaseState(WerewolfRoom $room, WerewolfParticipant $participant): array
    {
        $room = $this->syncAndAdvanceIfExpired($room);
        $round = max(1, (int) $room->current_round);
        $scene = $this->narrationCatalog->getScene($room->current_phase, $round);
        $timing = $this->narrationCatalog->getPhaseTiming($room, $room->current_phase);

        $isAlivePlayer = $participant->participant_type === WerewolfParticipant::TYPE_PLAYER
            && $participant->participation_status === WerewolfParticipant::STATUS_ALIVE;

        $isActiveForMe = false;
        $privatePrompt = null;
        $actionMode = null;
        $actionPayload = [];
        $conversionNotice = null;
        $loverNotice = null;
        $seerResult = null;
        $sorcererResult = null;

        $selfAssignment = $participant->participant_type === WerewolfParticipant::TYPE_PLAYER
            ? WerewolfRoleAssignment::where('room_id', $room->id)
                ->where('participant_id', $participant->id)
                ->first()
            : null;

        if ($isAlivePlayer) {
            $assignment = $selfAssignment;

            $isPack = $this->packService->isPackMember($participant);

            if ($room->current_phase === self::PHASE_CUPID && $this->specialRoleService->hasActiveSpecialRole($participant, 'cupid')) {
                $alreadyPairedByMe = WerewolfLover::where('room_id', $room->id)
                    ->where('cupid_participant_id', $participant->id)
                    ->exists();
                if (!$alreadyPairedByMe) {
                    $alreadyPairedIds = WerewolfLover::where('room_id', $room->id)
                        ->get(['first_lover_id', 'second_lover_id'])
                        ->flatMap(fn (WerewolfLover $l) => [(int) $l->first_lover_id, (int) $l->second_lover_id])
                        ->unique()
                        ->values()
                        ->all();

                    $eligibleTargets = WerewolfParticipant::where('room_id', $room->id)
                        ->players()
                        ->alive()
                        ->where('id', '!=', $participant->id)
                        ->when(!empty($alreadyPairedIds), fn ($q) => $q->whereNotIn('id', $alreadyPairedIds))
                        ->orderBy('nickname')
                        ->get()
                        ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                        ->values()
                        ->all();

                    if (count($eligibleTargets) >= 2) {
                        $isActiveForMe = true;
                        $privatePrompt = $scene['private_prompt'];
                        $actionMode = 'cupid_pair';
                        $actionPayload = [
                            'eligible_targets' => $eligibleTargets,
                        ];
                    }
                }
            } elseif ($room->current_phase === self::PHASE_NIGHT_WEREWOLF && $isPack) {
                $isActiveForMe = true;
                $nightState = ($room->state_data['night_werewolf'][$round] ?? []);
                $attempt = (int) ($nightState['attempt'] ?? 1);
                $isRevote = ($nightState['status'] ?? 'pending') === 'revote';
                $hasVoted = WerewolfAction::where('room_id', $room->id)
                    ->where('phase', self::PHASE_NIGHT_WEREWOLF)
                    ->where('round_number', $round)
                    ->where('revote_attempt', $attempt)
                    ->where('actor_participant_id', $participant->id)
                    ->where('action_type', WerewolfPackService::ACTION_WEREWOLF_VOTE)
                    ->exists();

                $privatePrompt = $isRevote
                    ? "Your previous pack vote was tied (Attempt #{$attempt}). Discuss and select one victim."
                    : $scene['private_prompt'];

                $actionMode = 'werewolf_vote';
                $actionPayload = [
                    'attempt' => $attempt,
                    'is_revote' => $isRevote,
                    'has_voted' => $hasVoted,
                    'eligible_targets' => $this->packService->getEligibleTargets($room, $participant)
                        ->map(fn (WerewolfParticipant $t) => [
                            'id' => (int) $t->id,
                            'nickname' => $t->nickname,
                        ])
                        ->values()
                        ->all(),
                ];
            } elseif (
                $room->current_phase === self::PHASE_NIGHT_ALPHA_WOLF
                && $assignment?->original_role === 'alpha_wolf'
                && !((bool) ($assignment->role_state['conversion_used'] ?? false))
            ) {
                $nightState = ($room->state_data['night_werewolf'][$round] ?? []);
                $alphaDecisionsByActor = $nightState['alpha_decisions_by_actor'] ?? [];
                if (empty($nightState['alpha_decision']) && !isset($alphaDecisionsByActor[(int) $participant->id])) {
                    $isActiveForMe = true;
                    $victimId = (int) ($nightState['selected_victim_id'] ?? 0);
                    $victim = $victimId > 0 ? WerewolfParticipant::find($victimId) : null;

                    $privatePrompt = $scene['private_prompt'];
                    $actionMode = 'alpha_decision';
                    $actionPayload = [
                        'pending_victim' => $victim ? [
                            'id' => (int) $victim->id,
                            'nickname' => $victim->nickname,
                        ] : null,
                        'can_convert' => true,
                    ];
                }
            } elseif (
                $room->current_phase === self::PHASE_NIGHT_WITCH
                && $this->specialRoleService->hasActiveSpecialRole($participant, 'witch')
            ) {
                $roleState = $assignment?->role_state ?? [];
                $healUsed = (bool) ($roleState['heal_potion_used'] ?? false);
                $poisonUsed = (bool) ($roleState['poison_potion_used'] ?? false);
                $nightAct = $room->state_data['night_actions'][$round] ?? [];
                $witchActionsByActor = $nightAct['witch_actions_by_actor'] ?? [];

                if (
                    (!$healUsed || !$poisonUsed)
                    && empty($nightAct['witch_action'])
                    && !isset($witchActionsByActor[(int) $participant->id])
                ) {
                    $isActiveForMe = true;
                    $privatePrompt = $scene['private_prompt'];
                    $actionMode = 'witch_potions';
                    $wolfState = $room->state_data['night_werewolf'][$round] ?? [];
                    $victimId = (int) ($wolfState['selected_victim_id'] ?? 0);
                    $canHealVictim = !$healUsed && $victimId > 0;
                    $victim = $canHealVictim ? WerewolfParticipant::find($victimId) : null;

                    $actionPayload = [
                        'heal_potion_used' => $healUsed,
                        'poison_potion_used' => $poisonUsed,
                        'pending_victim' => $victim ? ['id' => (int) $victim->id, 'nickname' => $victim->nickname] : null,
                        'poison_targets' => !$poisonUsed
                            ? WerewolfParticipant::where('room_id', $room->id)
                                ->players()
                                ->alive()
                                ->where('id', '!=', $participant->id)
                                ->orderBy('nickname')
                                ->get()
                                ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                                ->values()
                                ->all()
                            : [],
                    ];
                }
            } elseif (
                in_array($room->current_phase, [self::PHASE_NIGHT_DOCTOR, self::PHASE_NIGHT_SEER, self::PHASE_NIGHT_SORCERER], true)
            ) {
                $phaseRoleMap = [
                    self::PHASE_NIGHT_DOCTOR => ['role' => 'doctor', 'mode' => 'doctor_protect', 'action' => WerewolfSpecialRoleService::ACTION_DOCTOR_PROTECT],
                    self::PHASE_NIGHT_SEER => ['role' => 'seer', 'mode' => 'seer_inspect', 'action' => WerewolfSpecialRoleService::ACTION_SEER_INSPECT],
                    self::PHASE_NIGHT_SORCERER => ['role' => 'sorcerer', 'mode' => 'sorcerer_inspect', 'action' => WerewolfSpecialRoleService::ACTION_SORCERER_INSPECT],
                ];
                $cfg = $phaseRoleMap[$room->current_phase];
                if ($this->specialRoleService->hasActiveSpecialRole($participant, $cfg['role'])) {
                    $isActiveForMe = true;
                    $phaseState = $room->state_data[$room->current_phase][$round] ?? [];
                    $attempt = (int) ($phaseState['attempt'] ?? 1);
                    $isRevote = ($phaseState['status'] ?? 'pending') === 'revote';
                    $hasVoted = WerewolfAction::where('room_id', $room->id)
                        ->where('phase', $room->current_phase)
                        ->where('round_number', $round)
                        ->where('revote_attempt', $attempt)
                        ->where('actor_participant_id', $participant->id)
                        ->where('action_type', $cfg['action'])
                        ->exists();

                    $privatePrompt = $isRevote
                        ? "Vote tied (Attempt #{$attempt}). Discuss and select one target."
                        : $scene['private_prompt'];
                    $actionMode = $cfg['mode'];
                    $actionPayload = [
                        'attempt' => $attempt,
                        'is_revote' => $isRevote,
                        'has_voted' => $hasVoted,
                        'eligible_targets' => $this->specialRoleService->getEligibleTargetsForRole($room, $participant, $cfg['role'])
                            ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                            ->values()
                            ->all(),
                    ];
                }
            } elseif ($room->current_phase === self::PHASE_DAY_VOTING) {
                $isActiveForMe = true;
                $dayState = $room->state_data['day_voting'][$round] ?? [];
                $attempt = (int) ($dayState['attempt'] ?? 1);
                $isRevote = ($dayState['status'] ?? 'pending') === 'revote';
                $hasVoted = WerewolfAction::where('room_id', $room->id)
                    ->where('phase', self::PHASE_DAY_VOTING)
                    ->where('round_number', $round)
                    ->where('revote_attempt', $attempt)
                    ->where('actor_participant_id', $participant->id)
                    ->where('action_type', WerewolfDayVotingService::ACTION_DAY_VOTE)
                    ->exists();

                $privatePrompt = $isRevote
                    ? "Day {$round} voting tied (Attempt #{$attempt}). Cast your vote again."
                    : $scene['public_description'];
                $actionMode = 'day_vote';
                $actionPayload = [
                    'attempt' => $attempt,
                    'is_revote' => $isRevote,
                    'has_voted' => $hasVoted,
                    'eligible_targets' => $this->dayVotingService->getEligibleTargets($room, $participant)
                        ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                        ->values()
                        ->all(),
                ];
            } elseif (!empty($scene['active_roles']) && $assignment !== null && in_array($assignment->original_role, $scene['active_roles'], true)) {
                $isActiveForMe = true;
                $privatePrompt = $scene['private_prompt'];
            }

            $loverNotice = $this->specialRoleService->getPrivateLoverNotice($room, $participant);

            if ($this->specialRoleService->hasActiveSpecialRole($participant, 'seer')) {
                $seerResult = $room->state_data['night_actions'][$round]['seer_result'] ?? null;
            }
            if ($this->specialRoleService->hasActiveSpecialRole($participant, 'sorcerer')) {
                $sorcererResult = $room->state_data['night_actions'][$round]['sorcerer_result'] ?? null;
            }

            // Private Alpha Conversion Notifications (only converted target + living Werewolf pack)
            if ($participant->is_alpha_converted) {
                $conversionNotice = [
                    'type' => 'self_converted',
                    'title' => 'Something has changed within you.',
                    'message' => 'The wolf has claimed you. You have joined the Werewolf pack while preserving your original role card.',
                ];
            } elseif ($isPack) {
                $convertedNicknames = WerewolfParticipant::where('room_id', $room->id)
                    ->players()
                    ->where('is_alpha_converted', true)
                    ->pluck('nickname')
                    ->values()
                    ->all();

                if (!empty($convertedNicknames)) {
                    $conversionNotice = [
                        'type' => 'pack_joined',
                        'title' => 'A new wolf has joined the pack.',
                        'message' => 'New pack member(s): ' . implode(', ', $convertedNicknames),
                        'converted_nicknames' => $convertedNicknames,
                    ];
                }
            }
        }

        // Resolution-window special triggers (Witch Day-vote Death Potion & Hunter Retaliation)
        if ($participant->participant_type === WerewolfParticipant::TYPE_PLAYER) {
            if ($room->current_phase === self::PHASE_DAY_RESOLUTION) {
                $dayRes = $room->state_data['day_resolution'][$round] ?? [];
                if (
                    ($dayRes['status'] ?? null) === 'awaiting_witch_death_potion'
                    && (int) ($dayRes['pending_witch_id'] ?? 0) === (int) $participant->id
                ) {
                    $isActiveForMe = true;
                    $privatePrompt = 'You have been selected for elimination. Choose one living player for your remaining Death Potion, or skip.';
                    $actionMode = 'witch_day_poison';
                    $actionPayload = [
                        'eligible_targets' => WerewolfParticipant::where('room_id', $room->id)
                            ->players()
                            ->alive()
                            ->where('id', '!=', $participant->id)
                            ->orderBy('nickname')
                            ->get()
                            ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                            ->values()
                            ->all(),
                    ];
                }
            }

            if (in_array($room->current_phase, [self::PHASE_NIGHT_RESOLUTION, self::PHASE_DAY_RESOLUTION], true)) {
                $resKey = $room->current_phase === self::PHASE_NIGHT_RESOLUTION ? 'night_resolution' : 'day_resolution';
                $resBlock = $room->state_data[$resKey][$round] ?? [];
                if (
                    ($resBlock['status'] ?? null) === 'awaiting_hunter'
                    && (int) ($resBlock['pending_hunter_id'] ?? 0) === (int) $participant->id
                ) {
                    $isActiveForMe = true;
                    $privatePrompt = 'You have been eliminated! As Hunter, choose one living player to take down with you.';
                    $actionMode = 'hunter_retaliation';
                    $actionPayload = [
                        'eligible_targets' => WerewolfParticipant::where('room_id', $room->id)
                            ->players()
                            ->alive()
                            ->where('id', '!=', $participant->id)
                            ->orderBy('nickname')
                            ->get()
                            ->map(fn (WerewolfParticipant $t) => ['id' => (int) $t->id, 'nickname' => $t->nickname])
                            ->values()
                            ->all(),
                    ];
                }
            }
        }

        $remainingSeconds = $room->is_paused
            ? (int) ($room->paused_remaining_seconds ?? 0)
            : ($room->phase_deadline_at !== null
                ? max(0, (int) now()->diffInSeconds($room->phase_deadline_at, false))
                : 0);

        $pollSeconds = $room->is_paused
            ? 6
            : (!empty($scene['active_roles']) || $room->current_phase === self::PHASE_DAY_VOTING ? 3 : 5);

        $canClaimMayor = $this->dayVotingService->canClaimMayor($room, $participant);
        $dayResults = null;
        if ($room->current_phase === self::PHASE_DAY_RESOLUTION) {
            $resData = $room->state_data['day_resolution'][$round] ?? null;
            if (is_array($resData)) {
                $dayResults = [
                    'selected_candidate_nickname' => $resData['selected_candidate_nickname'] ?? null,
                    'vote_totals' => $resData['vote_totals'] ?? [],
                    'abstentions' => (int) ($resData['abstentions'] ?? 0),
                    'outcome' => $resData['outcome'] ?? 'pending',
                    'status' => $resData['status'] ?? 'pending_elimination',
                ];
            }
        }
        $publicAnnouncements = array_values(array_filter(
            $room->state_data['public_announcements'] ?? [],
            function (array $a) use ($room, $round) {
                $annRound = (int) ($a['round'] ?? 0);
                if ($annRound === $round) {
                    return true;
                }
                // Day resolution immediately transitions to next round's night_intro; keep day_elimination visible there
                if (
                    $room->current_phase === self::PHASE_NIGHT_INTRO
                    && ($a['type'] ?? '') === 'day_elimination'
                    && $round > 1
                    && $annRound === ($round - 1)
                ) {
                    return true;
                }
                return false;
            }
        ));

        $gameResult = null;
        $narrationTitle = $scene['public_title'];
        $narrationDesc = $scene['public_description'];

        if ($room->status === WerewolfRoom::STATUS_COMPLETED) {
            $isActiveForMe = false;
            $privatePrompt = null;
            $actionMode = null;
            $actionPayload = null;
            $canClaimMayor = false;
            $pollSeconds = 15;

            $victory = is_array($room->result_summary) ? $room->result_summary : ($room->state_data['victory'] ?? []);
            $winningFaction = (string) ($room->winning_faction ?? ($victory['winning_faction'] ?? ''));
            $narrationTitle = match ($winningFaction) {
                'good' => 'Victory — Good Faction Wins',
                'evil' => 'Victory — Evil Faction Wins',
                'lovers' => 'Victory — Lovers (Third Faction) Win',
                default => 'Game Completed',
            };
            $narrationDesc = match ($winningFaction) {
                'good' => 'All Werewolves and active threats have been eliminated. The village is safe.',
                'evil' => 'The Werewolves have achieved parity with the village and claimed victory.',
                'lovers' => 'The cross-faction Lovers survived as the final two players and claimed victory.',
                default => 'The match has concluded.',
            };

            $publicParticipants = WerewolfParticipant::where('room_id', $room->id)
                ->players()
                ->orderBy('nickname')
                ->get()
                ->map(fn (WerewolfParticipant $p) => [
                    'nickname' => $p->nickname,
                    'participation_status' => $p->participation_status,
                ])
                ->values()
                ->all();

            $myEffectiveFaction = $participant->is_alpha_converted
                ? 'evil'
                : strtolower((string) ($selfAssignment?->original_faction ?? ''));
            $isCrossFactionLover = $loverNotice !== null && $winningFaction === 'lovers';
            $didIWin = $participant->participant_type === WerewolfParticipant::TYPE_PLAYER
                ? ($isCrossFactionLover || ($myEffectiveFaction !== '' && $myEffectiveFaction === $winningFaction))
                : null;

            $gameResult = [
                'winning_faction' => $winningFaction,
                'victory_condition' => $victory['victory_condition'] ?? null,
                'victory_narration' => $narrationDesc,
                'final_round' => (int) ($victory['final_round'] ?? $room->current_round),
                'completed_at' => $room->completed_at?->toIso8601String(),
                'counts' => $victory['counts'] ?? null,
                'participants' => $publicParticipants,
                'did_i_win' => $didIWin,
            ];
        }

        $witchHealedRound = null;
        if ($isAlivePlayer) {
            $nightRes = $room->state_data['night_resolution'][$round] ?? [];
            $nightAct = $room->state_data['night_actions'][$round] ?? [];
            if (
                ($nightRes['status'] ?? null) === 'completed'
                && (int) ($nightAct['witch_healed_id'] ?? 0) === (int) $participant->id
            ) {
                $witchHealedRound = $round;
            }
        }

        return [
            'room' => [
                'room_code' => $room->room_code,
                'status' => $room->status,
                'current_phase' => $room->current_phase,
                'current_round' => (int) $room->current_round,
                'is_paused' => (bool) $room->is_paused,
                'phase_started_at' => $room->phase_started_at?->toIso8601String(),
                'phase_deadline_at' => $room->phase_deadline_at?->toIso8601String(),
                'remaining_seconds' => $remainingSeconds,
                'awaiting_handler' => (bool) ($room->state_data['awaiting_handler'] ?? false),
                'state_version' => (int) $room->state_version,
                'poll_seconds' => $pollSeconds,
                'winning_faction' => $room->winning_faction,
            ],
            'narration' => [
                'title' => $narrationTitle,
                'description' => $narrationDesc,
                'timing' => $timing,
            ],
            'private_turn' => [
                'is_active_for_me' => $isActiveForMe,
                'prompt' => $privatePrompt,
                'action_mode' => $actionMode,
                'action_payload' => $actionPayload,
            ],
            'can_claim_mayor' => $canClaimMayor,
            'public_announcements' => $publicAnnouncements,
            'day_results' => $dayResults,
            'game_result' => $gameResult,
            'conversion_notice' => $conversionNotice,
            'lover_notice' => $loverNotice,
            'seer_result' => $seerResult,
            'sorcerer_result' => $sorcererResult,
            'personal_effects' => [
                'witch_healed_round' => $witchHealedRound,
            ],
            'self' => [
                'participant_id' => (int) $participant->id,
                'nickname' => $participant->nickname,
                'participant_type' => $participant->participant_type,
                'participation_status' => $participant->participation_status,
                'elimination_reason' => $participant->elimination_reason,
                'connection_status' => $participant->connection_status,
                'role_key' => $selfAssignment?->assigned_role,
                'role_name' => $selfAssignment ? ucwords(str_replace('_', ' ', $selfAssignment->assigned_role)) : null,
                'faction' => $selfAssignment ? ucfirst($selfAssignment->original_faction) : null,
                'is_alpha_converted' => (bool) $participant->is_alpha_converted,
            ],
        ];
    }

    /**
     * Build the full moderator-only state for authorized Admins.
     */
    public function buildAdminModeratorState(WerewolfRoom $room): array
    {
        $room = $this->syncAndAdvanceIfExpired($room);
        $round = max(1, (int) $room->current_round);
        $scene = $this->narrationCatalog->getScene($room->current_phase, $round);
        $timing = $this->narrationCatalog->getPhaseTiming($room, $room->current_phase);

        $remainingSeconds = $room->is_paused
            ? (int) ($room->paused_remaining_seconds ?? 0)
            : ($room->phase_deadline_at !== null
                ? max(0, (int) now()->diffInSeconds($room->phase_deadline_at, false))
                : 0);

        $participants = WerewolfParticipant::where('room_id', $room->id)->get();
        $livingPlayers = $participants
            ->where('participant_type', WerewolfParticipant::TYPE_PLAYER)
            ->where('participation_status', WerewolfParticipant::STATUS_ALIVE)
            ->count();

        $timeline = WerewolfEventLog::where('room_id', $room->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn (WerewolfEventLog $log) => [
                'id' => (int) $log->id,
                'event_type' => $log->event_type,
                'phase' => $log->phase,
                'round_number' => (int) $log->round_number,
                'metadata' => $log->metadata ?? [],
                'occurred_at' => $log->occurred_at?->format('H:i:s'),
            ])
            ->values()
            ->all();

        $packMembers = $this->packService->getLivingPackMembers($room);
        $nightState = ($room->state_data['night_werewolf'][$round] ?? []);
        $attempt = (int) ($nightState['attempt'] ?? 1);
        $selectedVictimId = (int) ($nightState['selected_victim_id'] ?? 0);
        $selectedVictim = $selectedVictimId > 0 ? $participants->firstWhere('id', $selectedVictimId) : null;

        $nightVotes = WerewolfAction::where('room_id', $room->id)
            ->where('phase', self::PHASE_NIGHT_WEREWOLF)
            ->where('round_number', $round)
            ->where('revote_attempt', $attempt)
            ->where('action_type', WerewolfPackService::ACTION_WEREWOLF_VOTE)
            ->get()
            ->map(function (WerewolfAction $v) use ($participants) {
                $actor = $participants->firstWhere('id', $v->actor_participant_id);
                $target = $participants->firstWhere('id', $v->target_participant_id);
                return [
                    'actor' => $actor?->nickname ?? 'Unknown',
                    'target' => $target?->nickname ?? 'Unknown',
                    'attempt' => (int) $v->revote_attempt,
                ];
            })
            ->values()
            ->all();

        $livingPlayerModels = $participants
            ->where('participant_type', WerewolfParticipant::TYPE_PLAYER)
            ->where('participation_status', WerewolfParticipant::STATUS_ALIVE);

        return [
            'status' => $room->status,
            'winning_faction' => $room->winning_faction,
            'result_summary' => $room->result_summary,
            'current_phase' => $room->current_phase,
            'current_round' => (int) $room->current_round,
            'is_paused' => (bool) $room->is_paused,
            'phase_started_at' => $room->phase_started_at?->toIso8601String(),
            'phase_deadline_at' => $room->phase_deadline_at?->toIso8601String(),
            'remaining_seconds' => $remainingSeconds,
            'awaiting_handler' => (bool) ($room->state_data['awaiting_handler'] ?? false),
            'admin_label' => $scene['admin_label'],
            'public_title' => $scene['public_title'],
            'public_description' => $scene['public_description'],
            'active_roles' => $scene['active_roles'],
            'timing' => $timing,
            'living_players_count' => $livingPlayers,
            'connected_count' => $participants->where('connection_status', WerewolfParticipant::CONN_CONNECTED)->count(),
            'disconnected_count' => $participants->where('connection_status', WerewolfParticipant::CONN_DISCONNECTED)->count(),
            'werewolf_ops' => [
                'pack_nicknames' => $packMembers->pluck('nickname')->values()->all(),
                'attempt' => $attempt,
                'status' => $nightState['status'] ?? 'pending',
                'resolution_mode' => $nightState['resolution_mode'] ?? null,
                'selected_victim_nickname' => $selectedVictim?->nickname,
                'alpha_decision' => $nightState['alpha_decision'] ?? null,
                'votes' => $nightVotes,
                'current_good_count' => $livingPlayerModels->where('current_faction', 'good')->count(),
                'current_evil_count' => $livingPlayerModels->where('current_faction', 'evil')->count(),
                'current_lovers_count' => $livingPlayerModels->where('current_faction', 'lovers')->count(),
            ],
            'day_voting_ops' => [
                'attempt' => (int) ($room->state_data['day_voting'][$round]['attempt'] ?? 1),
                'status' => $room->state_data['day_voting'][$round]['status'] ?? 'pending',
                'day_resolution' => $room->state_data['day_resolution'][$round] ?? null,
            ],
            'can_proceed_to_voting' => $room->status === WerewolfRoom::STATUS_ACTIVE
                && $room->current_phase === self::PHASE_DAY_DISCUSSION,
            'can_skip' => $room->status === WerewolfRoom::STATUS_ACTIVE
                && $room->current_phase !== self::PHASE_ROLE_REVEAL
                && !in_array($room->current_phase, [self::PHASE_NIGHT_RESOLUTION, self::PHASE_DAY_RESOLUTION], true)
                && ($this->isSafeAutomaticPhase($room->current_phase) || $this->hasPhaseHandler($room->current_phase)),
            'timeline' => $timeline,
        ];
    }
}
