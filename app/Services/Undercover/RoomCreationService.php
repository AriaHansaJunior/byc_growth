<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameRoleConfig;
use App\Models\Undercover\UndercoverRoom;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use App\Repositories\Undercover\UndercoverRoomRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RoomCreationService
{
    public function __construct(
        protected UndercoverRoomRepository $rooms,
        protected UndercoverGameRepository $games,
        protected RoleConfigurationService $roleConfigService,
        protected WordPairSelectionService $wordPairSelection
    ) {
    }

    /**
     * Create an Undercover Room and its initial Game #1 configuration + Word Pair snapshot atomically.
     *
     * @return array{room: UndercoverRoom, game: UndercoverGame, word_selection: array<string, mixed>}
     */
    public function createRoomWithInitialGame(User $host, array $input): array
    {
        $normalizedConfig = $this->roleConfigService->validateAndNormalize($input);
        $selectionMode = (string) ($input['word_selection_mode'] ?? 'manual');

        if (!in_array($selectionMode, ['manual', 'random'], true)) {
            throw ValidationException::withMessages([
                'word_selection_mode' => 'Metode pemilihan pasangan kata harus manual atau random.',
            ]);
        }

        return DB::transaction(function () use ($host, $input, $normalizedConfig, $selectionMode): array {
            $room = $this->rooms->createRoom([
                'created_by_user_id' => $host->id,
                'room_code' => $this->generateUniqueRoomCode(),
                'status' => 'waiting',
                'last_activity_at' => now(),
            ]);

            if ($selectionMode === 'manual') {
                $wordSelection = $this->wordPairSelection->selectManual((int) ($input['word_pair_id'] ?? 0));
            } else {
                $category = isset($input['word_category']) && $input['word_category'] !== '' ? (string) $input['word_category'] : null;
                $difficulty = isset($input['word_difficulty']) && $input['word_difficulty'] !== '' ? (string) $input['word_difficulty'] : null;
                $previewedId = isset($input['previewed_word_pair_id']) && $input['previewed_word_pair_id'] !== '' ? (int) $input['previewed_word_pair_id'] : null;

                if ($previewedId !== null) {
                    $previewedSelection = $this->wordPairSelection->selectManual($previewedId);
                    $pair = $previewedSelection['word_pair'];

                    if ($category !== null && $pair->category !== $category) {
                        throw ValidationException::withMessages([
                            'word_pair_id' => 'Pasangan kata preview tidak sesuai dengan filter kategori yang dipilih.',
                        ]);
                    }

                    if ($difficulty !== null && $pair->difficulty !== $difficulty) {
                        throw ValidationException::withMessages([
                            'word_pair_id' => 'Pasangan kata preview tidak sesuai dengan filter difficulty yang dipilih.',
                        ]);
                    }

                    $wordSelection = [
                        'word_pair' => $pair,
                        'selection_mode' => 'random',
                        'pool_exhausted' => false,
                        'notice' => null,
                        'snapshot' => $this->wordPairSelection->buildSnapshotPayload($pair, 'random'),
                    ];
                } else {
                    $wordSelection = $this->wordPairSelection->selectRandom($room->id, $category, $difficulty);
                }
            }

            $snapshot = $wordSelection['snapshot'];
            $clueTurnSeconds = max(10, min(120, (int) ($input['clue_turn_seconds'] ?? config('undercover.clue_turn_duration_seconds', 30))));
            $discussionSeconds = max(15, min(300, (int) ($input['discussion_seconds'] ?? config('undercover.discussion_duration_seconds', 60))));
            $votingSeconds = max(15, min(120, (int) ($input['voting_seconds'] ?? config('undercover.voting_duration_seconds', 60))));

            $game = $this->games->createGame(array_merge([
                'room_id' => $room->id,
                'game_number' => 1,
                'status' => 'setup',
                'total_players' => $normalizedConfig['total_players'],
                'configuration_snapshot' => [
                    'base_roles' => $normalizedConfig['base_roles'],
                    'modifiers' => $normalizedConfig['modifiers'],
                    'total_modifier_slots' => $normalizedConfig['total_modifier_slots'],
                    'timers' => [
                        'clue_turn_seconds' => $clueTurnSeconds,
                        'discussion_seconds' => $discussionSeconds,
                        'voting_seconds' => $votingSeconds,
                    ],
                ],
                'current_round_number' => 0,
                'current_phase' => 'setup',
            ], $snapshot));

            foreach ($normalizedConfig['base_roles'] as $roleKey => $quantity) {
                UndercoverGameRoleConfig::query()->create([
                    'game_id' => $game->id,
                    'configuration_type' => 'base_role',
                    'role_key' => $roleKey,
                    'quantity' => $quantity,
                ]);
            }

            $modifierRows = [
                'joy_fool' => $normalizedConfig['modifiers']['joy_fool'],
                'revenger' => $normalizedConfig['modifiers']['revenger'],
                'lovers' => $normalizedConfig['modifiers']['lovers_enabled'] ? 1 : 0,
                'ghost' => $normalizedConfig['modifiers']['ghost'],
                'mr_meme' => $normalizedConfig['modifiers']['mr_meme'],
            ];

            foreach ($modifierRows as $roleKey => $quantity) {
                UndercoverGameRoleConfig::query()->create([
                    'game_id' => $game->id,
                    'configuration_type' => 'special_modifier',
                    'role_key' => $roleKey,
                    'quantity' => $quantity,
                ]);
            }

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $game->id,
                'event_type' => 'room_created',
                'visibility' => 'host_only',
                'metadata' => [
                    'room_code' => $room->room_code,
                    'total_players' => $normalizedConfig['total_players'],
                    'word_selection_mode' => $selectionMode,
                ],
                'created_at' => now(),
            ]);

            return [
                'room' => $room,
                'game' => $game,
                'word_selection' => $wordSelection,
            ];
        });
    }

    public function generateUniqueRoomCode(): string
    {
        for ($attempt = 0; $attempt < 25; $attempt++) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            if ($this->rooms->findByCode($code) === null) {
                return $code;
            }
        }

        throw new RuntimeException('Unable to generate a unique 6-digit Undercover room code.');
    }

    public function assertHostOwnsRoom(User $host, UndercoverRoom $room): void
    {
        if ((int) $room->created_by_user_id !== (int) $host->id) {
            abort(403, 'You do not have access to another Host\'s UNDERCOVER Room.');
        }
    }

    /**
     * Create the next consecutive Game in the same Room (preserving Room Code and Cumulative Leaderboard).
     */
    public function createRematchGame(User $host, UndercoverRoom $room): UndercoverGame
    {
        $this->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): UndercoverGame {
            $lockedRoom = UndercoverRoom::query()
                ->whereKey($room->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedRoom->status, ['closed', 'expired'], true)) {
                throw ValidationException::withMessages([
                    'room' => ['Closed or expired rooms cannot start a rematch.'],
                ]);
            }

            $latestGame = UndercoverGame::query()
                ->with('roleConfigs')
                ->where('room_id', $lockedRoom->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->firstOrFail();

            if ($latestGame->status === 'setup') {
                return $latestGame;
            }

            if ($latestGame->status !== 'completed') {
                throw ValidationException::withMessages([
                    'game' => ['Rematch is only available after the current game is completed.'],
                ]);
            }

            $wordSelection = $this->wordPairSelection->selectRandom($lockedRoom->id);
            $snapshot = $wordSelection['snapshot'];

            $configSnapshot = is_array($latestGame->configuration_snapshot) ? $latestGame->configuration_snapshot : [];
            unset($configSnapshot['phase_deadline_at'], $configSnapshot['phase_deadline_phase']);

            $nextNumber = ((int) $latestGame->game_number) + 1;
            $nextGame = $this->games->createGame(array_merge([
                'room_id' => $lockedRoom->id,
                'game_number' => $nextNumber,
                'status' => 'setup',
                'total_players' => $latestGame->total_players,
                'configuration_snapshot' => $configSnapshot,
                'current_round_number' => 0,
                'current_phase' => 'setup',
            ], $snapshot));

            foreach ($latestGame->roleConfigs as $cfg) {
                UndercoverGameRoleConfig::query()->create([
                    'game_id' => $nextGame->id,
                    'configuration_type' => $cfg->configuration_type,
                    'role_key' => $cfg->role_key,
                    'quantity' => $cfg->quantity,
                ]);
            }

            $lockedRoom->update([
                'status' => 'waiting',
                'last_activity_at' => now(),
            ]);

            $this->games->logEvent([
                'room_id' => $lockedRoom->id,
                'game_id' => $nextGame->id,
                'event_type' => 'rematch_created',
                'visibility' => 'host_only',
                'metadata' => ['game_number' => $nextNumber],
                'created_at' => now(),
            ]);

            return $nextGame;
        });
    }
}
