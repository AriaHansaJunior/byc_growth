<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WerewolfSpecialRoleService
{
    public const ACTION_CUPID_PAIR = 'cupid_pairing';
    public const ACTION_DOCTOR_PROTECT = 'doctor_protect';
    public const ACTION_SEER_INSPECT = 'seer_inspect';
    public const ACTION_SORCERER_INSPECT = 'sorcerer_inspect';
    public const ACTION_WITCH_HEAL = 'witch_heal';
    public const ACTION_WITCH_POISON = 'witch_poison';
    public const ACTION_WITCH_SKIP = 'witch_skip';

    public function __construct(
        protected WerewolfParticipantRepository $participantRepository,
        protected WerewolfActionRepository $actionRepository,
        protected WerewolfEventLogger $eventLogger
    ) {
    }

    /**
     * Check whether a living player holds an active (non-Alpha-converted) special role.
     */
    public function hasActiveSpecialRole(WerewolfParticipant $participant, string $roleKey): bool
    {
        if (
            $participant->participant_type !== WerewolfParticipant::TYPE_PLAYER
            || $participant->participation_status !== WerewolfParticipant::STATUS_ALIVE
            || $participant->is_alpha_converted
        ) {
            return false;
        }

        $assignment = $participant->roleAssignment;
        if ($assignment === null) {
            $assignment = WerewolfRoleAssignment::where('room_id', $participant->room_id)
                ->where('participant_id', $participant->id)
                ->first();
        }

        return $assignment !== null && $assignment->original_role === $roleKey;
    }

    /**
     * Return all living active actors for a given special role.
     */
    public function getLivingSpecialRoleActors(WerewolfRoom $room, string $roleKey): Collection
    {
        return WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->where('is_alpha_converted', false)
            ->with('roleAssignment')
            ->get()
            ->filter(fn (WerewolfParticipant $p) => $p->roleAssignment?->original_role === $roleKey)
            ->values();
    }

    // =========================================================================
    // CUPID & LOVERS
    // =========================================================================

    public function submitCupidPairing(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        int $firstLoverId,
        int $secondLoverId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $actor, $firstLoverId, $secondLoverId, $moderatorService) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedActor */
            $lockedActor = WerewolfParticipant::where('id', $actor->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE
                || $lockedRoom->current_phase !== WerewolfModeratorService::PHASE_CUPID
            ) {
                throw ValidationException::withMessages(['phase' => ['Cupid selection is not active right now.']]);
            }

            if ($lockedRoom->is_paused) {
                throw ValidationException::withMessages(['room' => ['The game is currently paused.']]);
            }

            if (!$this->hasActiveSpecialRole($lockedActor, 'cupid')) {
                throw ValidationException::withMessages(['actor' => ['Only Cupid may create a Lovers pair.']]);
            }

            if (
                WerewolfLover::where('room_id', $lockedRoom->id)
                    ->where('cupid_participant_id', $lockedActor->id)
                    ->exists()
            ) {
                throw ValidationException::withMessages(['lovers' => ['You have already created a Lovers pair for this room.']]);
            }

            if ($firstLoverId === $lockedActor->id || $secondLoverId === $lockedActor->id) {
                throw ValidationException::withMessages(['targets' => ['Cupid cannot select themselves as a Lover.']]);
            }

            if ($firstLoverId === $secondLoverId) {
                throw ValidationException::withMessages(['targets' => ['Cupid must select two different players.']]);
            }

            $alreadyPairedIds = WerewolfLover::where('room_id', $lockedRoom->id)
                ->get(['first_lover_id', 'second_lover_id'])
                ->flatMap(fn (WerewolfLover $l) => [(int) $l->first_lover_id, (int) $l->second_lover_id])
                ->unique()
                ->values()
                ->all();

            if (in_array($firstLoverId, $alreadyPairedIds, true) || in_array($secondLoverId, $alreadyPairedIds, true)) {
                throw ValidationException::withMessages(['targets' => ['One of the selected players is already bound in another Lovers pair.']]);
            }

            $first = WerewolfParticipant::where('id', $firstLoverId)
                ->where('room_id', $lockedRoom->id)
                ->players()
                ->alive()
                ->lockForUpdate()
                ->first();
            $second = WerewolfParticipant::where('id', $secondLoverId)
                ->where('room_id', $lockedRoom->id)
                ->players()
                ->alive()
                ->lockForUpdate()
                ->first();

            if ($first === null || $second === null) {
                throw ValidationException::withMessages(['targets' => ['Both selected Lovers must be living players in this room.']]);
            }

            $this->finalizeLoverPair($lockedRoom, $lockedActor, $first, $second, 'cupid_choice');

            if ($this->areAllCupidsFinished($lockedRoom)) {
                return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
            }

            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            return $lockedRoom->fresh();
        });
    }

    public function handleCupidPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        if ($this->areAllCupidsFinished($lockedRoom)) {
            return true;
        }

        if ($trigger !== 'timer_expired') {
            return false;
        }

        $cupids = $this->getLivingSpecialRoleActors($lockedRoom, 'cupid');
        $pairedCupidIds = WerewolfLover::where('room_id', $lockedRoom->id)
            ->pluck('cupid_participant_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $pendingCupids = $cupids->filter(fn (WerewolfParticipant $c) => !in_array((int) $c->id, $pairedCupidIds, true))->values();
        if ($pendingCupids->isEmpty()) {
            $pendingCupids = collect([null]);
        }

        foreach ($pendingCupids as $cupid) {
            $alreadyPairedIds = WerewolfLover::where('room_id', $lockedRoom->id)
                ->get(['first_lover_id', 'second_lover_id'])
                ->flatMap(fn (WerewolfLover $l) => [(int) $l->first_lover_id, (int) $l->second_lover_id])
                ->unique()
                ->values()
                ->all();

            $eligible = WerewolfParticipant::where('room_id', $lockedRoom->id)
                ->players()
                ->alive()
                ->when($cupid !== null, fn ($q) => $q->where('id', '!=', $cupid->id))
                ->when(!empty($alreadyPairedIds), fn ($q) => $q->whereNotIn('id', $alreadyPairedIds))
                ->get()
                ->values();

            if ($eligible->count() < 2) {
                break;
            }

            $firstIndex = random_int(0, $eligible->count() - 1);
            /** @var WerewolfParticipant $first */
            $first = $eligible->get($firstIndex);

            $remaining = $eligible->filter(fn (WerewolfParticipant $p) => $p->id !== $first->id)->values();
            $secondIndex = random_int(0, $remaining->count() - 1);
            /** @var WerewolfParticipant $second */
            $second = $remaining->get($secondIndex);

            $this->finalizeLoverPair($lockedRoom, $cupid, $first, $second, 'timeout_random');
        }

        return true;
    }

    private function areAllCupidsFinished(WerewolfRoom $room): bool
    {
        $cupids = $this->getLivingSpecialRoleActors($room, 'cupid');
        if ($cupids->isEmpty()) {
            return true;
        }

        $pairedCupidIds = WerewolfLover::where('room_id', $room->id)
            ->pluck('cupid_participant_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $pendingCupids = $cupids->filter(fn (WerewolfParticipant $c) => !in_array((int) $c->id, $pairedCupidIds, true))->values();
        if ($pendingCupids->isEmpty()) {
            return true;
        }

        $alreadyPairedIds = WerewolfLover::where('room_id', $room->id)
            ->get(['first_lover_id', 'second_lover_id'])
            ->flatMap(fn (WerewolfLover $l) => [(int) $l->first_lover_id, (int) $l->second_lover_id])
            ->unique()
            ->values()
            ->all();

        // If fewer than 2 unpaired non-self players remain for every pending Cupid, phase can complete
        foreach ($pendingCupids as $cupid) {
            $availableCount = WerewolfParticipant::where('room_id', $room->id)
                ->players()
                ->alive()
                ->where('id', '!=', $cupid->id)
                ->when(!empty($alreadyPairedIds), fn ($q) => $q->whereNotIn('id', $alreadyPairedIds))
                ->count();
            if ($availableCount >= 2) {
                return false;
            }
        }

        return true;
    }

    private function finalizeLoverPair(
        WerewolfRoom $lockedRoom,
        ?WerewolfParticipant $cupid,
        WerewolfParticipant $first,
        WerewolfParticipant $second,
        string $mode
    ): void {
        $this->participantRepository->createLoverPair($lockedRoom, $first, $second, $cupid);

        $f1 = $first->current_faction;
        $f2 = $second->current_faction;
        $isCrossFaction = $f1 !== $f2 && in_array($f1, ['good', 'evil'], true) && in_array($f2, ['good', 'evil'], true);

        if ($isCrossFaction) {
            $first->current_faction = 'lovers';
            $first->save();
            $second->current_faction = 'lovers';
            $second->save();
        }

        if ($cupid !== null) {
            $cupid->current_faction = 'good';
            $cupid->save();

            $action = $this->actionRepository->recordAction(
                $lockedRoom,
                $cupid,
                self::ACTION_CUPID_PAIR,
                WerewolfModeratorService::PHASE_CUPID,
                0,
                $first,
                1,
                0,
                [
                    'first_lover_id' => $first->id,
                    'second_lover_id' => $second->id,
                    'cross_faction' => $isCrossFaction,
                    'mode' => $mode,
                ]
            );
            $action->status = WerewolfAction::STATUS_RESOLVED;
            $action->result = $isCrossFaction ? 'third_faction_lovers' : 'same_faction_lovers';
            $action->save();
        }

        $this->syncRoomFactionCounts($lockedRoom);

        $this->eventLogger->log(
            $lockedRoom,
            $mode === 'timeout_random' ? 'cupid_timeout_paired' : 'cupid_lovers_paired',
            WerewolfModeratorService::PHASE_CUPID,
            0,
            WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
            $cupid,
            null,
            null,
            [
                'first_nickname' => $first->nickname,
                'second_nickname' => $second->nickname,
                'cross_faction' => $isCrossFaction,
            ]
        );
    }

    /**
     * Return private partner nickname ONLY for a paired Lover (never role or faction).
     */
    public function getPrivateLoverNotice(WerewolfRoom $room, WerewolfParticipant $participant): ?array
    {
        $pair = WerewolfLover::where('room_id', $room->id)
            ->active()
            ->where(function ($q) use ($participant) {
                $q->where('first_lover_id', $participant->id)
                    ->orWhere('second_lover_id', $participant->id);
            })
            ->with(['firstLover:id,nickname', 'secondLover:id,nickname'])
            ->first();

        if ($pair === null) {
            return null;
        }

        $partner = (int) $pair->first_lover_id === (int) $participant->id
            ? $pair->secondLover
            : $pair->firstLover;

        if ($partner === null) {
            return null;
        }

        return [
            'partner_nickname' => $partner->nickname,
            'message' => "You have been bound as Lovers with {$partner->nickname}.",
        ];
    }

    // =========================================================================
    // DOCTOR, SEER & SORCERER COLLECTIVE ACTIONS
    // =========================================================================

    public function getEligibleTargetsForRole(WerewolfRoom $room, WerewolfParticipant $actor, string $roleKey): Collection
    {
        $query = WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive();

        if (in_array($roleKey, ['seer', 'sorcerer'], true)) {
            $query->where('id', '!=', $actor->id);
        }

        $candidates = $query->orderBy('nickname')->get();

        if (in_array($roleKey, ['seer', 'sorcerer'], true)) {
            $actionType = $roleKey === 'seer' ? self::ACTION_SEER_INSPECT : self::ACTION_SORCERER_INSPECT;
            $alreadyInspectedIds = WerewolfAction::where('room_id', $room->id)
                ->where('action_type', $actionType)
                ->where('status', WerewolfAction::STATUS_RESOLVED)
                ->pluck('target_participant_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();

            $uninspected = $candidates->filter(fn (WerewolfParticipant $p) => !in_array((int) $p->id, $alreadyInspectedIds, true))->values();
            if ($uninspected->isNotEmpty()) {
                return $uninspected;
            }
        }

        return $candidates->values();
    }

    public function submitDoctorTarget(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        int $targetId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return $this->submitCollectiveRoleVote(
            $room,
            $actor,
            $targetId,
            WerewolfModeratorService::PHASE_NIGHT_DOCTOR,
            'doctor',
            self::ACTION_DOCTOR_PROTECT,
            $moderatorService,
            function (WerewolfRoom $lockedRoom, int $round, WerewolfParticipant $target) {
                $stateData = $lockedRoom->state_data ?? [];
                $stateData['night_actions'][$round]['doctor_protected_id'] = (int) $target->id;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->save();

                $this->computeNightActionSummary($lockedRoom, $round);

                $this->eventLogger->log(
                    $lockedRoom,
                    'doctor_protected',
                    WerewolfModeratorService::PHASE_NIGHT_DOCTOR,
                    $round,
                    WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                    null,
                    $target,
                    null,
                    ['target_nickname' => $target->nickname]
                );
            }
        );
    }

    public function submitSeerTarget(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        int $targetId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return $this->submitCollectiveRoleVote(
            $room,
            $actor,
            $targetId,
            WerewolfModeratorService::PHASE_NIGHT_SEER,
            'seer',
            self::ACTION_SEER_INSPECT,
            $moderatorService,
            function (WerewolfRoom $lockedRoom, int $round, WerewolfParticipant $target) {
                $this->recordSeerResult($lockedRoom, $round, $target);
            }
        );
    }

    public function submitSorcererTarget(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        int $targetId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return $this->submitCollectiveRoleVote(
            $room,
            $actor,
            $targetId,
            WerewolfModeratorService::PHASE_NIGHT_SORCERER,
            'sorcerer',
            self::ACTION_SORCERER_INSPECT,
            $moderatorService,
            function (WerewolfRoom $lockedRoom, int $round, WerewolfParticipant $target) {
                $this->recordSorcererResult($lockedRoom, $round, $target);
            }
        );
    }

    public function handleDoctorPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        if (!empty(($lockedRoom->state_data['night_actions'][$round]['doctor_protected_id'] ?? null))) {
            return true;
        }
        if ($trigger !== 'timer_expired') {
            return false;
        }

        $candidates = WerewolfParticipant::where('room_id', $lockedRoom->id)->players()->alive()->get()->values();
        if ($candidates->isEmpty()) {
            return false;
        }

        /** @var WerewolfParticipant $chosen */
        $chosen = $candidates->get(random_int(0, $candidates->count() - 1));
        $lead = $this->getLivingSpecialRoleActors($lockedRoom, 'doctor')->first();
        if ($lead !== null) {
            $action = $this->actionRepository->recordAction($lockedRoom, $lead, self::ACTION_DOCTOR_PROTECT, WerewolfModeratorService::PHASE_NIGHT_DOCTOR, $round, $chosen);
            $action->status = WerewolfAction::STATUS_TIMED_OUT;
            $action->result = 'random_fallback';
            $action->save();
        }

        $stateData = $lockedRoom->state_data ?? [];
        $stateData['night_actions'][$round]['doctor_protected_id'] = (int) $chosen->id;
        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();
        $this->computeNightActionSummary($lockedRoom, $round);

        return true;
    }

    public function handleSeerPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        if (!empty(($lockedRoom->state_data['night_actions'][$round]['seer_result'] ?? null))) {
            return true;
        }
        if ($trigger !== 'timer_expired') {
            return false;
        }

        $lead = $this->getLivingSpecialRoleActors($lockedRoom, 'seer')->first();
        $candidates = $lead !== null
            ? $this->getEligibleTargetsForRole($lockedRoom, $lead, 'seer')
            : WerewolfParticipant::where('room_id', $lockedRoom->id)->players()->alive()->get()->values();

        if ($candidates->isEmpty()) {
            return false;
        }

        /** @var WerewolfParticipant $chosen */
        $chosen = $candidates->get(random_int(0, $candidates->count() - 1));
        if ($lead !== null) {
            $action = $this->actionRepository->recordAction($lockedRoom, $lead, self::ACTION_SEER_INSPECT, WerewolfModeratorService::PHASE_NIGHT_SEER, $round, $chosen);
            $action->status = WerewolfAction::STATUS_RESOLVED;
            $action->result = 'random_fallback';
            $action->save();
        }

        $this->recordSeerResult($lockedRoom, $round, $chosen);

        return true;
    }

    public function handleSorcererPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        if (!empty(($lockedRoom->state_data['night_actions'][$round]['sorcerer_result'] ?? null))) {
            return true;
        }
        if ($trigger !== 'timer_expired') {
            return false;
        }

        $lead = $this->getLivingSpecialRoleActors($lockedRoom, 'sorcerer')->first();
        $candidates = $lead !== null
            ? $this->getEligibleTargetsForRole($lockedRoom, $lead, 'sorcerer')
            : WerewolfParticipant::where('room_id', $lockedRoom->id)->players()->alive()->get()->values();

        if ($candidates->isEmpty()) {
            return false;
        }

        /** @var WerewolfParticipant $chosen */
        $chosen = $candidates->get(random_int(0, $candidates->count() - 1));
        if ($lead !== null) {
            $action = $this->actionRepository->recordAction($lockedRoom, $lead, self::ACTION_SORCERER_INSPECT, WerewolfModeratorService::PHASE_NIGHT_SORCERER, $round, $chosen);
            $action->status = WerewolfAction::STATUS_RESOLVED;
            $action->result = 'random_fallback';
            $action->save();
        }

        $this->recordSorcererResult($lockedRoom, $round, $chosen);

        return true;
    }

    // =========================================================================
    // WITCH POTIONS
    // =========================================================================

    public function submitWitchAction(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        string $choice,
        ?int $targetId,
        WerewolfModeratorService $moderatorService
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $actor, $choice, $targetId, $moderatorService) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedActor */
            $lockedActor = WerewolfParticipant::where('id', $actor->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE
                || $lockedRoom->current_phase !== WerewolfModeratorService::PHASE_NIGHT_WITCH
            ) {
                throw ValidationException::withMessages(['phase' => ['Witch turn is not active right now.']]);
            }

            if ($lockedRoom->is_paused) {
                throw ValidationException::withMessages(['room' => ['The game is currently paused.']]);
            }

            if (!$this->hasActiveSpecialRole($lockedActor, 'witch')) {
                throw ValidationException::withMessages(['actor' => ['Only the living Witch may use potions.']]);
            }

            /** @var WerewolfRoleAssignment $assignment */
            $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('participant_id', $lockedActor->id)
                ->lockForUpdate()
                ->firstOrFail();

            $round = max(1, (int) $lockedRoom->current_round);
            $stateData = $lockedRoom->state_data ?? [];
            $witchActionsByActor = $stateData['night_actions'][$round]['witch_actions_by_actor'] ?? [];
            if (isset($witchActionsByActor[(int) $lockedActor->id]) || !empty($stateData['night_actions'][$round]['witch_action'])) {
                throw ValidationException::withMessages(['witch' => ['You have already acted as Witch this night.']]);
            }

            $roleState = $assignment->role_state ?? [];
            $healUsed = (bool) ($roleState['heal_potion_used'] ?? false);
            $poisonUsed = (bool) ($roleState['poison_potion_used'] ?? false);

            if ($choice === 'heal') {
                if ($healUsed) {
                    throw ValidationException::withMessages(['witch' => ['Heal Potion has already been used.']]);
                }

                $wolfState = $stateData['night_werewolf'][$round] ?? [];
                $victimId = (int) ($wolfState['selected_victim_id'] ?? 0);

                if ($victimId === 0) {
                    throw ValidationException::withMessages(['witch' => ['There is no Werewolf attack victim to heal tonight.']]);
                }

                $victim = WerewolfParticipant::where('id', $victimId)
                    ->where('room_id', $lockedRoom->id)
                    ->players()
                    ->alive()
                    ->first();
                if ($victim === null) {
                    throw ValidationException::withMessages(['witch' => ['Target is not eligible for healing.']]);
                }

                $roleState['heal_potion_used'] = true;
                $assignment->role_state = $roleState;
                $assignment->save();

                $action = $this->actionRepository->recordAction($lockedRoom, $lockedActor, self::ACTION_WITCH_HEAL, WerewolfModeratorService::PHASE_NIGHT_WITCH, $round, $victim);
                $action->status = WerewolfAction::STATUS_RESOLVED;
                $action->result = 'healed';
                $action->save();

                $stateData['night_actions'][$round]['witch_healed_id'] = (int) $victim->id;
            } elseif ($choice === 'poison') {
                if ($poisonUsed) {
                    throw ValidationException::withMessages(['witch' => ['Death Potion has already been used.']]);
                }

                if ($targetId === null || $targetId === $lockedActor->id) {
                    throw ValidationException::withMessages(['target_participant_id' => ['Select another living player to poison.']]);
                }

                $target = WerewolfParticipant::where('id', $targetId)
                    ->where('room_id', $lockedRoom->id)
                    ->players()
                    ->alive()
                    ->first();

                if ($target === null) {
                    throw ValidationException::withMessages(['target_participant_id' => ['Selected target is not eligible for Death Potion.']]);
                }

                $roleState['poison_potion_used'] = true;
                $assignment->role_state = $roleState;
                $assignment->save();

                $action = $this->actionRepository->recordAction($lockedRoom, $lockedActor, self::ACTION_WITCH_POISON, WerewolfModeratorService::PHASE_NIGHT_WITCH, $round, $target);
                $action->status = WerewolfAction::STATUS_RESOLVED;
                $action->result = 'poisoned';
                $action->save();

                $poisonedIds = array_map('intval', $stateData['night_actions'][$round]['witch_poisoned_ids'] ?? []);
                if (!in_array((int) $target->id, $poisonedIds, true)) {
                    $poisonedIds[] = (int) $target->id;
                }
                $stateData['night_actions'][$round]['witch_poisoned_ids'] = $poisonedIds;
                $stateData['night_actions'][$round]['witch_poisoned_id'] = $poisonedIds[0];
            } elseif ($choice === 'skip') {
                $action = $this->actionRepository->recordAction($lockedRoom, $lockedActor, self::ACTION_WITCH_SKIP, WerewolfModeratorService::PHASE_NIGHT_WITCH, $round, null);
                $action->status = WerewolfAction::STATUS_RESOLVED;
                $action->result = 'skipped';
                $action->save();
            } else {
                throw ValidationException::withMessages(['choice' => ['Invalid Witch action choice.']]);
            }

            $witchActionsByActor[(int) $lockedActor->id] = $choice;
            $stateData['night_actions'][$round]['witch_actions_by_actor'] = $witchActionsByActor;

            // Check whether any other eligible Witch with unused potions still needs to act tonight
            $pendingOtherWitch = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('original_role', 'witch')
                ->whereHas('participant', function ($q) {
                    $q->where('participant_type', WerewolfParticipant::TYPE_PLAYER)
                        ->where('participation_status', WerewolfParticipant::STATUS_ALIVE)
                        ->where('is_alpha_converted', false);
                })
                ->get()
                ->contains(function (WerewolfRoleAssignment $a) use ($witchActionsByActor) {
                    $pid = (int) $a->participant_id;
                    if (isset($witchActionsByActor[$pid])) {
                        return false;
                    }
                    $rs = $a->role_state ?? [];
                    return !((bool) ($rs['heal_potion_used'] ?? false)) || !((bool) ($rs['poison_potion_used'] ?? false));
                });

            if (!$pendingOtherWitch) {
                $stateData['night_actions'][$round]['witch_action'] = count($witchActionsByActor) === 1 ? $choice : 'completed';
            }

            $lockedRoom->state_data = $stateData;
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();
            $this->computeNightActionSummary($lockedRoom, $round);

            $this->eventLogger->log(
                $lockedRoom,
                'witch_acted',
                WerewolfModeratorService::PHASE_NIGHT_WITCH,
                $round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                $lockedActor,
                null,
                null,
                ['choice' => $choice]
            );

            if (!$pendingOtherWitch) {
                return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
            }

            return $lockedRoom->fresh();
        });
    }

    public function handleWitchPhaseGate(WerewolfRoom $lockedRoom, string $trigger): bool
    {
        $round = max(1, (int) $lockedRoom->current_round);
        if (!empty(($lockedRoom->state_data['night_actions'][$round]['witch_action'] ?? null))) {
            return true;
        }
        if ($trigger !== 'timer_expired') {
            return false;
        }

        $stateData = $lockedRoom->state_data ?? [];
        $stateData['night_actions'][$round]['witch_action'] = 'timeout_skipped';
        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();
        $this->computeNightActionSummary($lockedRoom, $round);

        return true;
    }

    /**
     * S11 integration boundary: Witch Day-vote elimination exception allows Death Potion only if unused.
     */
    public function getWitchEliminationPotionState(WerewolfParticipant $witch): array
    {
        $assignment = $witch->roleAssignment ?? WerewolfRoleAssignment::where('participant_id', $witch->id)->first();
        $roleState = $assignment?->role_state ?? [];
        $poisonUsed = (bool) ($roleState['poison_potion_used'] ?? false);

        return [
            'heal_allowed' => false,
            'can_use_death_potion' => !$poisonUsed && !$witch->is_alpha_converted && $assignment?->original_role === 'witch',
        ];
    }

    /**
     * Compute and store deterministic S9 night-action summary for S11's eventual elimination resolution.
     */
    public function computeNightActionSummary(WerewolfRoom $lockedRoom, int $round): array
    {
        $stateData = $lockedRoom->state_data ?? [];
        $wolfState = $stateData['night_werewolf'][$round] ?? [];
        $nightActions = $stateData['night_actions'][$round] ?? [];

        $wolfVictimId = isset($wolfState['selected_victim_id']) ? (int) $wolfState['selected_victim_id'] : null;
        $alphaConverted = ($wolfState['alpha_decision'] ?? null) === 'converted';
        $doctorProtectedId = isset($nightActions['doctor_protected_id']) ? (int) $nightActions['doctor_protected_id'] : null;
        $witchHealedId = isset($nightActions['witch_healed_id']) ? (int) $nightActions['witch_healed_id'] : null;
        $witchPoisonedIds = array_values(array_unique(array_filter(array_map(
            'intval',
            $nightActions['witch_poisoned_ids'] ?? (isset($nightActions['witch_poisoned_id']) ? [$nightActions['witch_poisoned_id']] : [])
        ))));
        $witchPoisonedId = $witchPoisonedIds[0] ?? null;

        $preventedByDoctor = $wolfVictimId !== null && $doctorProtectedId === $wolfVictimId;
        $preventedByWitchHeal = $wolfVictimId !== null && $witchHealedId === $wolfVictimId;

        $pendingEliminations = [];
        if ($wolfVictimId !== null && !$alphaConverted && !$preventedByDoctor && !$preventedByWitchHeal) {
            $pendingEliminations[] = $wolfVictimId;
        }
        foreach ($witchPoisonedIds as $pid) {
            if (!in_array($pid, $pendingEliminations, true)) {
                $pendingEliminations[] = $pid;
            }
        }

        $summary = [
            'werewolf_victim_id' => $wolfVictimId,
            'alpha_converted' => $alphaConverted,
            'doctor_protected_id' => $doctorProtectedId,
            'witch_healed_id' => $witchHealedId,
            'witch_poisoned_id' => $witchPoisonedId,
            'witch_poisoned_ids' => $witchPoisonedIds,
            'prevented_by_doctor' => $preventedByDoctor,
            'prevented_by_witch_heal' => $preventedByWitchHeal,
            'pending_eliminations' => $pendingEliminations,
        ];

        $stateData['night_resolution'][$round] = $summary;
        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();

        return $summary;
    }

    // =========================================================================
    // INTERNAL COLLECTIVE VOTING & RESULT RECORDING HELPERS
    // =========================================================================

    private function submitCollectiveRoleVote(
        WerewolfRoom $room,
        WerewolfParticipant $actor,
        int $targetId,
        string $phase,
        string $roleKey,
        string $actionType,
        WerewolfModeratorService $moderatorService,
        callable $onResolved
    ): WerewolfRoom {
        return DB::transaction(function () use ($room, $actor, $targetId, $phase, $roleKey, $actionType, $moderatorService, $onResolved) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            /** @var WerewolfParticipant $lockedActor */
            $lockedActor = WerewolfParticipant::where('id', $actor->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->status !== WerewolfRoom::STATUS_ACTIVE || $lockedRoom->current_phase !== $phase) {
                throw ValidationException::withMessages(['phase' => ['This role action is not active right now.']]);
            }

            if ($lockedRoom->is_paused) {
                throw ValidationException::withMessages(['room' => ['The game is currently paused.']]);
            }

            if (!$this->hasActiveSpecialRole($lockedActor, $roleKey)) {
                throw ValidationException::withMessages(['actor' => ["You are not authorized to perform the {$roleKey} action."]]);
            }

            $eligible = $this->getEligibleTargetsForRole($lockedRoom, $lockedActor, $roleKey);
            /** @var WerewolfParticipant|null $target */
            $target = $eligible->firstWhere('id', $targetId);
            if ($target === null) {
                throw ValidationException::withMessages(['target_participant_id' => ['Selected target is not eligible.']]);
            }

            $round = max(1, (int) $lockedRoom->current_round);
            $stateData = $lockedRoom->state_data ?? [];
            $phaseState = $stateData[$phase][$round] ?? ['attempt' => 1, 'status' => 'pending'];

            if (($phaseState['status'] ?? 'pending') === 'resolved') {
                throw ValidationException::withMessages(['phase' => ['This action has already been finalized for this night.']]);
            }

            $attempt = (int) ($phaseState['attempt'] ?? 1);

            $alreadyVoted = WerewolfAction::where('room_id', $lockedRoom->id)
                ->where('phase', $phase)
                ->where('round_number', $round)
                ->where('revote_attempt', $attempt)
                ->where('actor_participant_id', $lockedActor->id)
                ->where('action_type', $actionType)
                ->exists();

            if ($alreadyVoted) {
                throw ValidationException::withMessages(['target_participant_id' => ['You have already submitted your choice for this attempt.']]);
            }

            $this->actionRepository->recordAction(
                $lockedRoom,
                $lockedActor,
                $actionType,
                $phase,
                $round,
                $target,
                1,
                $attempt,
                ['target_nickname' => $target->nickname]
            );

            $actors = $this->getLivingSpecialRoleActors($lockedRoom, $roleKey);
            $actorIds = $actors->pluck('id')->all();

            $attemptVotes = WerewolfAction::where('room_id', $lockedRoom->id)
                ->where('phase', $phase)
                ->where('round_number', $round)
                ->where('revote_attempt', $attempt)
                ->where('action_type', $actionType)
                ->whereIn('actor_participant_id', $actorIds)
                ->get();

            if ($attemptVotes->count() < count($actorIds)) {
                $stateData[$phase][$round] = $phaseState;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                return $lockedRoom->fresh();
            }

            $tally = [];
            foreach ($attemptVotes as $vote) {
                $tid = (int) $vote->target_participant_id;
                $tally[$tid] = ($tally[$tid] ?? 0) + 1;
            }

            $maxVotes = max($tally);
            $topTargets = array_keys(array_filter($tally, fn (int $c) => $c === $maxVotes));

            if (count($topTargets) > 1) {
                $nextAttempt = $attempt + 1;
                $phaseState['attempt'] = $nextAttempt;
                $phaseState['status'] = 'revote';
                $roleTurnSecs = max(1, (int) (($lockedRoom->phase_durations ?? [])['role_turn'] ?? 60));

                $stateData[$phase][$round] = $phaseState;
                $lockedRoom->state_data = $stateData;
                $lockedRoom->phase_started_at = now();
                $lockedRoom->phase_deadline_at = now()->addSeconds($roleTurnSecs);
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                return $lockedRoom->fresh();
            }

            $winnerTargetId = (int) $topTargets[0];
            WerewolfAction::whereIn('id', $attemptVotes->pluck('id')->all())
                ->update(['status' => WerewolfAction::STATUS_RESOLVED, 'result' => 'selected']);

            $phaseState['status'] = 'resolved';
            $phaseState['selected_target_id'] = $winnerTargetId;
            $stateData[$phase][$round] = $phaseState;
            $lockedRoom->state_data = $stateData;
            $lockedRoom->save();

            /** @var WerewolfParticipant $winnerTarget */
            $winnerTarget = WerewolfParticipant::findOrFail($winnerTargetId);
            $onResolved($lockedRoom, $round, $winnerTarget);

            return $moderatorService->advanceToNextPhase($lockedRoom, 'action_completed');
        });
    }

    private function recordSeerResult(WerewolfRoom $lockedRoom, int $round, WerewolfParticipant $target): void
    {
        $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
            ->where('participant_id', $target->id)
            ->first();

        $isWerewolfCategory = $target->is_alpha_converted
            || ($assignment !== null && in_array($assignment->original_role, ['werewolf', 'alpha_wolf'], true));

        $stateData = $lockedRoom->state_data ?? [];
        $stateData['night_actions'][$round]['seer_result'] = [
            'target_id' => (int) $target->id,
            'target_nickname' => $target->nickname,
            'is_werewolf' => $isWerewolfCategory,
            'label' => $isWerewolfCategory ? 'Werewolf' : 'Not a Werewolf',
        ];
        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();

        $this->eventLogger->log(
            $lockedRoom,
            'seer_inspected',
            WerewolfModeratorService::PHASE_NIGHT_SEER,
            $round,
            WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
            null,
            $target,
            null,
            ['target_nickname' => $target->nickname, 'is_werewolf' => $isWerewolfCategory]
        );
    }

    private function recordSorcererResult(WerewolfRoom $lockedRoom, int $round, WerewolfParticipant $target): void
    {
        $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
            ->where('participant_id', $target->id)
            ->first();

        $isSeer = !$target->is_alpha_converted && $assignment !== null && $assignment->original_role === 'seer';

        $stateData = $lockedRoom->state_data ?? [];
        $stateData['night_actions'][$round]['sorcerer_result'] = [
            'target_id' => (int) $target->id,
            'target_nickname' => $target->nickname,
            'is_seer' => $isSeer,
            'label' => $isSeer ? 'IS the Seer.' : 'is NOT the Seer.',
        ];
        $lockedRoom->state_data = $stateData;
        $lockedRoom->save();

        $this->eventLogger->log(
            $lockedRoom,
            'sorcerer_inspected',
            WerewolfModeratorService::PHASE_NIGHT_SORCERER,
            $round,
            WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
            null,
            $target,
            null,
            ['target_nickname' => $target->nickname, 'is_seer' => $isSeer]
        );
    }

    private function syncRoomFactionCounts(WerewolfRoom $lockedRoom): void
    {
        $livingPlayers = WerewolfParticipant::where('room_id', $lockedRoom->id)->players()->alive()->get();
        $settings = $lockedRoom->settings ?? [];
        $settings['good_count'] = $livingPlayers->where('current_faction', 'good')->count();
        $settings['evil_count'] = $livingPlayers->where('current_faction', 'evil')->count();
        $settings['lovers_count'] = $livingPlayers->where('current_faction', 'lovers')->count();
        $lockedRoom->settings = $settings;
        $lockedRoom->save();
    }
}
