<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverLover;
use App\Models\Undercover\UndercoverRoleAssignment;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomPlayer;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class GameInitializationService
{
    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected RoleConfigurationService $roleConfigService,
        protected UndercoverGameRepository $games
    ) {
    }

    /**
     * Cryptographically secure Fisher-Yates shuffle using random_int().
     *
     * @template T
     * @param array<int, T> $items
     * @return array<int, T>
     */
    public function secureShuffle(array $items): array
    {
        $list = array_values($items);
        $count = count($list);

        for ($i = $count - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $temp = $list[$i];
            $list[$i] = $list[$j];
            $list[$j] = $temp;
        }

        return $list;
    }

    /**
     * Initialize Game, assign Base Roles & Special Modifiers, and enter secret_card_reveal.
     */
    public function startGame(User $host, UndercoverRoom $room): UndercoverGame
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): UndercoverGame {
            $lockedRoom = UndercoverRoom::query()
                ->where('id', $room->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedGame = UndercoverGame::query()
                ->where('room_id', $lockedRoom->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame || $lockedGame->status !== 'setup') {
                throw ValidationException::withMessages([
                    'game' => ['Game sudah diinisialisasi atau tidak berada pada status setup.'],
                ]);
            }

            if ($lockedRoom->status !== 'waiting') {
                throw ValidationException::withMessages([
                    'room' => ['Room tidak berada dalam status waiting untuk memulai Game.'],
                ]);
            }

            if (UndercoverRoleAssignment::query()->where('game_id', $lockedGame->id)->exists()) {
                throw ValidationException::withMessages([
                    'game' => ['Role assignment untuk Game ini sudah dibuat sebelumnya.'],
                ]);
            }

            if (trim((string) $lockedGame->civilian_word_snapshot) === '' || trim((string) $lockedGame->undercover_word_snapshot) === '') {
                throw ValidationException::withMessages([
                    'word_pair' => ['Snapshot Word Pair belum lengkap untuk Game ini.'],
                ]);
            }

            $activePlayers = UndercoverRoomPlayer::query()
                ->where('room_id', $lockedRoom->id)
                ->where('participation_status', 'active')
                ->orderBy('id')
                ->get();

            if ($activePlayers->count() !== (int) $lockedGame->total_players) {
                throw ValidationException::withMessages([
                    'players' => [
                        "Jumlah pemain aktif ({$activePlayers->count()}) harus sama persis dengan kapasitas konfigurasi ({$lockedGame->total_players}).",
                    ],
                ]);
            }

            foreach ($activePlayers as $rp) {
                if (!is_string($rp->device_token_hash) || strlen($rp->device_token_hash) !== 64) {
                    throw ValidationException::withMessages([
                        'players' => ["Pemain {$rp->nickname} tidak memiliki identitas perangkat yang valid."],
                    ]);
                }
            }

            // Re-validate Role & Modifier configuration from normalized table
            $configs = $lockedGame->roleConfigs()->get();
            $baseMap = $configs->where('configuration_type', 'base_role')->pluck('quantity', 'role_key');
            $modMap = $configs->where('configuration_type', 'special_modifier')->pluck('quantity', 'role_key');

            $validated = $this->roleConfigService->validateAndNormalize([
                'total_players' => $lockedGame->total_players,
                'civilian' => (int) ($baseMap['civilian'] ?? 0),
                'undercover' => (int) ($baseMap['undercover'] ?? 0),
                'mr_white' => (int) ($baseMap['mr_white'] ?? 0),
                'joy_fool' => (int) ($modMap['joy_fool'] ?? 0),
                'revenger' => (int) ($modMap['revenger'] ?? 0),
                'lovers_enabled' => ((int) ($modMap['lovers'] ?? 0)) === 1,
                'ghost' => (int) ($modMap['ghost'] ?? 0),
                'mr_meme' => (int) ($modMap['mr_meme'] ?? 0),
            ]);

            // Create Game Participants (auto-confirm secret cards for bots so bots never block reveal)
            /** @var Collection<int, UndercoverGameParticipant> $participants */
            $participants = collect();
            $botParticipantIds = [];
            $nowConfirm = now();
            foreach ($activePlayers as $rp) {
                $gp = UndercoverGameParticipant::query()->create([
                    'game_id' => $lockedGame->id,
                    'room_player_id' => $rp->id,
                    'nickname_snapshot' => $rp->nickname,
                    'participation_status' => 'alive',
                    'is_ghost_voter' => false,
                    'card_confirmed_at' => $rp->is_bot ? $nowConfirm : null,
                ]);
                $participants->push($gp);
                if ($rp->is_bot) {
                    $botParticipantIds[] = (int) $gp->id;
                }
            }

            $allocated = $this->allocateRolesAndModifiers(
                $participants->pluck('id')->all(),
                $validated,
                $botParticipantIds
            );

            $assignedBase = $allocated['base_roles'];
            $assignedModifier = $allocated['special_roles'];

            if ($allocated['lovers_pair'] !== null) {
                UndercoverLover::query()->create([
                    'game_id' => $lockedGame->id,
                    'first_participant_id' => $allocated['lovers_pair'][0],
                    'second_participant_id' => $allocated['lovers_pair'][1],
                    'status' => 'active',
                ]);
            }

            // Persist Role Assignments
            foreach ($participants as $p) {
                $baseRole = $assignedBase[$p->id];
                $specialRole = $assignedModifier[$p->id] ?? null;

                $word = match ($baseRole) {
                    'civilian' => $lockedGame->civilian_word_snapshot,
                    'undercover' => $lockedGame->undercover_word_snapshot,
                    default => null,
                };

                UndercoverRoleAssignment::query()->create([
                    'game_id' => $lockedGame->id,
                    'game_participant_id' => $p->id,
                    'base_role' => $baseRole,
                    'special_role' => $specialRole,
                    'assigned_word' => $word,
                    'original_assignment' => [
                        'base_role' => $baseRole,
                        'special_role' => $specialRole,
                        'base_faction' => $baseRole === 'civilian' ? 'good' : 'evil',
                    ],
                ]);
            }

            $now = now();
            $lockedRoom->update([
                'status' => 'active',
                'last_activity_at' => $now,
            ]);

            $lockedGame->update([
                'status' => 'active',
                'current_phase' => 'secret_card_reveal',
                'started_at' => $now,
            ]);

            $this->games->logEvent([
                'room_id' => $lockedRoom->id,
                'game_id' => $lockedGame->id,
                'event_type' => 'game_started',
                'visibility' => 'host_only',
                'metadata' => [
                    'total_players' => $participants->count(),
                    'phase' => 'secret_card_reveal',
                ],
                'created_at' => $now,
            ]);

            return $lockedGame->fresh(['participants.roleAssignment', 'lovers']);
        });
    }

    /**
     * Pure allocation engine for Base Roles and Special Modifiers (tested exhaustively).
     * When $botParticipantIds is non-empty, enforces strict humans > bots (max floor((n-1)/2) bots)
     * on every special base role (undercover, mr_white) and every special modifier.
     *
     * @param array<int, int> $participantIds
     * @param array<string, mixed> $validated
     * @param array<int, int> $botParticipantIds
     * @return array{
     *     base_roles: array<int, string>,
     *     special_roles: array<int, string>,
     *     lovers_pair: array{0: int, 1: int}|null
     * }
     */
    public function allocateRolesAndModifiers(array $participantIds, array $validated, array $botParticipantIds = []): array
    {
        $botLookup = array_flip(array_map('intval', $botParticipantIds));
        $humanIds = array_values(array_filter($participantIds, fn (int $pid) => !isset($botLookup[$pid])));
        $botIds = array_values(array_filter($participantIds, fn (int $pid) => isset($botLookup[$pid])));

        $maxBotsFor = fn (string $roleKey, int $qty): int => $roleKey === 'civilian'
            ? $qty
            : max(0, (int) floor(($qty - 1) / 2));

        // 1. Base Role Allocation enforcing humans > bots for undercover & mr_white
        $assignedBase = [];
        if (empty($botIds)) {
            $basePool = array_merge(
                array_fill(0, $validated['base_roles']['civilian'], 'civilian'),
                array_fill(0, $validated['base_roles']['undercover'], 'undercover'),
                array_fill(0, $validated['base_roles']['mr_white'], 'mr_white')
            );
            $shuffledIds = $this->secureShuffle($participantIds);
            $shuffledRoles = $this->secureShuffle($basePool);
            foreach ($shuffledIds as $idx => $pid) {
                $assignedBase[$pid] = $shuffledRoles[$idx];
            }
        } else {
            $ucQty = (int) $validated['base_roles']['undercover'];
            $mwQty = (int) $validated['base_roles']['mr_white'];
            $civQty = (int) $validated['base_roles']['civilian'];

            $ucMaxBots = $maxBotsFor('undercover', $ucQty);
            $mwMaxBots = $maxBotsFor('mr_white', $mwQty);
            $ucMinHumans = $ucQty - $ucMaxBots;
            $mwMinHumans = $mwQty - $mwMaxBots;

            // Also verify enough humans for modifiers (each modifier has humans > bots)
            $modMinHumans = 0;
            foreach (['joy_fool', 'mr_meme', 'revenger', 'ghost'] as $mk) {
                $mq = (int) ($validated['modifiers'][$mk] ?? 0);
                if ($mq > 0) {
                    $modMinHumans += $mq - $maxBotsFor($mk, $mq);
                }
            }
            if (!empty($validated['modifiers']['lovers_enabled'])) {
                $modMinHumans += 2; // 2 slots => floor(1/2) = 0 bots
            }

            $minRequiredHumans = max($ucMinHumans + $mwMinHumans, $modMinHumans);
            if (count($humanIds) < $minRequiredHumans) {
                throw ValidationException::withMessages([
                    'players' => [
                        "Minimal {$minRequiredHumans} pemain manusia diperlukan untuk konfigurasi role/modifier spesial saat ini (tersedia " . count($humanIds) . ' manusia).',
                    ],
                ]);
            }

            $shuffledHumans = $this->secureShuffle($humanIds);
            $mandatoryHumanBaseRoles = $this->secureShuffle(array_merge(
                array_fill(0, $ucMinHumans, 'undercover'),
                array_fill(0, $mwMinHumans, 'mr_white')
            ));

            $hIdx = 0;
            foreach ($mandatoryHumanBaseRoles as $roleKey) {
                $assignedBase[$shuffledHumans[$hIdx]] = $roleKey;
                $hIdx++;
            }

            $remainingPool = $this->secureShuffle(array_merge(
                array_fill(0, $civQty, 'civilian'),
                array_fill(0, $ucMaxBots, 'undercover'),
                array_fill(0, $mwMaxBots, 'mr_white')
            ));
            $remainingPlayers = $this->secureShuffle(array_merge(array_slice($shuffledHumans, $hIdx), $botIds));

            foreach ($remainingPlayers as $idx => $pid) {
                $assignedBase[$pid] = $remainingPool[$idx];
            }
        }

        // Strict narrowest-eligibility order:
        // 1. Joy Fool (civilian only) -> 2. Mr. Meme (civilian|undercover) -> 3. Lovers (any 2) -> 4. Revenger -> 5. Ghost
        $assignedModifier = [];

        $pickEligible = function (int $qty, callable $predicate, string $modifierKey) use ($participantIds, &$assignedModifier, $botLookup, $maxBotsFor): array {
            if ($qty <= 0) {
                return [];
            }

            $eligibleHumans = [];
            $eligibleBots = [];
            foreach ($participantIds as $pid) {
                if (!isset($assignedModifier[$pid]) && $predicate($pid)) {
                    if (isset($botLookup[$pid])) {
                        $eligibleBots[] = $pid;
                    } else {
                        $eligibleHumans[] = $pid;
                    }
                }
            }

            if (empty($botLookup)) {
                $eligible = array_merge($eligibleHumans, $eligibleBots);
                if (count($eligible) < $qty) {
                    throw new RuntimeException('Insufficient eligible participants for special modifier allocation.');
                }

                return array_slice($this->secureShuffle($eligible), 0, $qty);
            }

            $maxBots = $maxBotsFor($modifierKey, $qty);
            $minHumans = $qty - $maxBots;
            if (count($eligibleHumans) < $minHumans || (count($eligibleHumans) + count($eligibleBots)) < $qty) {
                throw ValidationException::withMessages([
                    'players' => [
                        "Pemain manusia tidak mencukupi untuk modifier spesial ({$modifierKey}) dengan aturan manusia > bot.",
                    ],
                ]);
            }

            $shuffledH = $this->secureShuffle($eligibleHumans);
            $picked = array_slice($shuffledH, 0, $minHumans);
            $needMore = $qty - count($picked);

            if ($needMore > 0) {
                $extraPool = $this->secureShuffle(array_merge(
                    array_slice($shuffledH, $minHumans),
                    array_slice($this->secureShuffle($eligibleBots), 0, $maxBots)
                ));
                $picked = array_merge($picked, array_slice($extraPool, 0, $needMore));
            }

            return $picked;
        };

        foreach ($pickEligible($validated['modifiers']['joy_fool'], fn (int $pid) => $assignedBase[$pid] === 'civilian', 'joy_fool') as $pid) {
            $assignedModifier[$pid] = 'joy_fool';
        }

        foreach ($pickEligible($validated['modifiers']['mr_meme'], fn (int $pid) => in_array($assignedBase[$pid], ['civilian', 'undercover'], true), 'mr_meme') as $pid) {
            $assignedModifier[$pid] = 'mr_meme';
        }

        $loversPair = null;
        if ($validated['modifiers']['lovers_enabled']) {
            $picked = $pickEligible(2, fn () => true, 'lovers');
            foreach ($picked as $pid) {
                $assignedModifier[$pid] = 'lovers';
            }
            $loversPair = [$picked[0], $picked[1]];
        }

        foreach ($pickEligible($validated['modifiers']['revenger'], fn () => true, 'revenger') as $pid) {
            $assignedModifier[$pid] = 'revenger';
        }

        foreach ($pickEligible($validated['modifiers']['ghost'], fn () => true, 'ghost') as $pid) {
            $assignedModifier[$pid] = 'ghost';
        }

        return [
            'base_roles' => $assignedBase,
            'special_roles' => $assignedModifier,
            'lovers_pair' => $loversPair,
        ];
    }
}
