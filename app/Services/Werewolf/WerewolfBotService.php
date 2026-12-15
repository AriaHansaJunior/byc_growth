<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WerewolfBotService
{
    public const BOT_ACTION_DELAY_SECONDS = 3;
    public const MAX_BOTS_PER_REQUEST = 15;

    public function __construct(
        protected WerewolfParticipantRepository $participantRepository,
        protected WerewolfEventLogger $eventLogger,
        protected WerewolfPackService $packService,
        protected WerewolfSpecialRoleService $specialRoleService,
        protected WerewolfDayVotingService $dayVotingService,
        protected WerewolfEliminationService $eliminationService
    ) {
    }

    /**
     * Strict human > bot cap for special roles:
     * - villager: unlimited bots allowed
     * - any special role with n slots: max floor((n - 1) / 2) bots
     *   (1-2 slots => 0 bots, 3-4 slots => max 1 bot, 5-6 slots => max 2 bots)
     */
    public function maxBotsAllowedForRole(string $roleKey, int $slotCount): int
    {
        if ($slotCount <= 0) {
            return 0;
        }

        if ($roleKey === 'villager') {
            return $slotCount;
        }

        return max(0, (int) floor(($slotCount - 1) / 2));
    }

    /**
     * Minimum human players required so every special role obeys humans > bots.
     */
    public function minimumHumansRequired(array $roleDistribution): int
    {
        $required = 0;
        foreach ($roleDistribution as $roleKey => $count) {
            $slotCount = max(0, (int) $count);
            if ($slotCount === 0 || $roleKey === 'villager') {
                continue;
            }
            $required += $slotCount - $this->maxBotsAllowedForRole($roleKey, $slotCount);
        }

        return $required;
    }

    /**
     * Add $count bot players to a waiting Werewolf room.
     * - Fills open slots up to player_capacity first.
     * - If $count exceeds available slots, automatically expands player_capacity and villager count.
     *
     * @throws ValidationException
     */
    public function addBots(WerewolfRoom $room, int $count = 1): array
    {
        if ($count < 1 || $count > self::MAX_BOTS_PER_REQUEST) {
            throw ValidationException::withMessages([
                'bot_count' => ['You can add between 1 and ' . self::MAX_BOTS_PER_REQUEST . ' bots at a time.'],
            ]);
        }

        return DB::transaction(function () use ($room, $count) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->status !== WerewolfRoom::STATUS_WAITING) {
                throw ValidationException::withMessages([
                    'room' => ['Bots can only be added while the room is in waiting status.'],
                ]);
            }

            $existingParticipants = WerewolfParticipant::where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->get();

            $currentPlayerCount = $existingParticipants
                ->where('participant_type', WerewolfParticipant::TYPE_PLAYER)
                ->count();

            $newTotalPlayers = $currentPlayerCount + $count;
            $expandedBy = 0;

            if ($newTotalPlayers > (int) $lockedRoom->player_capacity) {
                $expandedBy = $newTotalPlayers - (int) $lockedRoom->player_capacity;
                $distribution = $lockedRoom->role_distribution ?? [];
                $distribution['villager'] = ((int) ($distribution['villager'] ?? 0)) + $expandedBy;
                $lockedRoom->player_capacity = $newTotalPlayers;
                $lockedRoom->role_distribution = $distribution;
            }

            $takenLower = $existingParticipants
                ->pluck('nickname')
                ->map(fn ($n) => mb_strtolower((string) $n, 'UTF-8'))
                ->all();

            $createdBots = [];
            $botNumber = 1;

            for ($i = 0; $i < $count; $i++) {
                while (in_array(mb_strtolower("Bot {$botNumber}", 'UTF-8'), $takenLower, true)) {
                    $botNumber++;
                }
                $nickname = "Bot {$botNumber}";
                $takenLower[] = mb_strtolower($nickname, 'UTF-8');
                $botNumber++;

                $rawToken = 'bot_' . bin2hex(random_bytes(28));
                $bot = $this->participantRepository->createParticipant($lockedRoom, [
                    'nickname' => $nickname,
                    'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken($rawToken),
                    'participant_type' => WerewolfParticipant::TYPE_PLAYER,
                    'is_bot' => true,
                    'connection_status' => WerewolfParticipant::CONN_CONNECTED,
                    'participation_status' => WerewolfParticipant::STATUS_ALIVE,
                    'joined_at' => now(),
                    'last_activity_at' => now(),
                ]);

                $createdBots[] = $bot;
            }

            $lockedRoom->joined_players_count = $newTotalPlayers;
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'bots_added',
                $lockedRoom->current_phase ?? 'lobby',
                (int) $lockedRoom->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                null,
                null,
                [
                    'added_count' => $count,
                    'expanded_capacity_by' => $expandedBy,
                    'nicknames' => array_map(fn (WerewolfParticipant $b) => $b->nickname, $createdBots),
                ]
            );

            return [
                'room' => $lockedRoom->fresh(),
                'added_bots' => $createdBots,
                'expanded_by' => $expandedBy,
            ];
        });
    }

    /**
     * Execute pending fair, role-compliant bot actions for the active phase.
     * Bots NEVER inspect other players' secret roles.
     */
    public function processPendingBotActions(WerewolfRoom $room, WerewolfModeratorService $moderatorService): WerewolfRoom
    {
        if ($room->status !== WerewolfRoom::STATUS_ACTIVE || $room->is_paused) {
            return $room;
        }

        $hasLivingBots = WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->where('is_bot', true)
            ->exists();

        if (!$hasLivingBots) {
            return $room;
        }

        $phase = (string) $room->current_phase;

        if ($phase === WerewolfModeratorService::PHASE_NIGHT_WEREWOLF) {
            return $this->processNightWerewolfBots($room, $moderatorService);
        }

        if (in_array($phase, [
            WerewolfModeratorService::PHASE_NIGHT_DOCTOR,
            WerewolfModeratorService::PHASE_NIGHT_SEER,
            WerewolfModeratorService::PHASE_NIGHT_SORCERER,
        ], true)) {
            return $this->processNightSpecialRoleBots($room, $phase, $moderatorService);
        }

        if ($phase === WerewolfModeratorService::PHASE_DAY_VOTING) {
            return $this->processDayVotingBots($room, $moderatorService);
        }

        if (in_array($phase, [
            WerewolfModeratorService::PHASE_NIGHT_RESOLUTION,
            WerewolfModeratorService::PHASE_DAY_RESOLUTION,
        ], true)) {
            return $this->processHunterBotIfNeeded($room, $moderatorService);
        }

        return $room;
    }

    protected function processNightWerewolfBots(WerewolfRoom $room, WerewolfModeratorService $moderatorService): WerewolfRoom
    {
        $round = max(1, (int) $room->current_round);
        $nightState = $room->state_data['night_werewolf'][$round] ?? [];
        $attempt = (int) ($nightState['attempt'] ?? 1);

        $packMembers = WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->get()
            ->filter(fn (WerewolfParticipant $p) => $this->packService->isPackMember($p))
            ->values();

        $botWolves = $packMembers->where('is_bot', true)->values();
        if ($botWolves->isEmpty()) {
            return $room;
        }

        $humanWolfIds = $packMembers->where('is_bot', false)->pluck('id')->all();

        $existingVotes = WerewolfAction::where('room_id', $room->id)
            ->where('phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF)
            ->where('round_number', $round)
            ->where('revote_attempt', $attempt)
            ->where('action_type', WerewolfPackService::ACTION_WEREWOLF_VOTE)
            ->orderBy('created_at')
            ->get();

        $votedActorIds = $existingVotes->pluck('actor_participant_id')->map(fn ($id) => (int) $id)->all();
        $pendingBots = $botWolves->filter(fn (WerewolfParticipant $b) => !in_array((int) $b->id, $votedActorIds, true))->values();

        if ($pendingBots->isEmpty()) {
            return $room;
        }

        // Check if any living human pack member has voted
        $humanVote = $existingVotes->first(fn (WerewolfAction $a) => in_array((int) $a->actor_participant_id, $humanWolfIds, true));

        $targetId = null;
        if ($humanVote !== null) {
            // Follow the human teammate's vote after BOT_ACTION_DELAY_SECONDS (or immediately if deadline <= 4s)
            $elapsed = $humanVote->created_at ? $humanVote->created_at->diffInSeconds(now()) : self::BOT_ACTION_DELAY_SECONDS;
            $remaining = $room->phase_deadline_at ? max(0, (int) now()->diffInSeconds($room->phase_deadline_at, false)) : 0;
            if ($elapsed < self::BOT_ACTION_DELAY_SECONDS && $remaining > 4) {
                return $room;
            }
            $targetId = (int) $humanVote->target_participant_id;
        } else {
            // Wait for human teammates unless all human wolves are eliminated or timer is almost up
            $remaining = $room->phase_deadline_at ? max(0, (int) now()->diffInSeconds($room->phase_deadline_at, false)) : 0;
            $phaseElapsed = $room->phase_started_at ? $room->phase_started_at->diffInSeconds(now()) : self::BOT_ACTION_DELAY_SECONDS;
            if (!empty($humanWolfIds) && $remaining > 4) {
                return $room;
            }
            if ($phaseElapsed < self::BOT_ACTION_DELAY_SECONDS && $remaining > 4) {
                return $room;
            }
        }

        $currentRoom = $room;
        foreach ($pendingBots as $bot) {
            if ($currentRoom->current_phase !== WerewolfModeratorService::PHASE_NIGHT_WEREWOLF) {
                break;
            }
            $eligible = $this->packService->getEligibleTargets($currentRoom, $bot);
            if ($eligible->isEmpty()) {
                continue;
            }

            $chosenId = ($targetId !== null && $eligible->contains('id', $targetId))
                ? $targetId
                : (int) $eligible->values()->get(random_int(0, $eligible->count() - 1))->id;

            try {
                $currentRoom = $this->packService->submitWerewolfTarget($currentRoom, $bot, $chosenId, $moderatorService);
            } catch (ValidationException) {
                // Phase may have just advanced concurrently
                break;
            }
        }

        return $currentRoom->fresh();
    }

    protected function processNightSpecialRoleBots(WerewolfRoom $room, string $phase, WerewolfModeratorService $moderatorService): WerewolfRoom
    {
        $map = [
            WerewolfModeratorService::PHASE_NIGHT_DOCTOR => [
                'role' => 'doctor',
                'action' => WerewolfSpecialRoleService::ACTION_DOCTOR_PROTECT,
                'method' => 'submitDoctorTarget',
            ],
            WerewolfModeratorService::PHASE_NIGHT_SEER => [
                'role' => 'seer',
                'action' => WerewolfSpecialRoleService::ACTION_SEER_INSPECT,
                'method' => 'submitSeerTarget',
            ],
            WerewolfModeratorService::PHASE_NIGHT_SORCERER => [
                'role' => 'sorcerer',
                'action' => WerewolfSpecialRoleService::ACTION_SORCERER_INSPECT,
                'method' => 'submitSorcererTarget',
            ],
        ];

        $cfg = $map[$phase] ?? null;
        if ($cfg === null) {
            return $room;
        }

        $round = max(1, (int) $room->current_round);
        $phaseState = $room->state_data[$phase][$round] ?? [];
        $attempt = (int) ($phaseState['attempt'] ?? 1);

        $roleHolders = WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->get()
            ->filter(fn (WerewolfParticipant $p) => $this->specialRoleService->hasActiveSpecialRole($p, $cfg['role']))
            ->values();

        $botHolders = $roleHolders->where('is_bot', true)->values();
        if ($botHolders->isEmpty()) {
            return $room;
        }

        $humanHolderIds = $roleHolders->where('is_bot', false)->pluck('id')->all();

        $existingVotes = WerewolfAction::where('room_id', $room->id)
            ->where('phase', $phase)
            ->where('round_number', $round)
            ->where('revote_attempt', $attempt)
            ->where('action_type', $cfg['action'])
            ->orderBy('created_at')
            ->get();

        $votedActorIds = $existingVotes->pluck('actor_participant_id')->map(fn ($id) => (int) $id)->all();
        $pendingBots = $botHolders->filter(fn (WerewolfParticipant $b) => !in_array((int) $b->id, $votedActorIds, true))->values();

        if ($pendingBots->isEmpty()) {
            return $room;
        }

        $humanVote = $existingVotes->first(fn (WerewolfAction $a) => in_array((int) $a->actor_participant_id, $humanHolderIds, true));
        $remaining = $room->phase_deadline_at ? max(0, (int) now()->diffInSeconds($room->phase_deadline_at, false)) : 0;

        $targetId = null;
        if ($humanVote !== null) {
            $elapsed = $humanVote->created_at ? $humanVote->created_at->diffInSeconds(now()) : self::BOT_ACTION_DELAY_SECONDS;
            if ($elapsed < self::BOT_ACTION_DELAY_SECONDS && $remaining > 4) {
                return $room;
            }
            $targetId = (int) $humanVote->target_participant_id;
        } else {
            $phaseElapsed = $room->phase_started_at ? $room->phase_started_at->diffInSeconds(now()) : self::BOT_ACTION_DELAY_SECONDS;
            if (!empty($humanHolderIds) && $remaining > 4) {
                return $room;
            }
            if ($phaseElapsed < self::BOT_ACTION_DELAY_SECONDS && $remaining > 4) {
                return $room;
            }
        }

        $currentRoom = $room;
        $submitMethod = $cfg['method'];

        foreach ($pendingBots as $bot) {
            if ($currentRoom->current_phase !== $phase) {
                break;
            }
            $eligible = $this->specialRoleService->getEligibleTargetsForRole($currentRoom, $bot, $cfg['role']);
            if ($eligible->isEmpty()) {
                continue;
            }

            $chosenId = ($targetId !== null && $eligible->contains('id', $targetId))
                ? $targetId
                : (int) $eligible->values()->get(random_int(0, $eligible->count() - 1))->id;

            try {
                $currentRoom = $this->specialRoleService->{$submitMethod}($currentRoom, $bot, $chosenId, $moderatorService);
            } catch (ValidationException) {
                break;
            }
        }

        return $currentRoom->fresh();
    }

    protected function processDayVotingBots(WerewolfRoom $room, WerewolfModeratorService $moderatorService): WerewolfRoom
    {
        $round = max(1, (int) $room->current_round);
        $dayState = $room->state_data['day_voting'][$round] ?? [];
        $attempt = (int) ($dayState['attempt'] ?? 1);

        $livingBots = WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->where('is_bot', true)
            ->get();

        if ($livingBots->isEmpty()) {
            return $room;
        }

        $votedActorIds = WerewolfAction::where('room_id', $room->id)
            ->where('phase', WerewolfModeratorService::PHASE_DAY_VOTING)
            ->where('round_number', $round)
            ->where('revote_attempt', $attempt)
            ->where('action_type', WerewolfDayVotingService::ACTION_DAY_VOTE)
            ->pluck('actor_participant_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $pendingBots = $livingBots->filter(fn (WerewolfParticipant $b) => !in_array((int) $b->id, $votedActorIds, true))->values();
        if ($pendingBots->isEmpty()) {
            return $room;
        }

        $remaining = $room->phase_deadline_at ? max(0, (int) now()->diffInSeconds($room->phase_deadline_at, false)) : 0;
        $phaseElapsed = $room->phase_started_at ? $room->phase_started_at->diffInSeconds(now()) : self::BOT_ACTION_DELAY_SECONDS;
        if ($phaseElapsed < self::BOT_ACTION_DELAY_SECONDS && $remaining > 5) {
            return $room;
        }

        $humanActions = WerewolfAction::where('room_id', $room->id)
            ->where('phase', WerewolfModeratorService::PHASE_DAY_VOTING)
            ->where('round_number', $round)
            ->where('revote_attempt', $attempt)
            ->where('action_type', WerewolfDayVotingService::ACTION_DAY_VOTE)
            ->whereNotIn('actor_participant_id', $livingBots->pluck('id')->all())
            ->get();
        $humanChoseTarget = $humanActions->contains(fn (WerewolfAction $a) => $a->target_participant_id !== null);
        $humanAbstainedOnly = $humanActions->isNotEmpty() && !$humanChoseTarget;

        $currentRoom = $room;
        foreach ($pendingBots as $bot) {
            if ($currentRoom->current_phase !== WerewolfModeratorService::PHASE_DAY_VOTING) {
                break;
            }

            if ($humanAbstainedOnly) {
                try {
                    $currentRoom = $this->dayVotingService->submitDayVote($currentRoom, $bot, null, $moderatorService);
                } catch (ValidationException) {
                    break;
                }
                continue;
            }

            $eligible = $this->dayVotingService->getEligibleTargets($currentRoom, $bot);
            // Exclude self; if bot is a Werewolf pack member, avoid voting off its own packmates
            $filtered = $eligible->filter(fn (WerewolfParticipant $t) => (int) $t->id !== (int) $bot->id);
            if ($this->packService->isPackMember($bot)) {
                $nonPack = $filtered->filter(fn (WerewolfParticipant $t) => !$this->packService->isPackMember($t));
                if ($nonPack->isNotEmpty()) {
                    $filtered = $nonPack;
                }
            }

            $pool = $filtered->isNotEmpty() ? $filtered->values() : $eligible->values();
            if ($pool->isEmpty()) {
                continue;
            }

            $chosen = $pool->get(random_int(0, $pool->count() - 1));
            try {
                $currentRoom = $this->dayVotingService->submitDayVote($currentRoom, $bot, (int) $chosen->id, $moderatorService);
            } catch (ValidationException) {
                break;
            }
        }

        return $currentRoom->fresh();
    }

    protected function processHunterBotIfNeeded(WerewolfRoom $room, WerewolfModeratorService $moderatorService): WerewolfRoom
    {
        $round = max(1, (int) $room->current_round);
        $resKey = $room->current_phase === WerewolfModeratorService::PHASE_NIGHT_RESOLUTION
            ? 'night_resolution'
            : 'day_resolution';
        $block = $room->state_data[$resKey][$round] ?? [];
        if (($block['status'] ?? null) !== 'awaiting_hunter') {
            return $room;
        }

        $hunterId = (int) ($block['pending_hunter_id'] ?? 0);
        if ($hunterId <= 0) {
            return $room;
        }

        $hunter = WerewolfParticipant::where('room_id', $room->id)
            ->where('id', $hunterId)
            ->where('is_bot', true)
            ->first();

        if ($hunter === null) {
            return $room;
        }

        $targets = WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->alive()
            ->where('id', '!=', $hunter->id)
            ->get()
            ->values();

        if ($targets->isEmpty()) {
            return $room;
        }

        $chosen = $targets->get(random_int(0, $targets->count() - 1));
        try {
            return $this->eliminationService->submitHunterRetaliation($room, $hunter, (int) $chosen->id, $moderatorService);
        } catch (ValidationException) {
            return $room;
        }
    }
}
