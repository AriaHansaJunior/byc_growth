<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverAction;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRound;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RoundProgressionService
{
    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected GameInitializationService $gameInitService,
        protected UndercoverLobbyService $lobbyService,
        protected UndercoverGameRepository $games,
        protected VotingResolutionService $votingService,
        protected EliminationCascadeService $eliminationService,
        protected VictoryAndGuessingService $victoryService,
        protected ScoringAndLeaderboardService $scoringService
    ) {
    }

    /**
     * Generate randomized speaking order using cryptographically secure Fisher-Yates.
     * In Round 1, Mr. White is never placed at position #1.
     *
     * @param Collection<int, UndercoverGameParticipant> $eligibleParticipants
     * @return array<int, int>
     */
    public function generateSpeakingOrder(Collection $eligibleParticipants, int $roundNumber): array
    {
        $items = $eligibleParticipants->all();
        $shuffled = $this->gameInitService->secureShuffle($items);

        if ($roundNumber === 1 && count($shuffled) > 1) {
            $firstRole = $shuffled[0]->roleAssignment?->base_role;
            if ($firstRole === 'mr_white') {
                $nonWhiteIndices = [];
                foreach ($shuffled as $idx => $participant) {
                    if ($idx > 0 && $participant->roleAssignment?->base_role !== 'mr_white') {
                        $nonWhiteIndices[] = $idx;
                    }
                }

                if ($nonWhiteIndices !== []) {
                    $swapIdx = $nonWhiteIndices[random_int(0, count($nonWhiteIndices) - 1)];
                    $temp = $shuffled[0];
                    $shuffled[0] = $shuffled[$swapIdx];
                    $shuffled[$swapIdx] = $temp;
                }
            }
        }

        return array_map(fn (UndercoverGameParticipant $p) => $p->id, $shuffled);
    }

    public function startRound(User $host, UndercoverRoom $room): UndercoverRound
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): UndercoverRound {
            $lockedRoom = UndercoverRoom::query()
                ->where('id', $room->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedGame = UndercoverGame::query()
                ->where('room_id', $lockedRoom->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame || $lockedGame->status !== 'active') {
                throw ValidationException::withMessages([
                    'game' => ['Game tidak berada dalam status aktif.'],
                ]);
            }

            if (UndercoverRound::query()->where('game_id', $lockedGame->id)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages([
                    'round' => ['Masih ada Round aktif pada Game ini.'],
                ]);
            }

            $nextRoundNumber = (int) $lockedGame->current_round_number + 1;

            if ($nextRoundNumber === 1) {
                if ($lockedGame->current_phase !== 'role_reveal_completed') {
                    throw ValidationException::withMessages([
                        'phase' => ['Seluruh pemain harus mengonfirmasi kartu rahasia sebelum Round 1 dimulai.'],
                    ]);
                }

                $unconfirmed = UndercoverGameParticipant::query()
                    ->where('game_id', $lockedGame->id)
                    ->whereNull('card_confirmed_at')
                    ->exists();

                if ($unconfirmed) {
                    throw ValidationException::withMessages([
                        'phase' => ['Masih ada pemain yang belum mengonfirmasi pembacaan kartu.'],
                    ]);
                }
            } elseif ($lockedGame->current_phase !== 'ready_for_next_round') {
                throw ValidationException::withMessages([
                    'phase' => ['Game belum siap untuk memulai Round berikutnya.'],
                ]);
            }

            $eligibleParticipants = UndercoverGameParticipant::query()
                ->with('roleAssignment')
                ->where('game_id', $lockedGame->id)
                ->where('participation_status', 'alive')
                ->orderBy('id')
                ->get();

            if ($eligibleParticipants->isEmpty()) {
                throw ValidationException::withMessages([
                    'players' => ['Tidak ada peserta hidup yang dapat memberikan clue.'],
                ]);
            }

            $speakingOrder = $this->generateSpeakingOrder($eligibleParticipants, $nextRoundNumber);
            $now = now();

            $round = UndercoverRound::query()->create([
                'game_id' => $lockedGame->id,
                'round_number' => $nextRoundNumber,
                'status' => 'active',
                'current_phase' => 'round_clue',
                'speaking_order' => $speakingOrder,
                'current_speaker_id' => $speakingOrder[0],
                'voting_attempt' => 1,
                'started_at' => $now,
            ]);

            $lockedGame->update([
                'current_round_number' => $nextRoundNumber,
                'current_phase' => 'round_clue',
            ]);

            $this->games->logEvent([
                'room_id' => $lockedRoom->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'event_type' => 'round_started',
                'visibility' => 'public',
                'metadata' => ['round_number' => $nextRoundNumber],
                'created_at' => $now,
            ]);

            return $round->fresh();
        });
    }

    public function completeCurrentTurn(User $host, UndercoverRoom $room, ?int $expectedSpeakerId = null): UndercoverRound
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room, $expectedSpeakerId): UndercoverRound {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->firstOrFail();

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$round || $round->current_phase !== 'round_clue') {
                throw ValidationException::withMessages([
                    'round' => ['Clue Phase tidak sedang aktif.'],
                ]);
            }

            if ($expectedSpeakerId !== null && (int) $round->current_speaker_id !== $expectedSpeakerId) {
                $alreadyCompleted = UndercoverAction::query()
                    ->where('round_id', $round->id)
                    ->where('actor_participant_id', $expectedSpeakerId)
                    ->where('action_type', 'clue_turn_completed')
                    ->exists();

                if ($alreadyCompleted) {
                    return $round;
                }

                throw ValidationException::withMessages([
                    'speaker' => ['Pembicara saat ini tidak sesuai dengan urutan giliran.'],
                ]);
            }

            if ($round->current_speaker_id === null) {
                throw ValidationException::withMessages([
                    'speaker' => ['Seluruh giliran clue pada Round ini sudah selesai.'],
                ]);
            }

            $currentSpeakerId = (int) $round->current_speaker_id;
            $order = array_values(array_map('intval', $round->speaking_order ?? []));
            $idx = array_search($currentSpeakerId, $order, true);

            if ($idx === false) {
                throw ValidationException::withMessages([
                    'speaker' => ['Pembicara saat ini tidak ditemukan dalam speaking order.'],
                ]);
            }

            $alreadyDone = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('actor_participant_id', $currentSpeakerId)
                ->where('action_type', 'clue_turn_completed')
                ->exists();

            $now = now();
            if (!$alreadyDone) {
                UndercoverAction::query()->create([
                    'game_id' => $lockedGame->id,
                    'round_id' => $round->id,
                    'actor_participant_id' => $currentSpeakerId,
                    'action_type' => 'clue_turn_completed',
                    'status' => 'resolved',
                    'resolved_at' => $now,
                ]);
            }

            $nextSpeakerId = $order[$idx + 1] ?? null;
            $round->update(['current_speaker_id' => $nextSpeakerId]);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'actor_participant_id' => $currentSpeakerId,
                'event_type' => 'clue_turn_completed',
                'visibility' => 'public',
                'metadata' => ['round_number' => $round->round_number],
                'created_at' => $now,
            ]);

            return $round->fresh();
        });
    }

    public function endCluePhase(User $host, UndercoverRoom $room): UndercoverRound
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): UndercoverRound {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->firstOrFail();

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$round || $round->current_phase !== 'round_clue') {
                throw ValidationException::withMessages([
                    'phase' => ['Clue Phase tidak sedang berlangsung.'],
                ]);
            }

            if ($round->current_speaker_id !== null) {
                throw ValidationException::withMessages([
                    'phase' => ['Tidak dapat mengakhiri Clue Phase sebelum seluruh giliran selesai.'],
                ]);
            }

            $now = now();
            $round->update(['current_phase' => 'clue_completed']);
            $lockedGame->update(['current_phase' => 'clue_completed']);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'event_type' => 'clue_phase_ended',
                'visibility' => 'public',
                'metadata' => ['round_number' => $round->round_number],
                'created_at' => $now,
            ]);

            return $round->fresh();
        });
    }

    public function startDiscussion(User $host, UndercoverRoom $room): UndercoverRound
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): UndercoverRound {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->firstOrFail();

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$round || $round->current_phase !== 'clue_completed') {
                throw ValidationException::withMessages([
                    'phase' => ['Discussion Phase hanya dapat dimulai setelah Clue Phase selesai.'],
                ]);
            }

            $now = now();
            $round->update(['current_phase' => 'discussion']);
            $lockedGame->update(['current_phase' => 'discussion']);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'event_type' => 'discussion_started',
                'visibility' => 'public',
                'metadata' => ['round_number' => $round->round_number],
                'created_at' => $now,
            ]);

            return $round->fresh();
        });
    }

    public function endDiscussion(User $host, UndercoverRoom $room): UndercoverRound
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): UndercoverRound {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->firstOrFail();

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$round || $round->current_phase !== 'discussion') {
                throw ValidationException::withMessages([
                    'phase' => ['Discussion Phase tidak sedang berlangsung.'],
                ]);
            }

            $now = now();
            $round->update(['current_phase' => 'ready_for_voting']);
            $lockedGame->update(['current_phase' => 'ready_for_voting']);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'event_type' => 'discussion_ended',
                'visibility' => 'public',
                'metadata' => ['round_number' => $round->round_number],
                'created_at' => $now,
            ]);

            return $round->fresh();
        });
    }

    /**
     * Public-safe Player Game State payload (zero secret roles, zero other modifiers, zero words).
     *
     * @return array<string, mixed>
     */
    public function buildPlayerGameStatePayload(string $roomCode, ?string $rawToken): array
    {
        $auth = $this->lobbyService->authenticatePlayer($roomCode, $rawToken);
        $room = $auth['room'];
        $player = $auth['player'];
        $game = $auth['game'];

        if (!$game || !in_array($game->status, ['active', 'completed'], true)) {
            throw new HttpException(403, 'Game belum dimulai oleh Host.');
        }

        $myParticipant = UndercoverGameParticipant::query()
            ->with('roleAssignment')
            ->where('game_id', $game->id)
            ->where('room_player_id', $player->id)
            ->first();

        if (!$myParticipant) {
            throw new HttpException(403, 'Peserta tidak terdaftar pada Game ini.');
        }

        $this->votingService->finalizeIfDeadlineExpired($room);
        $this->eliminationService->processRevengerTimeoutIfExpired($room);
        $this->victoryService->processMrWhiteTimeoutIfExpired($room);
        $game = $game->fresh();

        $round = UndercoverRound::query()
            ->where('game_id', $game->id)
            ->orderByDesc('round_number')
            ->first();

        $roundPayload = null;
        if ($round && $round->status === 'active') {
            $participantsById = UndercoverGameParticipant::query()
                ->where('game_id', $game->id)
                ->get()
                ->keyBy('id');

            $completedIds = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'clue_turn_completed')
                ->pluck('actor_participant_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $order = array_values(array_map('intval', $round->speaking_order ?? []));
            $speakingOrderList = [];
            foreach ($order as $pid) {
                $p = $participantsById->get($pid);
                if (!$p) {
                    continue;
                }
                $status = in_array($pid, $completedIds, true)
                    ? 'completed'
                    : ((int) $round->current_speaker_id === $pid ? 'current' : 'pending');

                $speakingOrderList[] = [
                    'participant_id' => $pid,
                    'nickname' => $p->nickname_snapshot,
                    'status' => $status,
                    'is_me' => $pid === $myParticipant->id,
                ];
            }

            $currentSpeaker = $round->current_speaker_id ? $participantsById->get($round->current_speaker_id) : null;
            $isMyTurn = $round->current_speaker_id !== null && (int) $round->current_speaker_id === (int) $myParticipant->id;
            $isMrMeme = $myParticipant->roleAssignment?->special_role === 'mr_meme';

            $roundPayload = [
                'round_number' => $round->round_number,
                'current_phase' => $round->current_phase,
                'current_speaker_id' => $round->current_speaker_id,
                'current_speaker_nickname' => $currentSpeaker?->nickname_snapshot,
                'is_my_turn' => $isMyTurn,
                'my_mr_meme_instruction' => $isMyTurn && $round->current_phase === 'round_clue' && $isMrMeme,
                'speaking_order' => $speakingOrderList,
            ];
        }

        return [
            'room_code' => $room->room_code,
            'game_number' => $game->game_number,
            'game_status' => $game->status,
            'current_phase' => $game->current_phase,
            'round_number' => $game->current_round_number,
            'my_nickname' => $myParticipant->nickname_snapshot,
            'my_participation_status' => $myParticipant->participation_status,
            'my_is_ghost_voter' => (bool) $myParticipant->is_ghost_voter,
            'my_can_speak_in_discussion' => $myParticipant->participation_status === 'alive'
                || ($myParticipant->participation_status === 'eliminated' && (bool) $myParticipant->is_ghost_voter),
            'round' => $roundPayload,
            'voting' => $this->votingService->buildPlayerVotingPayload($game, $myParticipant),
            'elimination' => $this->eliminationService->buildPlayerEliminationPayload($game, $myParticipant),
            'victory' => $this->victoryService->buildPlayerVictoryAndGuessingPayload($game, $myParticipant),
            'scoring' => $this->scoringService->buildPlayerScoringPayload($room, $game, $myParticipant),
            'poll_interval_seconds' => $this->lobbyService->memberLobbyPollSeconds(),
        ];
    }

    /**
     * Host-only Round & History inspection payload.
     *
     * @return array<string, mixed>|null
     */
    public function buildHostRoundPayload(UndercoverRoom $room): ?array
    {
        $game = $room->games()->orderByDesc('game_number')->first();
        if (!$game || $game->status === 'setup') {
            return null;
        }

        $participantsById = UndercoverGameParticipant::query()
            ->with('roleAssignment')
            ->where('game_id', $game->id)
            ->get()
            ->keyBy('id');

        $rounds = UndercoverRound::query()
            ->where('game_id', $game->id)
            ->orderBy('round_number')
            ->get();

        $formatRound = function (UndercoverRound $r) use ($participantsById): array {
            $completedIds = UndercoverAction::query()
                ->where('round_id', $r->id)
                ->where('action_type', 'clue_turn_completed')
                ->pluck('actor_participant_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $order = [];
            foreach (array_values(array_map('intval', $r->speaking_order ?? [])) as $pid) {
                $p = $participantsById->get($pid);
                if (!$p) {
                    continue;
                }
                $order[] = [
                    'participant_id' => $pid,
                    'nickname' => $p->nickname_snapshot,
                    'is_mr_meme' => $p->roleAssignment?->special_role === 'mr_meme',
                    'status' => in_array($pid, $completedIds, true)
                        ? 'completed'
                        : ((int) $r->current_speaker_id === $pid ? 'current' : 'pending'),
                ];
            }

            $currentSpeaker = $r->current_speaker_id ? $participantsById->get($r->current_speaker_id) : null;

            return [
                'id' => $r->id,
                'round_number' => $r->round_number,
                'status' => $r->status,
                'current_phase' => $r->current_phase,
                'current_speaker_id' => $r->current_speaker_id,
                'current_speaker_nickname' => $currentSpeaker?->nickname_snapshot,
                'completed_turns' => count($completedIds),
                'total_turns' => count($order),
                'speaking_order' => $order,
            ];
        };

        $activeRound = $rounds->firstWhere('status', 'active');

        return [
            'current_phase' => $game->current_phase,
            'current_round_number' => $game->current_round_number,
            'active_round' => $activeRound ? $formatRound($activeRound) : null,
            'history' => $rounds->map($formatRound)->values()->all(),
        ];
    }
}
