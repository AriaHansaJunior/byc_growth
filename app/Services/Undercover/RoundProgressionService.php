<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverAction;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverGameScoreAward;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRound;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Carbon;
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

    /**
     * @return array{clue_turn_seconds: int, discussion_seconds: int, voting_seconds: int}
     */
    public function getTimerConfig(UndercoverGame $game): array
    {
        $timers = is_array($game->configuration_snapshot['timers'] ?? null)
            ? $game->configuration_snapshot['timers']
            : [];

        return [
            'clue_turn_seconds' => max(10, min(120, (int) ($timers['clue_turn_seconds'] ?? config('undercover.clue_turn_duration_seconds', 30)))),
            'discussion_seconds' => max(15, min(300, (int) ($timers['discussion_seconds'] ?? config('undercover.discussion_duration_seconds', 60)))),
            'voting_seconds' => max(15, min(120, (int) ($timers['voting_seconds'] ?? config('undercover.voting_duration_seconds', 60)))),
        ];
    }

    protected function speakerDurationSeconds(UndercoverGame $game, ?int $speakerId): int
    {
        $timers = $this->getTimerConfig($game);
        if (!$speakerId) {
            return $timers['clue_turn_seconds'];
        }
        $speaker = UndercoverGameParticipant::query()->with('roomPlayer')->find($speakerId);
        if ($speaker && $speaker->roomPlayer && $speaker->roomPlayer->is_bot) {
            return 3;
        }

        return $timers['clue_turn_seconds'];
    }

    protected function setPhaseDeadline(UndercoverGame $game, string $phaseTag, ?int $seconds): void
    {
        $snap = is_array($game->configuration_snapshot) ? $game->configuration_snapshot : [];
        if ($seconds === null) {
            unset($snap['phase_deadline_at'], $snap['phase_deadline_phase']);
        } else {
            $snap['phase_deadline_at'] = now()->addSeconds(max(1, $seconds))->toIso8601String();
            $snap['phase_deadline_phase'] = $phaseTag;
        }
        $game->update(['configuration_snapshot' => $snap]);
    }

    public function getPhaseSecondsRemaining(UndercoverGame $game): ?int
    {
        $deadline = $game->configuration_snapshot['phase_deadline_at'] ?? null;
        if (!is_string($deadline) || $deadline === '') {
            return null;
        }
        try {
            return max(0, (int) now()->diffInSeconds(Carbon::parse($deadline), false));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Automatically advance Undercover phases when countdown timers expire or all players finish an action.
     * Safe and idempotent to call from both Host and Player polling endpoints.
     */
    public function syncAutoProgression(UndercoverRoom $room): void
    {
        $host = $room->creator;
        if (!$host) {
            return;
        }

        for ($step = 0; $step < 6; $step++) {
            $game = $room->games()->orderByDesc('game_number')->first();
            if (!$game || !in_array($game->status, ['active', 'completed'], true)) {
                return;
            }

            $phase = (string) $game->current_phase;
            $snap = is_array($game->configuration_snapshot) ? $game->configuration_snapshot : [];
            $deadlineAt = $snap['phase_deadline_at'] ?? null;
            $deadlinePhase = $snap['phase_deadline_phase'] ?? null;
            $isDeadlineExpired = false;
            if (is_string($deadlineAt) && $deadlineAt !== '') {
                try {
                    $isDeadlineExpired = now()->greaterThanOrEqualTo(Carbon::parse($deadlineAt));
                } catch (\Throwable) {
                    $isDeadlineExpired = false;
                }
            }

            try {
                if ($phase === 'role_reveal_completed') {
                    if ($deadlinePhase !== 'role_reveal_completed' || !$deadlineAt) {
                        $this->setPhaseDeadline($game, 'role_reveal_completed', (int) config('undercover.reveal_countdown_seconds', 10));
                        return;
                    }
                    if (!$isDeadlineExpired) {
                        return;
                    }
                    $this->startRound($host, $room);
                    continue;
                }

                if ($phase === 'round_clue') {
                    $round = UndercoverRound::query()->where('game_id', $game->id)->where('status', 'active')->first();
                    if (!$round) {
                        return;
                    }
                    if ($round->current_speaker_id === null) {
                        $this->endCluePhase($host, $room);
                        continue;
                    }
                    $tag = "round_clue:{$round->round_number}:{$round->current_speaker_id}";
                    if ($deadlinePhase !== $tag || !$deadlineAt) {
                        $this->setPhaseDeadline($game, $tag, $this->speakerDurationSeconds($game, (int) $round->current_speaker_id));
                        return;
                    }
                    if (!$isDeadlineExpired) {
                        return;
                    }
                    $this->completeCurrentTurn($host, $room, (int) $round->current_speaker_id);
                    continue;
                }

                if ($phase === 'clue_completed') {
                    $this->startDiscussion($host, $room);
                    continue;
                }

                if ($phase === 'discussion') {
                    $round = UndercoverRound::query()->where('game_id', $game->id)->where('status', 'active')->first();
                    $tag = 'discussion:' . ($round?->round_number ?? $game->current_round_number);
                    if ($deadlinePhase !== $tag || !$deadlineAt) {
                        $timers = $this->getTimerConfig($game);
                        $this->setPhaseDeadline($game, $tag, $timers['discussion_seconds']);
                        return;
                    }
                    if (!$isDeadlineExpired) {
                        return;
                    }
                    $this->endDiscussion($host, $room);
                    continue;
                }

                if ($phase === 'ready_for_voting') {
                    $timers = $this->getTimerConfig($game);
                    $this->votingService->startVoting($host, $room, $timers['voting_seconds']);
                    continue;
                }

                if (in_array($phase, ['voting', 'revote'], true)) {
                    $resolved = $this->votingService->finalizeIfDeadlineExpired($room);
                    if ($resolved !== null) {
                        continue;
                    }
                    return;
                }

                if ($phase === 'ready_for_elimination') {
                    $this->eliminationService->resolveVotingElimination($host, $room);
                    continue;
                }

                if ($phase === 'elimination_cascade') {
                    $this->eliminationService->processRevengerTimeoutIfExpired($room);
                    $fresh = $game->fresh();
                    if ($fresh && $fresh->current_phase !== $phase) {
                        continue;
                    }
                    return;
                }

                if ($phase === 'ready_for_victory_check') {
                    $this->victoryService->initializeGuessingOrEvaluateVictory($host, $room);
                    continue;
                }

                if ($phase === 'mr_white_guessing') {
                    $this->victoryService->processMrWhiteTimeoutIfExpired($room);
                    $fresh = $game->fresh();
                    if ($fresh && $fresh->current_phase !== $phase) {
                        continue;
                    }
                    return;
                }

                if ($phase === 'ready_for_next_round') {
                    $tag = "ready_for_next_round:{$game->current_round_number}";
                    if ($deadlinePhase !== $tag || !$deadlineAt) {
                        $this->setPhaseDeadline($game, $tag, (int) config('undercover.round_transition_seconds', 6));
                        return;
                    }
                    if (!$isDeadlineExpired) {
                        return;
                    }
                    $this->startRound($host, $room);
                    continue;
                }

                if ($phase === 'game_completed' && $game->status === 'completed' && $game->winning_result_id) {
                    $alreadyScored = UndercoverGameScoreAward::query()->where('game_id', $game->id)->exists();
                    if (!$alreadyScored) {
                        $this->scoringService->finalizeGameScoring($host, $room, $game);
                    }
                    return;
                }

                return;
            } catch (\Throwable) {
                return;
            }
        }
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
            $this->setPhaseDeadline(
                $lockedGame,
                "round_clue:{$nextRoundNumber}:{$speakingOrder[0]}",
                $this->speakerDurationSeconds($lockedGame, (int) $speakingOrder[0])
            );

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

            if ($nextSpeakerId !== null) {
                $this->setPhaseDeadline(
                    $lockedGame,
                    "round_clue:{$round->round_number}:{$nextSpeakerId}",
                    $this->speakerDurationSeconds($lockedGame, (int) $nextSpeakerId)
                );
            } else {
                // Automatically enter Discussion Phase once the last speaker finishes
                $timers = $this->getTimerConfig($lockedGame);
                $round->update(['current_phase' => 'discussion']);
                $lockedGame->update(['current_phase' => 'discussion']);
                $this->setPhaseDeadline($lockedGame, "discussion:{$round->round_number}", $timers['discussion_seconds']);
            }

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
            $timers = $this->getTimerConfig($lockedGame);
            $this->setPhaseDeadline($lockedGame, "discussion:{$round->round_number}", $timers['discussion_seconds']);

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
            $this->setPhaseDeadline($lockedGame, 'ready_for_voting', null);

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

        if ($game && $game->status === 'setup') {
            return [
                'room_code' => $room->room_code,
                'game_number' => $game->game_number,
                'game_status' => 'setup',
                'current_phase' => 'setup',
                'lobby_url' => route('undercover.member.lobby', ['roomCode' => $room->room_code]),
                'poll_interval_seconds' => $this->lobbyService->memberLobbyPollSeconds(),
            ];
        }

        if (!$game || !in_array($game->status, ['active', 'completed'], true)) {
            throw new HttpException(403, 'The game has not been started by the Host yet.');
        }

        $myParticipant = UndercoverGameParticipant::query()
            ->with('roleAssignment')
            ->where('game_id', $game->id)
            ->where('room_player_id', $player->id)
            ->first();

        if (!$myParticipant) {
            throw new HttpException(403, 'Peserta tidak terdaftar pada Game ini.');
        }

        $this->syncAutoProgression($room);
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

        $victoryPayload = $this->victoryService->buildPlayerVictoryAndGuessingPayload($game, $myParticipant);
        if (!empty($victoryPayload['game_result'])) {
            $winnerIds = array_map('intval', $victoryPayload['game_result']['winner_participant_ids'] ?? []);
            $victoryPayload['game_result']['did_i_win'] = empty($victoryPayload['game_result']['is_draw'])
                ? in_array((int) $myParticipant->id, $winnerIds, true)
                : null;
        }

        return [
            'room_code' => $room->room_code,
            'game_number' => $game->game_number,
            'game_status' => $game->status,
            'current_phase' => $game->current_phase,
            'phase_deadline_at' => $game->configuration_snapshot['phase_deadline_at'] ?? null,
            'phase_seconds_remaining' => $this->getPhaseSecondsRemaining($game),
            'round_number' => $game->current_round_number,
            'my_participant_id' => (int) $myParticipant->id,
            'my_nickname' => $myParticipant->nickname_snapshot,
            'my_participation_status' => $myParticipant->participation_status,
            'my_is_ghost_voter' => (bool) $myParticipant->is_ghost_voter,
            'my_can_speak_in_discussion' => $myParticipant->participation_status === 'alive'
                || ($myParticipant->participation_status === 'eliminated' && (bool) $myParticipant->is_ghost_voter),
            'round' => $roundPayload,
            'voting' => $this->votingService->buildPlayerVotingPayload($game, $myParticipant),
            'elimination' => $this->eliminationService->buildPlayerEliminationPayload($game, $myParticipant),
            'victory' => $victoryPayload,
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
            'phase_deadline_at' => $game->configuration_snapshot['phase_deadline_at'] ?? null,
            'phase_seconds_remaining' => $this->getPhaseSecondsRemaining($game),
            'timers' => $this->getTimerConfig($game),
            'active_round' => $activeRound ? $formatRound($activeRound) : null,
            'history' => $rounds->map($formatRound)->values()->all(),
        ];
    }
}
