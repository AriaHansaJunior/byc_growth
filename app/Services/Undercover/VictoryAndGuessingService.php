<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverAction;
use App\Models\Undercover\UndercoverElimination;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverGameResult;
use App\Models\Undercover\UndercoverLover;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRound;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VictoryAndGuessingService
{
    public const DEFAULT_MR_WHITE_GUESS_SECONDS = 30;

    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected UndercoverLobbyService $lobbyService,
        protected UndercoverGameRepository $games
    ) {
    }

    public function defaultMrWhiteGuessDurationSeconds(): int
    {
        $configured = (int) config('undercover.mr_white_guess_duration_seconds', self::DEFAULT_MR_WHITE_GUESS_SECONDS);

        return min(self::DEFAULT_MR_WHITE_GUESS_SECONDS, max(5, $configured));
    }

    public function normalizeGuessWord(string $word): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($word)) ?? '';

        return mb_strtolower($collapsed, 'UTF-8');
    }

    /**
     * Transition from S10 `ready_for_victory_check` into sequential Mr. White guessing
     * (if any newly eliminated Mr. White is eligible) or directly into Victory Evaluation.
     * Idempotent under concurrent Host requests.
     *
     * @return array<string, mixed>
     */
    public function initializeGuessingOrEvaluateVictory(User $host, UndercoverRoom $room): array
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room): array {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame) {
                throw ValidationException::withMessages([
                    'game' => ['Game aktif tidak ditemukan untuk room ini.'],
                ]);
            }

            if (in_array($lockedGame->current_phase, ['mr_white_guessing', 'ready_for_next_round', 'game_completed'], true)
                || $lockedGame->status === 'completed') {
                return $this->buildHostVictoryAndGuessingPayload($room, $lockedGame);
            }

            if ($lockedGame->current_phase !== 'ready_for_victory_check') {
                throw ValidationException::withMessages([
                    'phase' => ['Evaluasi kemenangan atau Mr. White guessing hanya dapat dijalankan setelah cascade eliminasi selesai (ready_for_victory_check).'],
                ]);
            }

            $hasActiveRound = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->exists();

            $hasPendingRevenger = UndercoverAction::query()
                ->where('game_id', $lockedGame->id)
                ->where('action_type', 'revenger_retaliation')
                ->whereIn('status', ['pending', 'active'])
                ->exists();

            if ($hasActiveRound || $hasPendingRevenger) {
                throw ValidationException::withMessages([
                    'phase' => ['Masih terdapat Round aktif atau aksi Revenger yang belum selesai.'],
                ]);
            }

            $alreadyQueuedParticipantIds = UndercoverAction::query()
                ->where('game_id', $lockedGame->id)
                ->where('action_type', 'mr_white_guess')
                ->pluck('actor_participant_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $eligibleEliminations = UndercoverElimination::query()
                ->with(['participant.roleAssignment'])
                ->where('game_id', $lockedGame->id)
                ->orderBy('elimination_sequence')
                ->lockForUpdate()
                ->get()
                ->filter(function (UndercoverElimination $elim) use ($alreadyQueuedParticipantIds): bool {
                    $participant = $elim->participant;
                    if (!$participant || $participant->participation_status !== 'eliminated') {
                        return false;
                    }
                    if ($participant->roleAssignment?->base_role !== 'mr_white') {
                        return false;
                    }

                    return !in_array((int) $participant->id, $alreadyQueuedParticipantIds, true);
                })
                ->values();

            if ($eligibleEliminations->isNotEmpty()) {
                $lockedGame->update(['current_phase' => 'mr_white_guessing']);

                foreach ($eligibleEliminations as $elim) {
                    UndercoverAction::query()->create([
                        'game_id' => $lockedGame->id,
                        'round_id' => $elim->round_id,
                        'actor_participant_id' => $elim->participant_id,
                        'action_type' => 'mr_white_guess',
                        'status' => 'pending',
                        'metadata' => [
                            'elimination_id' => $elim->id,
                            'elimination_sequence' => $elim->elimination_sequence,
                        ],
                    ]);
                }

                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $lockedGame->id,
                    'round_id' => null,
                    'actor_participant_id' => null,
                    'event_type' => 'mr_white_guessing_started',
                    'visibility' => 'public',
                    'metadata' => [
                        'eligible_count' => $eligibleEliminations->count(),
                    ],
                    'created_at' => now(),
                ]);

                $this->advanceGuessingQueueOrEvaluateInTransaction($room, $lockedGame);

                return $this->buildHostVictoryAndGuessingPayload($room, $lockedGame->fresh());
            }

            $this->evaluateVictoryInTransaction($room, $lockedGame);

            return $this->buildHostVictoryAndGuessingPayload($room, $lockedGame->fresh());
        });
    }

    /**
     * Submit the active Mr. White's Civilian Word guess using their verified device token.
     *
     * @return array<string, mixed>
     */
    public function submitMrWhiteGuess(string $roomCode, ?string $rawToken, string $guessWord): array
    {
        $auth = $this->lobbyService->authenticatePlayer($roomCode, $rawToken);
        /** @var UndercoverRoom $room */
        $room = $auth['room'];
        /** @var \App\Models\Undercover\UndercoverRoomPlayer $roomPlayer */
        $roomPlayer = $auth['player'];

        $normalizedGuess = $this->normalizeGuessWord($guessWord);
        if ($normalizedGuess === '' || mb_strlen($normalizedGuess, 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                'guess_word' => ['Tebakan tidak boleh kosong dan maksimal 120 karakter.'],
            ]);
        }

        $outcome = DB::transaction(function () use ($room, $roomPlayer, $guessWord, $normalizedGuess): array {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame || $lockedGame->status !== 'active' || $lockedGame->current_phase !== 'mr_white_guessing') {
                throw ValidationException::withMessages([
                    'guess_word' => ['Tidak ada sesi tebakan Mr. White yang sedang aktif.'],
                ]);
            }

            $actor = UndercoverGameParticipant::query()
                ->with('roleAssignment')
                ->where('game_id', $lockedGame->id)
                ->where('room_player_id', $roomPlayer->id)
                ->lockForUpdate()
                ->first();

            if (!$actor || $actor->participation_status !== 'eliminated' || $actor->roleAssignment?->base_role !== 'mr_white') {
                throw new HttpException(403, 'Hanya Mr. White yang telah tereliminasi yang dapat mengirim tebakan.');
            }

            $activeAction = UndercoverAction::query()
                ->where('game_id', $lockedGame->id)
                ->where('action_type', 'mr_white_guess')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$activeAction) {
                throw ValidationException::withMessages([
                    'guess_word' => ['Tidak ada giliran tebakan Mr. White yang aktif.'],
                ]);
            }

            if ((int) $activeAction->actor_participant_id !== (int) $actor->id) {
                throw new HttpException(403, 'Bukan giliran Mr. White Anda untuk menebak saat ini.');
            }

            if ($activeAction->deadline_at && now()->greaterThanOrEqualTo($activeAction->deadline_at)) {
                $now = now();
                $activeAction->update([
                    'status' => 'timed_out',
                    'resolved_at' => $now,
                ]);
                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $lockedGame->id,
                    'round_id' => $activeAction->round_id,
                    'actor_participant_id' => $actor->id,
                    'event_type' => 'mr_white_guess_timed_out',
                    'visibility' => 'public',
                    'metadata' => ['action_id' => $activeAction->id],
                    'created_at' => $now,
                ]);
                $this->advanceGuessingQueueOrEvaluateInTransaction($room, $lockedGame);

                return ['__expired' => true];
            }

            $normalizedTarget = $this->normalizeGuessWord((string) $lockedGame->civilian_word_snapshot);
            $distance = levenshtein($normalizedGuess, $normalizedTarget);
            $isCorrect = $distance <= 1;
            $now = now();

            $activeAction->update([
                'status' => $isCorrect ? 'correct' : 'wrong',
                'resolved_at' => $now,
                'metadata' => array_merge($activeAction->metadata ?? [], [
                    'guess_raw' => trim($guessWord),
                    'guess_normalized' => $normalizedGuess,
                    'levenshtein_distance' => $distance,
                ]),
            ]);

            if ($isCorrect) {
                UndercoverAction::query()
                    ->where('game_id', $lockedGame->id)
                    ->where('action_type', 'mr_white_guess')
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'cancelled',
                        'resolved_at' => $now,
                    ]);

                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $lockedGame->id,
                    'round_id' => $activeAction->round_id,
                    'actor_participant_id' => $actor->id,
                    'event_type' => 'mr_white_guess_correct',
                    'visibility' => 'host_only',
                    'metadata' => [
                        'action_id' => $activeAction->id,
                        'elimination_sequence' => $activeAction->metadata['elimination_sequence'] ?? null,
                        'levenshtein_distance' => $distance,
                    ],
                    'created_at' => $now,
                ]);

                $thirdFactionIds = $this->resolveThirdFactionLoverIds($lockedGame);
                $mrWhiteIds = UndercoverGameParticipant::query()
                    ->where('game_id', $lockedGame->id)
                    ->whereHas('roleAssignment', fn ($q) => $q->where('base_role', 'mr_white'))
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->reject(fn (int $id) => in_array($id, $thirdFactionIds, true))
                    ->values()
                    ->all();

                $this->persistFinalResultInTransaction(
                    $room,
                    $lockedGame,
                    'mr_white_guess_victory',
                    ['mr_white'],
                    $mrWhiteIds,
                    [
                        'trigger_source' => 'mr_white_correct_guess',
                        'winning_condition' => 'Mr. White berhasil menebak Civilian Word (Levenshtein <= 1).',
                        'guessing_participant_id' => $actor->id,
                        'elimination_sequence' => $activeAction->metadata['elimination_sequence'] ?? null,
                        'is_draw' => false,
                    ]
                );
            } else {
                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $lockedGame->id,
                    'round_id' => $activeAction->round_id,
                    'actor_participant_id' => $actor->id,
                    'event_type' => 'mr_white_guess_wrong',
                    'visibility' => 'host_only',
                    'metadata' => [
                        'action_id' => $activeAction->id,
                        'elimination_sequence' => $activeAction->metadata['elimination_sequence'] ?? null,
                        'levenshtein_distance' => $distance,
                    ],
                    'created_at' => $now,
                ]);

                $this->advanceGuessingQueueOrEvaluateInTransaction($room, $lockedGame);
            }

            return $this->buildPlayerVictoryAndGuessingPayload($lockedGame->fresh(), $actor);
        });

        if (!empty($outcome['__expired'])) {
            throw ValidationException::withMessages([
                'guess_word' => ['Waktu menebak Mr. White (30 detik) telah habis.'],
            ]);
        }

        return $outcome;
    }

    /**
     * Lazy server-side 30s timeout handler for active Mr. White guessing.
     *
     * @return array<string, mixed>|null
     */
    public function processMrWhiteTimeoutIfExpired(UndercoverRoom $room): ?array
    {
        $game = $room->games()->orderByDesc('game_number')->first();
        if (!$game || $game->status !== 'active' || $game->current_phase !== 'mr_white_guessing') {
            return null;
        }

        return DB::transaction(function () use ($room): ?array {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame || $lockedGame->status !== 'active' || $lockedGame->current_phase !== 'mr_white_guessing') {
                return null;
            }

            $activeAction = UndercoverAction::query()
                ->where('game_id', $lockedGame->id)
                ->where('action_type', 'mr_white_guess')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$activeAction || !$activeAction->deadline_at || now()->lessThan($activeAction->deadline_at)) {
                return null;
            }

            $now = now();
            $activeAction->update([
                'status' => 'timed_out',
                'resolved_at' => $now,
            ]);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $activeAction->round_id,
                'actor_participant_id' => $activeAction->actor_participant_id,
                'event_type' => 'mr_white_guess_timed_out',
                'visibility' => 'public',
                'metadata' => ['action_id' => $activeAction->id],
                'created_at' => $now,
            ]);

            $this->advanceGuessingQueueOrEvaluateInTransaction($room, $lockedGame);

            return $this->buildHostVictoryAndGuessingPayload($room, $lockedGame->fresh());
        });
    }

    /**
     * Player-safe Guessing & Victory Announcement payload.
     *
     * @return array<string, mixed>
     */
    public function buildPlayerVictoryAndGuessingPayload(UndercoverGame $game, UndercoverGameParticipant $myParticipant): array
    {
        $activeAction = UndercoverAction::query()
            ->where('game_id', $game->id)
            ->where('action_type', 'mr_white_guess')
            ->where('status', 'active')
            ->orderBy('id')
            ->first();

        $isMyGuessTurn = $activeAction && (int) $activeAction->actor_participant_id === (int) $myParticipant->id;

        $myLastAction = UndercoverAction::query()
            ->where('game_id', $game->id)
            ->where('action_type', 'mr_white_guess')
            ->where('actor_participant_id', $myParticipant->id)
            ->orderByDesc('id')
            ->first();

        $activeGuessPayload = null;
        if ($isMyGuessTurn) {
            $secondsRemaining = $activeAction->deadline_at
                ? max(0, (int) now()->diffInSeconds($activeAction->deadline_at, false))
                : 0;

            $activeGuessPayload = [
                'action_id' => $activeAction->id,
                'is_my_turn' => true,
                'seconds_remaining' => $secondsRemaining,
                'deadline_at' => $activeAction->deadline_at?->toIso8601String(),
                'elimination_sequence' => $activeAction->metadata['elimination_sequence'] ?? null,
            ];
        }

        return [
            'is_guessing_active' => $game->current_phase === 'mr_white_guessing',
            'active_mr_white_guess' => $activeGuessPayload,
            'my_guess_status' => $myLastAction?->status,
            'game_result' => $this->formatPublicResult($game),
        ];
    }

    /**
     * Full Host-visibility payload for Mr. White Guessing & Victory Evaluation.
     *
     * @return array<string, mixed>
     */
    public function buildHostVictoryAndGuessingPayload(UndercoverRoom $room, ?UndercoverGame $game = null): array
    {
        $game ??= $room->games()->orderByDesc('game_number')->first();
        if (!$game) {
            return [
                'current_phase' => null,
                'guessing_queue' => [],
                'active_mr_white_guess' => null,
                'pending_mr_white_count' => 0,
                'living_counts' => ['civilian' => 0, 'undercover' => 0, 'mr_white' => 0, 'total' => 0],
                'lovers_rule_note' => 'Lovers mengikuti faction Base Role masing-masing sesuai S0.',
                'game_result' => null,
            ];
        }

        $actions = UndercoverAction::query()
            ->with('actor')
            ->where('game_id', $game->id)
            ->where('action_type', 'mr_white_guess')
            ->orderBy('id')
            ->get();

        $activeAction = $actions->firstWhere('status', 'active');
        $queue = $actions->map(function (UndercoverAction $act): array {
            $secondsRemaining = $act->status === 'active' && $act->deadline_at
                ? max(0, (int) now()->diffInSeconds($act->deadline_at, false))
                : 0;

            return [
                'action_id' => $act->id,
                'actor_participant_id' => $act->actor_participant_id,
                'actor_nickname' => $act->actor?->nickname_snapshot,
                'elimination_sequence' => $act->metadata['elimination_sequence'] ?? null,
                'status' => $act->status,
                'guess_raw' => $act->metadata['guess_raw'] ?? null,
                'levenshtein_distance' => $act->metadata['levenshtein_distance'] ?? null,
                'deadline_at' => $act->deadline_at?->toIso8601String(),
                'seconds_remaining' => $secondsRemaining,
            ];
        })->values()->all();

        $loversStatus = $this->resolveLoversContext($game);

        return [
            'current_phase' => $game->current_phase,
            'guessing_queue' => $queue,
            'active_mr_white_guess' => $activeAction ? collect($queue)->firstWhere('action_id', $activeAction->id) : null,
            'pending_mr_white_count' => $actions->where('status', 'pending')->count(),
            'living_counts' => $this->computeLivingCounts($game),
            'lovers_status' => $loversStatus,
            'game_result' => $this->formatPublicResult($game),
        ];
    }

    protected function advanceGuessingQueueOrEvaluateInTransaction(UndercoverRoom $room, UndercoverGame $game): void
    {
        $existingActive = UndercoverAction::query()
            ->where('game_id', $game->id)
            ->where('action_type', 'mr_white_guess')
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if ($existingActive) {
            return;
        }

        $nextPending = UndercoverAction::query()
            ->where('game_id', $game->id)
            ->where('action_type', 'mr_white_guess')
            ->where('status', 'pending')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($nextPending) {
            $now = now();
            $deadlineAt = $now->copy()->addSeconds($this->defaultMrWhiteGuessDurationSeconds());
            $nextPending->update([
                'status' => 'active',
                'deadline_at' => $deadlineAt,
            ]);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $game->id,
                'round_id' => $nextPending->round_id,
                'actor_participant_id' => $nextPending->actor_participant_id,
                'event_type' => 'mr_white_guess_opened',
                'visibility' => 'host_only',
                'metadata' => [
                    'action_id' => $nextPending->id,
                    'elimination_sequence' => $nextPending->metadata['elimination_sequence'] ?? null,
                    'deadline_at' => $deadlineAt->toIso8601String(),
                ],
                'created_at' => $now,
            ]);

            return;
        }

        $this->evaluateVictoryInTransaction($room, $game);
    }

    protected function evaluateVictoryInTransaction(UndercoverRoom $room, UndercoverGame $game): void
    {
        if ($game->winning_result_id !== null || $game->status === 'completed') {
            return;
        }

        $livingParticipants = UndercoverGameParticipant::query()
            ->with('roleAssignment')
            ->where('game_id', $game->id)
            ->where('participation_status', 'alive')
            ->orderBy('id')
            ->get();

        $livingIds = $livingParticipants
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $counts = $this->computeLivingCounts($game);
        $livingCivilian = $counts['civilian'];
        $livingUndercover = $counts['undercover'];
        $livingMrWhite = $counts['mr_white'];
        $totalLiving = $counts['total'];

        $participants = UndercoverGameParticipant::query()
            ->with('roleAssignment')
            ->where('game_id', $game->id)
            ->orderBy('id')
            ->get();

        $thirdFactionIds = $this->resolveThirdFactionLoverIds($game);

        $idsByFaction = fn (array $factions): array => $participants
            ->filter(fn (UndercoverGameParticipant $p) => in_array($p->roleAssignment?->base_role, $factions, true)
                && !in_array((int) $p->id, $thirdFactionIds, true))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        // Priority 3: Cross-Faction Lovers Third Faction — Last 2 Standing
        $loversCtx = $this->resolveLoversContext($game);
        if (
            $loversCtx['is_third_faction']
            && $totalLiving === 2
            && $loversCtx['living_count'] === 2
            && $livingIds === $loversCtx['participant_ids']
        ) {
            $this->persistFinalResultInTransaction(
                $room,
                $game,
                'lovers_third_faction_victory',
                ['lovers'],
                $loversCtx['participant_ids'],
                [
                    'trigger_source' => 'lovers_last_2_standing',
                    'winning_condition' => 'Cross-Faction Lovers (Good + Evil) menjadi tepat 2 pemain terakhir yang hidup (Last 2 Standing).',
                    'living_counts' => $counts,
                    'is_draw' => false,
                ]
            );

            return;
        }

        // Priority 5 (if all eliminated): Draw — all players eliminated after all chains & failed/expired Mr. White guesses
        if ($totalLiving === 0) {
            $this->persistFinalResultInTransaction(
                $room,
                $game,
                'draw',
                [],
                [],
                [
                    'trigger_source' => 'all_eliminated_draw',
                    'winning_condition' => 'Seluruh pemain tereliminasi setelah cascade dan tebakan Mr. White selesai (Draw).',
                    'living_counts' => $counts,
                    'is_draw' => true,
                ]
            );

            return;
        }

        // 2. Infiltrator Victory (living_civilian <= 1 and at least 1 living Undercover or Mr. White)
        if ($livingCivilian <= 1 && ($livingUndercover >= 1 || $livingMrWhite >= 1)) {
            if ($livingUndercover >= 1 && $livingMrWhite >= 1) {
                $this->persistFinalResultInTransaction(
                    $room,
                    $game,
                    'joint_infiltrator_victory',
                    ['undercover', 'mr_white'],
                    $idsByFaction(['undercover', 'mr_white']),
                    [
                        'trigger_source' => 'infiltrator_survival',
                        'winning_condition' => 'Civilian hidup <= 1 sementara Undercover dan Mr. White masih hidup (Joint Infiltrator Victory).',
                        'living_counts' => $counts,
                        'is_draw' => false,
                    ]
                );

                return;
            }

            if ($livingMrWhite >= 1) {
                $this->persistFinalResultInTransaction(
                    $room,
                    $game,
                    'mr_white_victory',
                    ['mr_white'],
                    $idsByFaction(['mr_white']),
                    [
                        'trigger_source' => 'mr_white_survival',
                        'winning_condition' => 'Civilian hidup <= 1 dan Mr. White masih bertahan hidup.',
                        'living_counts' => $counts,
                        'is_draw' => false,
                    ]
                );

                return;
            }

            $this->persistFinalResultInTransaction(
                $room,
                $game,
                'undercover_victory',
                ['undercover'],
                $idsByFaction(['undercover']),
                [
                    'trigger_source' => 'undercover_survival',
                    'winning_condition' => 'Civilian hidup <= 1 dan Undercover masih bertahan hidup.',
                    'living_counts' => $counts,
                    'is_draw' => false,
                ]
            );

            return;
        }

        // 3. Civilian Victory (0 living Undercover, 0 living Mr. White, and no living cross-faction Lovers Third Faction)
        if ($livingUndercover === 0 && $livingMrWhite === 0 && ($counts['lovers_third_faction'] ?? 0) === 0) {
            $this->persistFinalResultInTransaction(
                $room,
                $game,
                'civilian_victory',
                ['civilian'],
                $idsByFaction(['civilian']),
                [
                    'trigger_source' => 'all_infiltrators_eliminated',
                    'winning_condition' => 'Seluruh Undercover dan Mr. White telah tereliminasi.',
                    'living_counts' => $counts,
                    'is_draw' => false,
                ]
            );

            return;
        }

        // 4. Continue to next round
        $now = now();
        $game->update(['current_phase' => 'ready_for_next_round']);

        $this->games->logEvent([
            'room_id' => $room->id,
            'game_id' => $game->id,
            'round_id' => null,
            'actor_participant_id' => null,
            'event_type' => 'victory_check_continue',
            'visibility' => 'public',
            'metadata' => [
                'living_counts' => $counts,
                'next_phase' => 'ready_for_next_round',
            ],
            'created_at' => $now,
        ]);
    }

    /**
     * @param  array<int, string>  $winningFactions
     * @param  array<int, int>  $winnerParticipantIds
     * @param  array<string, mixed>  $summary
     */
    protected function persistFinalResultInTransaction(
        UndercoverRoom $room,
        UndercoverGame $game,
        string $resultType,
        array $winningFactions,
        array $winnerParticipantIds,
        array $summary
    ): UndercoverGameResult {
        $existing = UndercoverGameResult::query()
            ->where('game_id', $game->id)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            return $existing;
        }

        $now = now();
        $result = UndercoverGameResult::query()->create([
            'game_id' => $game->id,
            'result_type' => $resultType,
            'winning_factions' => $winningFactions,
            'winner_participant_ids' => $winnerParticipantIds,
            'final_round' => max(1, (int) $game->current_round_number),
            'result_summary' => $summary,
            'completed_at' => $now,
        ]);

        $game->update([
            'status' => 'completed',
            'current_phase' => 'game_completed',
            'winning_result_id' => $result->id,
            'completed_at' => $now,
        ]);

        $this->games->logEvent([
            'room_id' => $room->id,
            'game_id' => $game->id,
            'round_id' => null,
            'actor_participant_id' => null,
            'event_type' => 'game_victory_evaluated',
            'visibility' => 'public',
            'metadata' => [
                'result_id' => $result->id,
                'result_type' => $resultType,
                'winning_factions' => $winningFactions,
                'is_draw' => (bool) ($summary['is_draw'] ?? false),
            ],
            'created_at' => $now,
        ]);

        return $result;
    }

    /**
     * @return array<int, int>
     */
    protected function resolveThirdFactionLoverIds(UndercoverGame $game): array
    {
        $ctx = $this->resolveLoversContext($game);

        return $ctx['is_third_faction'] ? $ctx['participant_ids'] : [];
    }

    /**
     * Determine whether Lovers form an independent cross-faction Third Faction (good + evil)
     * or remain in their original faction (same-faction).
     *
     * @return array<string, mixed>
     */
    protected function resolveLoversContext(UndercoverGame $game): array
    {
        $lover = UndercoverLover::query()
            ->with(['firstParticipant.roleAssignment', 'secondParticipant.roleAssignment'])
            ->where('game_id', $game->id)
            ->first();

        if (!$lover || !$lover->firstParticipant || !$lover->secondParticipant) {
            return [
                'has_lovers' => false,
                'is_third_faction' => false,
                'participant_ids' => [],
                'living_count' => 0,
                'status' => null,
                'specification_gap' => null,
            ];
        }

        $p1 = $lover->firstParticipant;
        $p2 = $lover->secondParticipant;
        $f1 = $p1->roleAssignment?->base_role === 'civilian' ? 'good' : 'evil';
        $f2 = $p2->roleAssignment?->base_role === 'civilian' ? 'good' : 'evil';
        $isThirdFaction = $f1 !== $f2;
        $livingCount = ($p1->participation_status === 'alive' ? 1 : 0) + ($p2->participation_status === 'alive' ? 1 : 0);

        $pairIds = [(int) $p1->id, (int) $p2->id];
        sort($pairIds);

        return [
            'has_lovers' => true,
            'is_third_faction' => $isThirdFaction,
            'participant_ids' => $pairIds,
            'base_factions' => [$f1, $f2],
            'living_count' => $livingCount,
            'status' => $lover->status,
        ];
    }

    /**
     * @return array{civilian: int, undercover: int, mr_white: int, lovers_third_faction: int, total: int}
     */
    protected function computeLivingCounts(UndercoverGame $game): array
    {
        $thirdFactionIds = $this->resolveThirdFactionLoverIds($game);

        $living = UndercoverGameParticipant::query()
            ->with('roleAssignment')
            ->where('game_id', $game->id)
            ->where('participation_status', 'alive')
            ->get();

        $nonThirdFaction = $living->reject(fn ($p) => in_array((int) $p->id, $thirdFactionIds, true));

        $civilian = $nonThirdFaction->filter(fn ($p) => $p->roleAssignment?->base_role === 'civilian')->count();
        $undercover = $nonThirdFaction->filter(fn ($p) => $p->roleAssignment?->base_role === 'undercover')->count();
        $mrWhite = $nonThirdFaction->filter(fn ($p) => $p->roleAssignment?->base_role === 'mr_white')->count();
        $loversThirdFaction = $living->filter(fn ($p) => in_array((int) $p->id, $thirdFactionIds, true))->count();

        return [
            'civilian' => $civilian,
            'undercover' => $undercover,
            'mr_white' => $mrWhite,
            'lovers_third_faction' => $loversThirdFaction,
            'total' => $living->count(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function formatPublicResult(UndercoverGame $game): ?array
    {
        if ($game->status !== 'completed' || !$game->winning_result_id) {
            return null;
        }

        $result = UndercoverGameResult::query()->find($game->winning_result_id);
        if (!$result) {
            return null;
        }

        $winnerIds = array_map('intval', $result->winner_participant_ids ?? []);
        $winnerNicknames = $winnerIds !== []
            ? UndercoverGameParticipant::query()
                ->where('game_id', $game->id)
                ->whereIn('id', $winnerIds)
                ->orderBy('id')
                ->pluck('nickname_snapshot')
                ->values()
                ->all()
            : [];

        return [
            'result_id' => $result->id,
            'result_type' => $result->result_type,
            'winning_factions' => $result->winning_factions ?? [],
            'winner_participant_ids' => $winnerIds,
            'winner_nicknames' => $winnerNicknames,
            'winning_condition' => $result->result_summary['winning_condition'] ?? '',
            'is_draw' => (bool) ($result->result_summary['is_draw'] ?? ($result->result_type === 'draw')),
            'final_round' => $result->final_round,
            'completed_at' => $result->completed_at?->toIso8601String(),
        ];
    }
}
