<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WerewolfRoleAssignmentService
{
    public function __construct(
        protected WerewolfRoleTemplateService $templateService,
        protected WerewolfParticipantRepository $participantRepository,
        protected WerewolfGuideCatalog $catalog,
        protected WerewolfEventLogger $eventLogger
    ) {
    }

    /**
     * Atomically start a waiting Werewolf room, shuffle roles via CSPRNG Fisher-Yates,
     * assign one private role to each actual player, and transition to role_reveal.
     *
     * @throws ValidationException
     */
    public function startGame(WerewolfRoom $room): WerewolfRoom
    {
        return DB::transaction(function () use ($room) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->status !== WerewolfRoom::STATUS_WAITING) {
                throw ValidationException::withMessages([
                    'room' => ['This room has already started or is no longer waiting.'],
                ]);
            }

            // Revalidate stored configuration independently
            $validated = $this->templateService->validateConfiguration(
                $lockedRoom->player_capacity,
                $lockedRoom->role_distribution ?? [],
                $lockedRoom->enabled_optional_roles ?? [],
                $lockedRoom->phase_durations ?? []
            );

            // Prevent duplicate initialization
            if (WerewolfRoleAssignment::where('room_id', $lockedRoom->id)->exists()) {
                throw ValidationException::withMessages([
                    'room' => ['Role assignments already exist for this room.'],
                ]);
            }

            // Fetch actual eligible players only (never spectators)
            $players = WerewolfParticipant::where('room_id', $lockedRoom->id)
                ->players()
                ->where('participation_status', WerewolfParticipant::STATUS_ALIVE)
                ->lockForUpdate()
                ->get();

            if ($players->count() !== (int) $lockedRoom->player_capacity) {
                throw ValidationException::withMessages([
                    'room' => ['Waiting for all players to join before starting the game.'],
                ]);
            }

            // Separate humans and bots to enforce strict humans > bots on every special role
            $humans = $players->where('is_bot', false)->values()->all();
            $bots = $players->where('is_bot', true)->values()->all();
            $humans = $this->secureShuffle($humans);
            $bots = $this->secureShuffle($bots);

            /** @var WerewolfBotService $botService */
            $botService = app(WerewolfBotService::class);
            $minHumansRequired = $botService->minimumHumansRequired($validated['role_distribution']);
            if (count($humans) < $minHumansRequired) {
                throw ValidationException::withMessages([
                    'room' => [
                        "At least {$minHumansRequired} human player(s) are required for the configured special roles (currently " . count($humans) . ' human(s)). Add more humans or reduce special roles.',
                    ],
                ]);
            }

            // 1. Build mandatory-human special role slots + bot-eligible remaining pool
            $mandatoryHumanRoles = [];
            $botEligibleRoles = [];
            foreach ($validated['role_distribution'] as $roleKey => $count) {
                $slotCount = (int) $count;
                if ($slotCount <= 0) {
                    continue;
                }
                if ($roleKey === 'villager') {
                    for ($i = 0; $i < $slotCount; $i++) {
                        $botEligibleRoles[] = 'villager';
                    }
                    continue;
                }

                $maxBots = $botService->maxBotsAllowedForRole($roleKey, $slotCount);
                $minHumans = $slotCount - $maxBots;
                for ($i = 0; $i < $minHumans; $i++) {
                    $mandatoryHumanRoles[] = $roleKey;
                }
                for ($i = 0; $i < $maxBots; $i++) {
                    $botEligibleRoles[] = $roleKey;
                }
            }

            $mandatoryHumanRoles = $this->secureShuffle($mandatoryHumanRoles);
            $botEligibleRoles = $this->secureShuffle($botEligibleRoles);

            // 2. Assign mandatory human special roles to randomly shuffled humans
            $assignmentsMap = [];
            $humanIdx = 0;
            foreach ($mandatoryHumanRoles as $roleKey) {
                $assignmentsMap[] = ['player' => $humans[$humanIdx], 'role' => $roleKey];
                $humanIdx++;
            }

            // 3. Mix remaining humans + all bots randomly over the bot-eligible pool (villagers + allowed extra special slots)
            $remainingParticipants = array_merge(array_slice($humans, $humanIdx), $bots);
            $remainingParticipants = $this->secureShuffle($remainingParticipants);

            foreach ($remainingParticipants as $index => $player) {
                $assignmentsMap[] = ['player' => $player, 'role' => $botEligibleRoles[$index]];
            }

            foreach ($assignmentsMap as $entry) {
                /** @var WerewolfParticipant $player */
                $player = $entry['player'];
                $roleKey = $entry['role'];
                $faction = in_array($roleKey, WerewolfRoleTemplateService::EVIL_FACTION_ROLES, true)
                    ? 'evil'
                    : 'good';

                $roleState = $this->buildInitialRoleState($roleKey);

                $assignment = $this->participantRepository->assignRole($player, $roleKey, $faction, $roleState);

                // Auto-confirm bot role cards so bots never stall Role Reveal
                if ($player->is_bot) {
                    $assignment->revealed_confirmed_at = now();
                    $assignment->save();
                }

                $player->current_faction = $faction;
                $player->save();
            }

            $lockedRoom->status = WerewolfRoom::STATUS_ACTIVE;
            $lockedRoom->current_phase = 'role_reveal';
            $lockedRoom->current_round = 0;
            $lockedRoom->started_at = now();
            $lockedRoom->joined_players_count = $players->count();
            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            // If every player already confirmed (e.g. edge case), advance automatically
            $this->tryCompleteRoleRevealPhase($lockedRoom);

            $this->eventLogger->log(
                $lockedRoom,
                'game_started',
                'role_reveal',
                0,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                null,
                null,
                [
                    'player_count' => $players->count(),
                    'has_cupid' => ((int) ($validated['role_distribution']['cupid'] ?? 0)) > 0,
                ]
            );

            return $lockedRoom->fresh();
        });
    }

    /**
     * Retrieve the authenticated player's own private role payload (never spectators or other players).
     *
     * @throws ValidationException
     */
    public function getPrivateRoleForParticipant(WerewolfRoom $room, WerewolfParticipant $participant): array
    {
        if ((int) $participant->room_id !== (int) $room->id) {
            throw ValidationException::withMessages([
                'participant' => ['Participant does not belong to this room.'],
            ]);
        }

        if ($room->status === WerewolfRoom::STATUS_WAITING) {
            throw ValidationException::withMessages([
                'room' => ['The game has not started yet.'],
            ]);
        }

        if ($participant->participant_type !== WerewolfParticipant::TYPE_PLAYER) {
            throw ValidationException::withMessages([
                'participant' => ['Spectators do not receive a playable role.'],
            ]);
        }

        $assignment = WerewolfRoleAssignment::where('room_id', $room->id)
            ->where('participant_id', $participant->id)
            ->firstOrFail();

        $catalogByKey = collect($this->catalog->getRoles())->keyBy('key');
        $meta = $catalogByKey[$assignment->assigned_role] ?? [
            'name' => ucwords(str_replace('_', ' ', $assignment->assigned_role)),
            'faction' => ucfirst($assignment->original_faction),
            'description' => '',
            'abilities' => [],
            'limitations' => [],
        ];

        $minionWolves = null;
        if ($assignment->original_role === 'minion') {
            $minionWolves = WerewolfRoleAssignment::where('room_id', $room->id)
                ->whereIn('original_role', ['werewolf', 'alpha_wolf'])
                ->with('participant:id,nickname')
                ->get()
                ->map(fn (WerewolfRoleAssignment $row) => $row->participant?->nickname)
                ->filter()
                ->sort(fn (string $a, string $b) => strcasecmp($a, $b))
                ->values()
                ->all();
        }

        $svgHtml = view('games.game-center.werewolf.partials.role-illustration', [
            'roleKey' => $assignment->assigned_role,
        ])->render();

        return [
            'room' => [
                'room_code' => $room->room_code,
                'status' => $room->status,
                'current_phase' => $room->current_phase,
                'state_version' => (int) $room->state_version,
            ],
            'role' => [
                'participant_id' => (int) $participant->id,
                'nickname' => $participant->nickname,
                'assigned_role' => $assignment->assigned_role,
                'role_name' => $meta['name'],
                'original_faction' => $assignment->original_faction,
                'faction_label' => ucfirst($assignment->original_faction) . ' Faction',
                'description' => $meta['description'],
                'abilities' => $meta['abilities'],
                'limitations' => $meta['limitations'],
                'confirmed' => $assignment->revealed_confirmed_at !== null,
                'revealed_confirmed_at' => $assignment->revealed_confirmed_at?->toIso8601String(),
                'minion_wolves' => $minionWolves,
                'artwork_svg' => $svgHtml,
            ],
        ];
    }

    /**
     * Confirm that the authenticated player has read their role, and transition the room
     * to cupid or night_1 once all eligible players have confirmed.
     *
     * @throws ValidationException
     */
    public function confirmRoleRead(WerewolfRoom $room, WerewolfParticipant $participant): array
    {
        if ((int) $participant->room_id !== (int) $room->id) {
            throw ValidationException::withMessages([
                'participant' => ['Participant does not belong to this room.'],
            ]);
        }

        if ($participant->participant_type !== WerewolfParticipant::TYPE_PLAYER) {
            throw ValidationException::withMessages([
                'participant' => ['Spectators cannot confirm role cards.'],
            ]);
        }

        if ($room->status !== WerewolfRoom::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'room' => ['Room is not currently active.'],
            ]);
        }

        $updatedRoom = DB::transaction(function () use ($room, $participant) {
            /** @var WerewolfRoom $lockedRoom */
            $lockedRoom = WerewolfRoom::where('id', $room->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var WerewolfRoleAssignment $assignment */
            $assignment = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
                ->where('participant_id', $participant->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($assignment->revealed_confirmed_at === null) {
                $assignment->revealed_confirmed_at = now();
                $assignment->save();

                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                $this->eventLogger->log(
                    $lockedRoom,
                    'role_confirmed',
                    $lockedRoom->current_phase ?? 'role_reveal',
                    (int) $lockedRoom->current_round,
                    WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                    $participant,
                    null,
                    null,
                    ['nickname' => $participant->nickname]
                );
            }

            $this->tryCompleteRoleRevealPhase($lockedRoom);

            return $lockedRoom->fresh();
        });

        return $this->getPrivateRoleForParticipant($updatedRoom, $participant->fresh());
    }

    /**
     * Idempotently transition from role_reveal to cupid (if configured) or night_1
     * once every eligible active player has confirmed.
     */
    public function tryCompleteRoleRevealPhase(WerewolfRoom $lockedRoom): bool
    {
        if ($lockedRoom->current_phase !== 'role_reveal') {
            return false;
        }

        $eligiblePlayerIds = WerewolfParticipant::where('room_id', $lockedRoom->id)
            ->players()
            ->where('participation_status', WerewolfParticipant::STATUS_ALIVE)
            ->pluck('id');

        if ($eligiblePlayerIds->isEmpty()) {
            return false;
        }

        $assignedCount = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
            ->whereIn('participant_id', $eligiblePlayerIds)
            ->count();

        if ($assignedCount < $eligiblePlayerIds->count()) {
            return false;
        }

        $confirmedCount = WerewolfRoleAssignment::where('room_id', $lockedRoom->id)
            ->whereIn('participant_id', $eligiblePlayerIds)
            ->whereNotNull('revealed_confirmed_at')
            ->count();

        if ($confirmedCount < $eligiblePlayerIds->count()) {
            return false;
        }

        $hasCupid = ((int) ($lockedRoom->role_distribution['cupid'] ?? 0)) > 0;
        $nextPhase = $hasCupid ? 'cupid' : 'night_1';

        $lockedRoom->current_phase = $nextPhase;
        $lockedRoom->current_round = $hasCupid ? 0 : 1;
        $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
        $lockedRoom->save();

        $this->eventLogger->log(
            $lockedRoom,
            'phase_transitioned',
            $nextPhase,
            (int) $lockedRoom->current_round,
            WerewolfEventLog::VISIBILITY_PUBLIC,
            null,
            null,
            null,
            [
                'from' => 'role_reveal',
                'to' => $nextPhase,
                'confirmed_players' => $confirmedCount,
            ]
        );

        return true;
    }

    /**
     * Cryptographically secure Fisher-Yates shuffle using random_int().
     */
    private function secureShuffle(array $items): array
    {
        $count = count($items);
        for ($i = $count - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            if ($i !== $j) {
                $tmp = $items[$i];
                $items[$i] = $items[$j];
                $items[$j] = $tmp;
            }
        }

        return $items;
    }

    private function buildInitialRoleState(string $roleKey): array
    {
        return match ($roleKey) {
            'witch' => [
                'heal_potion_used' => false,
                'poison_potion_used' => false,
            ],
            'alpha_wolf' => [
                'conversion_used' => false,
            ],
            'mayor' => [
                'claimed' => false,
            ],
            default => [],
        };
    }
}
