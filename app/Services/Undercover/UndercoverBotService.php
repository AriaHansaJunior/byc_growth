<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverAction;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverGameRoleConfig;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomPlayer;
use App\Models\Undercover\UndercoverRound;
use App\Models\Undercover\UndercoverVote;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UndercoverBotService
{
    public const BOT_VOTE_DELAY_SECONDS = 3;
    public const MAX_BOTS_PER_REQUEST = 15;

    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected UndercoverLobbyService $lobbyService,
        protected UndercoverGameRepository $games
    ) {
    }

    /**
     * Strict human > bot cap for special roles & modifiers:
     * - civilian: unlimited bots
     * - undercover / mr_white / special modifiers with n slots: max floor((n - 1) / 2) bots
     *   (1-2 slots => 0 bots, 3-4 slots => max 1 bot, 5-6 slots => max 2 bots)
     */
    public function maxBotsAllowedForRole(string $roleKey, int $slotCount): int
    {
        if ($slotCount <= 0) {
            return 0;
        }

        if ($roleKey === 'civilian') {
            return $slotCount;
        }

        return max(0, (int) floor(($slotCount - 1) / 2));
    }

    /**
     * Add $count bot players to a waiting Undercover room (Game in setup).
     * Automatically expands total_players and civilian count if bots exceed remaining slots.
     *
     * @return array{room: UndercoverRoom, game: UndercoverGame, added_count: int, expanded_by: int}
     */
    public function addBots(User $host, UndercoverRoom $room, int $count = 1): array
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        if ($count < 1 || $count > self::MAX_BOTS_PER_REQUEST) {
            throw ValidationException::withMessages([
                'bot_count' => ['Jumlah bot harus antara 1 sampai ' . self::MAX_BOTS_PER_REQUEST . '.'],
            ]);
        }

        return DB::transaction(function () use ($room, $count): array {
            $lockedRoom = UndercoverRoom::query()
                ->where('id', $room->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedGame = UndercoverGame::query()
                ->where('room_id', $lockedRoom->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame || $lockedGame->status !== 'setup' || $lockedRoom->status !== 'waiting') {
                throw ValidationException::withMessages([
                    'room' => ['Bot hanya dapat ditambahkan saat Room berada pada status waiting / setup.'],
                ]);
            }

            $allRoomPlayers = UndercoverRoomPlayer::query()
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->get();

            $activeCount = $allRoomPlayers->where('participation_status', 'active')->count();
            $newTotal = $activeCount + $count;
            $expandedBy = 0;

            if ($newTotal > (int) $lockedGame->total_players) {
                $expandedBy = $newTotal - (int) $lockedGame->total_players;
                $lockedGame->total_players = $newTotal;
                $lockedGame->save();

                $civilianConfig = UndercoverGameRoleConfig::query()
                    ->where('game_id', $lockedGame->id)
                    ->where('configuration_type', 'base_role')
                    ->where('role_key', 'civilian')
                    ->lockForUpdate()
                    ->first();

                if ($civilianConfig) {
                    $civilianConfig->quantity = ((int) $civilianConfig->quantity) + $expandedBy;
                    $civilianConfig->save();
                } else {
                    UndercoverGameRoleConfig::query()->create([
                        'game_id' => $lockedGame->id,
                        'configuration_type' => 'base_role',
                        'role_key' => 'civilian',
                        'quantity' => $expandedBy,
                    ]);
                }
            }

            $takenLower = $allRoomPlayers
                ->where('participation_status', 'active')
                ->pluck('nickname')
                ->map(fn ($n) => mb_strtolower((string) $n, 'UTF-8'))
                ->all();

            $now = now();
            $botNumber = 1;
            $createdNicknames = [];

            for ($i = 0; $i < $count; $i++) {
                while (in_array(mb_strtolower("Bot {$botNumber}", 'UTF-8'), $takenLower, true)) {
                    $botNumber++;
                }
                $nickname = "Bot {$botNumber}";
                $takenLower[] = mb_strtolower($nickname, 'UTF-8');
                $botNumber++;

                $rawToken = $this->lobbyService->generateRawToken();
                UndercoverRoomPlayer::query()->create([
                    'room_id' => $lockedRoom->id,
                    'user_id' => null,
                    'nickname' => $nickname,
                    'is_bot' => true,
                    'device_token_hash' => $this->lobbyService->hashToken($rawToken),
                    'participation_status' => 'active',
                    'joined_at' => $now,
                    'last_activity_at' => $now,
                ]);
                $createdNicknames[] = $nickname;
            }

            $lockedRoom->update(['last_activity_at' => $now]);

            $this->games->logEvent([
                'room_id' => $lockedRoom->id,
                'game_id' => $lockedGame->id,
                'event_type' => 'bots_added',
                'visibility' => 'host_only',
                'metadata' => [
                    'added_count' => $count,
                    'expanded_by' => $expandedBy,
                    'nicknames' => $createdNicknames,
                ],
                'created_at' => $now,
            ]);

            return [
                'room' => $lockedRoom->fresh(),
                'game' => $lockedGame->fresh(['roleConfigs']),
                'added_count' => $count,
                'expanded_by' => $expandedBy,
            ];
        });
    }

    /**
     * Cast fair random votes for eligible living Bot participants during active voting/revote.
     * Bots NEVER inspect other players' secret roles or words.
     */
    public function processPendingBotVotes(
        UndercoverRoom $room,
        UndercoverGame $game,
        UndercoverRound $round,
        UndercoverAction $activeAction
    ): void {
        if (!in_array($game->current_phase, ['voting', 'revote'], true)) {
            return;
        }

        $attempt = (int) ($activeAction->metadata['attempt_number'] ?? $round->voting_attempt);
        $eligibleVoterIds = array_map('intval', $activeAction->metadata['eligible_voter_ids'] ?? []);
        $candidateIds = array_map('intval', $activeAction->metadata['candidate_ids'] ?? []);

        if (empty($eligibleVoterIds) || empty($candidateIds)) {
            return;
        }

        // Respect realistic short delay before bots vote (unless deadline is almost up)
        $elapsed = $activeAction->created_at ? $activeAction->created_at->diffInSeconds(now()) : self::BOT_VOTE_DELAY_SECONDS;
        $remaining = $activeAction->deadline_at ? max(0, (int) now()->diffInSeconds($activeAction->deadline_at, false)) : 0;
        if ($elapsed < self::BOT_VOTE_DELAY_SECONDS && $remaining > 5) {
            return;
        }

        $botParticipants = UndercoverGameParticipant::query()
            ->where('game_id', $game->id)
            ->whereIn('id', $eligibleVoterIds)
            ->whereHas('roomPlayer', fn ($q) => $q->where('is_bot', true))
            ->get();

        if ($botParticipants->isEmpty()) {
            return;
        }

        $alreadyVotedIds = UndercoverVote::query()
            ->where('round_id', $round->id)
            ->where('attempt_number', $attempt)
            ->whereIn('voter_participant_id', $botParticipants->pluck('id')->all())
            ->pluck('voter_participant_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $pendingBots = $botParticipants->filter(fn (UndercoverGameParticipant $p) => !in_array((int) $p->id, $alreadyVotedIds, true));
        if ($pendingBots->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($room, $game, $round, $attempt, $candidateIds, $pendingBots): void {
            $now = now();
            foreach ($pendingBots as $bot) {
                $exists = UndercoverVote::query()
                    ->where('round_id', $round->id)
                    ->where('attempt_number', $attempt)
                    ->where('voter_participant_id', $bot->id)
                    ->exists();
                if ($exists) {
                    continue;
                }

                // Random valid candidate excluding self (never reads any secret role/word)
                $validTargets = array_values(array_filter($candidateIds, fn (int $cid) => $cid !== (int) $bot->id));
                if (empty($validTargets)) {
                    continue;
                }

                $targetId = $validTargets[random_int(0, count($validTargets) - 1)];

                UndercoverVote::query()->create([
                    'game_id' => $game->id,
                    'round_id' => $round->id,
                    'attempt_number' => $attempt,
                    'voter_participant_id' => $bot->id,
                    'target_participant_id' => $targetId,
                    'submitted_at' => $now,
                ]);

                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $game->id,
                    'round_id' => $round->id,
                    'actor_participant_id' => $bot->id,
                    'event_type' => 'vote_submitted',
                    'visibility' => 'host_only',
                    'metadata' => ['attempt_number' => $attempt, 'is_bot' => true],
                    'created_at' => $now,
                ]);
            }
        });
    }
}
