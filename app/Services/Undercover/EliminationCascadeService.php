<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverAction;
use App\Models\Undercover\UndercoverElimination;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverLover;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRound;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class EliminationCascadeService
{
    public const DEFAULT_REVENGER_SECONDS = 30;

    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected UndercoverLobbyService $lobbyService,
        protected UndercoverGameRepository $games
    ) {
    }

    public function defaultRevengerDurationSeconds(): int
    {
        $configured = (int) config('undercover.revenger_duration_seconds', self::DEFAULT_REVENGER_SECONDS);

        return min(self::DEFAULT_REVENGER_SECONDS, max(5, $configured));
    }

    /**
     * Resolve the voting outcome into the S10 elimination cascade.
     * Idempotent and safe under concurrent Host requests.
     *
     * @return array<string, mixed>
     */
    public function resolveVotingElimination(User $host, UndercoverRoom $room): array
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

            if (in_array($lockedGame->current_phase, ['elimination_cascade', 'ready_for_victory_check'], true)) {
                return $this->buildHostEliminationPayload($room, $lockedGame);
            }

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$round || $lockedGame->current_phase !== 'ready_for_elimination' || $round->current_phase !== 'ready_for_elimination') {
                throw ValidationException::withMessages([
                    'phase' => ['Eliminasi hanya dapat diproses ketika fase voting selesai dengan target eliminasi (ready_for_elimination).'],
                ]);
            }

            $votingAction = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'voting_attempt')
                ->where('status', 'resolved')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $selectedParticipantId = (int) ($votingAction?->metadata['selected_participant_id'] ?? 0);
            if ($selectedParticipantId <= 0) {
                throw ValidationException::withMessages([
                    'elimination' => ['Hasil voting tidak memiliki pemain terpilih untuk dieliminasi.'],
                ]);
            }

            $target = UndercoverGameParticipant::query()
                ->where('game_id', $lockedGame->id)
                ->whereKey($selectedParticipantId)
                ->lockForUpdate()
                ->first();

            if (!$target || $target->participation_status !== 'alive') {
                throw ValidationException::withMessages([
                    'elimination' => ['Pemain terpilih tidak ditemukan atau sudah tereliminasi.'],
                ]);
            }

            $lockedGame->update(['current_phase' => 'elimination_cascade']);
            $round->update(['current_phase' => 'elimination_cascade']);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'actor_participant_id' => null,
                'event_type' => 'elimination_cascade_started',
                'visibility' => 'public',
                'metadata' => [
                    'round_number' => $round->round_number,
                    'target_participant_id' => $target->id,
                    'source_action_id' => $votingAction->id,
                ],
                'created_at' => now(),
            ]);

            $this->eliminateParticipantInTransaction(
                $room,
                $lockedGame,
                $round,
                $target,
                'direct_vote',
                null,
                $votingAction->id,
                true
            );

            $this->advanceCascadeInTransaction($room, $lockedGame, $round);

            return $this->buildHostEliminationPayload($room, $lockedGame->fresh());
        });
    }

    /**
     * Submit the active Revenger's retaliation target using their device token.
     *
     * @return array<string, mixed>
     */
    public function submitRevengerTarget(string $roomCode, ?string $rawToken, int $targetParticipantId): array
    {
        $auth = $this->lobbyService->authenticatePlayer($roomCode, $rawToken);
        /** @var UndercoverRoom $room */
        $room = $auth['room'];
        /** @var \App\Models\Undercover\UndercoverRoomPlayer $roomPlayer */
        $roomPlayer = $auth['player'];

        $this->processRevengerTimeoutIfExpired($room);

        $outcome = DB::transaction(function () use ($room, $roomPlayer, $targetParticipantId): array {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame?->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame || !$round || $lockedGame->current_phase !== 'elimination_cascade' || $round->current_phase !== 'elimination_cascade') {
                throw ValidationException::withMessages([
                    'revenger' => ['Tidak ada fase cascade eliminasi yang aktif saat ini.'],
                ]);
            }

            $actor = UndercoverGameParticipant::query()
                ->where('game_id', $lockedGame->id)
                ->where('room_player_id', $roomPlayer->id)
                ->lockForUpdate()
                ->first();

            $activeAction = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'revenger_retaliation')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$activeAction) {
                throw ValidationException::withMessages([
                    'revenger' => ['Tidak ada aksi Revenger yang sedang aktif atau waktu sudah berakhir.'],
                ]);
            }

            if (!$actor || (int) $activeAction->actor_participant_id !== (int) $actor->id) {
                throw new HttpException(403, 'Hanya pemain Revenger yang sedang mendapat giliran yang dapat memilih target.');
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
                    'round_id' => $round->id,
                    'actor_participant_id' => $activeAction->actor_participant_id,
                    'event_type' => 'revenger_retaliation_timed_out',
                    'visibility' => 'public',
                    'metadata' => ['action_id' => $activeAction->id],
                    'created_at' => $now,
                ]);
                $this->advanceCascadeInTransaction($room, $lockedGame, $round);

                return ['__expired' => true];
            }

            if ($targetParticipantId === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'target_participant_id' => ['Revenger tidak dapat memilih dirinya sendiri sebagai target.'],
                ]);
            }

            $target = UndercoverGameParticipant::query()
                ->where('game_id', $lockedGame->id)
                ->whereKey($targetParticipantId)
                ->lockForUpdate()
                ->first();

            if (!$target || $target->participation_status !== 'alive') {
                throw ValidationException::withMessages([
                    'target_participant_id' => ['Target Revenger harus merupakan pemain yang masih hidup.'],
                ]);
            }

            $now = now();
            $activeAction->update([
                'status' => 'selected',
                'target_participant_id' => $target->id,
                'resolved_at' => $now,
            ]);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'actor_participant_id' => $actor->id,
                'event_type' => 'revenger_retaliation_selected',
                'visibility' => 'public',
                'metadata' => [
                    'action_id' => $activeAction->id,
                    'target_participant_id' => $target->id,
                    'target_nickname' => $target->nickname_snapshot,
                ],
                'created_at' => $now,
            ]);

            $this->eliminateParticipantInTransaction(
                $room,
                $lockedGame,
                $round,
                $target,
                'revenger_chain',
                $actor->id,
                $activeAction->id,
                false
            );

            $this->advanceCascadeInTransaction($room, $lockedGame, $round);

            return $this->buildPlayerEliminationPayload($lockedGame->fresh(), $actor);
        });

        if (!empty($outcome['__expired'])) {
            throw ValidationException::withMessages([
                'revenger' => ['Waktu pemilihan target Revenger (30 detik) telah habis.'],
            ]);
        }

        return $outcome;
    }

    /**
     * Lazy server-side 30s timeout handling for active Revenger retaliation.
     *
     * @return array<string, mixed>|null
     */
    public function processRevengerTimeoutIfExpired(UndercoverRoom $room): ?array
    {
        $game = $room->games()->orderByDesc('game_number')->first();
        if (!$game || $game->current_phase !== 'elimination_cascade') {
            return null;
        }

        return DB::transaction(function () use ($room): ?array {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->first();

            if (!$lockedGame || $lockedGame->current_phase !== 'elimination_cascade') {
                return null;
            }

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$round || $round->current_phase !== 'elimination_cascade') {
                return null;
            }

            $activeAction = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'revenger_retaliation')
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
                'round_id' => $round->id,
                'actor_participant_id' => $activeAction->actor_participant_id,
                'event_type' => 'revenger_retaliation_timed_out',
                'visibility' => 'public',
                'metadata' => [
                    'action_id' => $activeAction->id,
                ],
                'created_at' => $now,
            ]);

            $this->advanceCascadeInTransaction($room, $lockedGame, $round);

            return $this->buildHostEliminationPayload($room, $lockedGame->fresh());
        });
    }

    /**
     * Build public elimination reveal + private Revenger action payload for a player.
     * Strictly NEVER exposes Civilian or Undercover secret words.
     *
     * @return array<string, mixed>
     */
    public function buildPlayerEliminationPayload(UndercoverGame $game, UndercoverGameParticipant $myParticipant): array
    {
        $eliminations = $this->formatPublicEliminations($game);
        $activeRevenger = $this->findActiveRevengerAction($game);

        $canActAsRevenger = $activeRevenger
            && (int) $activeRevenger->actor_participant_id === (int) $myParticipant->id;

        $revengerTargets = [];
        if ($canActAsRevenger) {
            $revengerTargets = UndercoverGameParticipant::query()
                ->where('game_id', $game->id)
                ->where('participation_status', 'alive')
                ->where('id', '!=', $myParticipant->id)
                ->orderBy('id')
                ->get()
                ->map(fn (UndercoverGameParticipant $p): array => [
                    'participant_id' => $p->id,
                    'nickname' => $p->nickname_snapshot,
                ])
                ->values()
                ->all();
        }

        return [
            'current_phase' => $game->current_phase,
            'eliminations' => $eliminations,
            'active_revenger' => $canActAsRevenger ? $this->formatActiveRevengerSummary($activeRevenger, true, $revengerTargets) : null,
            'pending_revenger_count' => $canActAsRevenger ? $this->countPendingRevengerActions($game) : 0,
        ];
    }

    /**
     * Build elimination cascade payload for the Host console.
     *
     * @return array<string, mixed>
     */
    public function buildHostEliminationPayload(UndercoverRoom $room, ?UndercoverGame $game = null): array
    {
        $game ??= $room->games()->orderByDesc('game_number')->first();
        if (!$game) {
            return [
                'current_phase' => null,
                'eliminations' => [],
                'active_revenger' => null,
                'pending_revenger_count' => 0,
            ];
        }

        $activeRevenger = $this->findActiveRevengerAction($game);

        return [
            'current_phase' => $game->current_phase,
            'eliminations' => $this->formatPublicEliminations($game),
            'active_revenger' => $activeRevenger ? $this->formatActiveRevengerSummary($activeRevenger, false, []) : null,
            'pending_revenger_count' => $this->countPendingRevengerActions($game),
        ];
    }

    protected function eliminateParticipantInTransaction(
        UndercoverRoom $room,
        UndercoverGame $game,
        UndercoverRound $round,
        UndercoverGameParticipant $participant,
        string $cause,
        ?int $triggeredByParticipantId,
        ?int $sourceActionId,
        bool $isDirectVote
    ): ?UndercoverElimination {
        $lockedParticipant = UndercoverGameParticipant::query()
            ->whereKey($participant->id)
            ->lockForUpdate()
            ->first();

        if (!$lockedParticipant || $lockedParticipant->participation_status !== 'alive') {
            return null;
        }

        $now = now();
        $sequence = (int) UndercoverElimination::query()
            ->where('game_id', $game->id)
            ->max('elimination_sequence') + 1;

        $assignment = $lockedParticipant->roleAssignment()->first();
        $baseRole = $assignment?->base_role;
        $specialRole = $assignment?->special_role;

        $joyFoolBonusEligible = $specialRole === 'joy_fool'
            && $cause === 'direct_vote'
            && $isDirectVote;

        $lockedParticipant->update([
            'participation_status' => 'eliminated',
            'eliminated_at' => $now,
            'elimination_cause' => $cause,
            'elimination_round' => $round->round_number,
            'is_ghost_voter' => $specialRole === 'ghost',
        ]);

        $elimination = UndercoverElimination::query()->create([
            'game_id' => $game->id,
            'round_id' => $round->id,
            'participant_id' => $lockedParticipant->id,
            'elimination_cause' => $cause,
            'triggered_by_participant_id' => $triggeredByParticipantId,
            'source_action_id' => $sourceActionId,
            'elimination_sequence' => $sequence,
            'is_direct_vote_elimination' => $isDirectVote,
            'joy_fool_bonus_eligible' => $joyFoolBonusEligible,
            'created_at' => $now,
        ]);

        $this->games->logEvent([
            'room_id' => $room->id,
            'game_id' => $game->id,
            'round_id' => $round->id,
            'actor_participant_id' => $lockedParticipant->id,
            'event_type' => 'player_eliminated',
            'visibility' => 'public',
            'metadata' => [
                'elimination_id' => $elimination->id,
                'elimination_sequence' => $sequence,
                'participant_id' => $lockedParticipant->id,
                'nickname' => $lockedParticipant->nickname_snapshot,
                'base_role' => $baseRole,
                'special_role' => $specialRole,
                'elimination_cause' => $cause,
                'triggered_by_participant_id' => $triggeredByParticipantId,
                'joy_fool_bonus_eligible' => $joyFoolBonusEligible,
                'mr_white_eliminated' => $baseRole === 'mr_white',
            ],
            'created_at' => $now,
        ]);

        if ($specialRole === 'revenger') {
            UndercoverAction::query()->create([
                'game_id' => $game->id,
                'round_id' => $round->id,
                'actor_participant_id' => $lockedParticipant->id,
                'action_type' => 'revenger_retaliation',
                'status' => 'pending',
                'metadata' => [
                    'sequence' => $sequence,
                    'triggered_by_elimination_id' => $elimination->id,
                ],
            ]);
        }

        $loverPair = UndercoverLover::query()
            ->where('game_id', $game->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if ($loverPair) {
            $partnerId = null;
            if ((int) $loverPair->first_participant_id === (int) $lockedParticipant->id) {
                $partnerId = (int) $loverPair->second_participant_id;
            } elseif ((int) $loverPair->second_participant_id === (int) $lockedParticipant->id) {
                $partnerId = (int) $loverPair->first_participant_id;
            }

            if ($partnerId !== null) {
                $loverPair->update(['status' => 'broken']);

                $partner = UndercoverGameParticipant::query()
                    ->where('game_id', $game->id)
                    ->whereKey($partnerId)
                    ->lockForUpdate()
                    ->first();

                if ($partner && $partner->participation_status === 'alive') {
                    $this->eliminateParticipantInTransaction(
                        $room,
                        $game,
                        $round,
                        $partner,
                        'lovers_chain',
                        $lockedParticipant->id,
                        null,
                        false
                    );
                }
            }
        }

        return $elimination;
    }

    protected function advanceCascadeInTransaction(
        UndercoverRoom $room,
        UndercoverGame $game,
        UndercoverRound $round
    ): void {
        $existingActive = UndercoverAction::query()
            ->where('round_id', $round->id)
            ->where('action_type', 'revenger_retaliation')
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if ($existingActive) {
            return;
        }

        while (true) {
            $nextPending = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'revenger_retaliation')
                ->where('status', 'pending')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (!$nextPending) {
                break;
            }

            $livingTargetsCount = UndercoverGameParticipant::query()
                ->where('game_id', $game->id)
                ->where('participation_status', 'alive')
                ->where('id', '!=', $nextPending->actor_participant_id)
                ->count();

            $now = now();

            if ($livingTargetsCount === 0) {
                $nextPending->update([
                    'status' => 'skipped',
                    'resolved_at' => $now,
                    'metadata' => array_merge($nextPending->metadata ?? [], [
                        'reason' => 'no_living_targets',
                    ]),
                ]);

                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $game->id,
                    'round_id' => $round->id,
                    'actor_participant_id' => $nextPending->actor_participant_id,
                    'event_type' => 'revenger_retaliation_skipped',
                    'visibility' => 'public',
                    'metadata' => [
                        'action_id' => $nextPending->id,
                        'reason' => 'no_living_targets',
                    ],
                    'created_at' => $now,
                ]);

                continue;
            }

            $deadlineAt = $now->copy()->addSeconds($this->defaultRevengerDurationSeconds());
            $nextPending->update([
                'status' => 'active',
                'deadline_at' => $deadlineAt,
            ]);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $game->id,
                'round_id' => $round->id,
                'actor_participant_id' => $nextPending->actor_participant_id,
                'event_type' => 'revenger_retaliation_opened',
                'visibility' => 'host_only',
                'metadata' => [
                    'action_id' => $nextPending->id,
                    'deadline_at' => $deadlineAt->toIso8601String(),
                ],
                'created_at' => $now,
            ]);

            return;
        }

        $now = now();
        $round->update([
            'current_phase' => 'ready_for_victory_check',
            'status' => 'completed',
            'completed_at' => $now,
        ]);
        $game->update([
            'current_phase' => 'ready_for_victory_check',
        ]);

        $this->games->logEvent([
            'room_id' => $room->id,
            'game_id' => $game->id,
            'round_id' => $round->id,
            'actor_participant_id' => null,
            'event_type' => 'elimination_cascade_completed',
            'visibility' => 'public',
            'metadata' => [
                'round_number' => $round->round_number,
                'next_phase' => 'ready_for_victory_check',
            ],
            'created_at' => $now,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function formatPublicEliminations(UndercoverGame $game): array
    {
        return UndercoverElimination::query()
            ->with(['participant.roleAssignment', 'round'])
            ->where('game_id', $game->id)
            ->orderBy('elimination_sequence')
            ->get()
            ->map(function (UndercoverElimination $elim): array {
                $participant = $elim->participant;
                $assignment = $participant?->roleAssignment;

                return [
                    'elimination_id' => $elim->id,
                    'elimination_sequence' => $elim->elimination_sequence,
                    'round_number' => $elim->round?->round_number,
                    'participant_id' => $elim->participant_id,
                    'nickname' => $participant?->nickname_snapshot,
                    'base_role' => $assignment?->base_role,
                    'special_role' => $assignment?->special_role,
                    'elimination_cause' => $elim->elimination_cause,
                    'triggered_by_participant_id' => $elim->triggered_by_participant_id,
                    'is_direct_vote_elimination' => (bool) $elim->is_direct_vote_elimination,
                    'joy_fool_bonus_eligible' => (bool) $elim->joy_fool_bonus_eligible,
                    'mr_white_eliminated' => $assignment?->base_role === 'mr_white',
                ];
            })
            ->values()
            ->all();
    }

    protected function findActiveRevengerAction(UndercoverGame $game): ?UndercoverAction
    {
        return UndercoverAction::query()
            ->with('actor')
            ->where('game_id', $game->id)
            ->where('action_type', 'revenger_retaliation')
            ->where('status', 'active')
            ->orderBy('id')
            ->first();
    }

    protected function countPendingRevengerActions(UndercoverGame $game): int
    {
        return UndercoverAction::query()
            ->where('game_id', $game->id)
            ->where('action_type', 'revenger_retaliation')
            ->where('status', 'pending')
            ->count();
    }

    /**
     * @param  array<int, array<string, mixed>>  $targets
     * @return array<string, mixed>
     */
    protected function formatActiveRevengerSummary(
        UndercoverAction $action,
        bool $isMyTurn,
        array $targets
    ): array {
        $secondsRemaining = $action->deadline_at
            ? max(0, (int) now()->diffInSeconds($action->deadline_at, false))
            : 0;

        return [
            'action_id' => $action->id,
            'actor_participant_id' => $action->actor_participant_id,
            'actor_nickname' => $action->actor?->nickname_snapshot,
            'deadline_at' => $action->deadline_at?->toIso8601String(),
            'seconds_remaining' => $secondsRemaining,
            'is_my_turn' => $isMyTurn,
            'eligible_targets' => $isMyTurn ? $targets : [],
        ];
    }
}
