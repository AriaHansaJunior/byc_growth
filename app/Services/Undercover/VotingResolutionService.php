<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverAction;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRound;
use App\Models\Undercover\UndercoverVote;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VotingResolutionService
{
    public const MAX_VOTING_SECONDS = 120;

    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected UndercoverLobbyService $lobbyService,
        protected UndercoverGameRepository $games
    ) {
    }

    public function defaultVotingDurationSeconds(): int
    {
        $configured = (int) config('undercover.voting_duration_seconds', self::MAX_VOTING_SECONDS);

        return min(self::MAX_VOTING_SECONDS, max(10, $configured));
    }

    public function startVoting(User $host, UndercoverRoom $room, ?int $durationSeconds = null): UndercoverRound
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        $duration = $durationSeconds !== null
            ? min(self::MAX_VOTING_SECONDS, max(10, $durationSeconds))
            : $this->defaultVotingDurationSeconds();

        return DB::transaction(function () use ($room, $duration): UndercoverRound {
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

            if (!$lockedGame || !$round || $lockedGame->current_phase !== 'ready_for_voting' || $round->current_phase !== 'ready_for_voting') {
                throw ValidationException::withMessages([
                    'phase' => ['Voting hanya dapat dimulai setelah Discussion Phase selesai (ready_for_voting).'],
                ]);
            }

            $existingActiveVoting = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'voting_attempt')
                ->where('status', 'active')
                ->exists();

            if ($existingActiveVoting) {
                throw ValidationException::withMessages([
                    'voting' => ['Sesi voting masih aktif pada Round ini.'],
                ]);
            }

            $participants = UndercoverGameParticipant::query()
                ->where('game_id', $lockedGame->id)
                ->orderBy('id')
                ->get();

            $eligibleVoterIds = $participants
                ->filter(fn (UndercoverGameParticipant $p) => $p->participation_status === 'alive'
                    || ($p->participation_status === 'eliminated' && $p->is_ghost_voter))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $candidateIds = $participants
                ->filter(fn (UndercoverGameParticipant $p) => $p->participation_status === 'alive')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $now = now();
            $deadline = $now->copy()->addSeconds($duration);

            UndercoverAction::query()->create([
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'actor_participant_id' => null,
                'action_type' => 'voting_attempt',
                'status' => 'active',
                'deadline_at' => $deadline,
                'metadata' => [
                    'attempt_number' => 1,
                    'eligible_voter_ids' => $eligibleVoterIds,
                    'candidate_ids' => $candidateIds,
                ],
            ]);

            $round->update([
                'voting_attempt' => 1,
                'current_phase' => 'voting',
            ]);
            $lockedGame->update(['current_phase' => 'voting']);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'event_type' => 'voting_started',
                'visibility' => 'public',
                'metadata' => [
                    'round_number' => $round->round_number,
                    'attempt_number' => 1,
                    'deadline_at' => $deadline->toIso8601String(),
                ],
                'created_at' => $now,
            ]);

            return $round->fresh();
        });
    }

    public function submitVote(string $roomCode, ?string $rawToken, int $targetParticipantId): UndercoverVote
    {
        $auth = $this->lobbyService->authenticatePlayer($roomCode, $rawToken);
        $room = $auth['room'];
        $player = $auth['player'];
        $game = $auth['game'];

        if (!$game || $game->status !== 'active') {
            throw new HttpException(403, 'Game tidak sedang aktif.');
        }

        $vote = DB::transaction(function () use ($room, $player, $game, $targetParticipantId): UndercoverVote {
            $lockedGame = UndercoverGame::query()
                ->where('id', $game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$round || !in_array($round->current_phase, ['voting', 'revote'], true)) {
                throw ValidationException::withMessages([
                    'voting' => ['Fase voting tidak sedang dibuka.'],
                ]);
            }

            $attempt = (int) $round->voting_attempt;

            $votingAction = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'voting_attempt')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$votingAction || (int) ($votingAction->metadata['attempt_number'] ?? 0) !== $attempt) {
                throw ValidationException::withMessages([
                    'voting' => ['Sesi voting aktif tidak ditemukan.'],
                ]);
            }

            if ($votingAction->deadline_at && now()->greaterThan($votingAction->deadline_at)) {
                throw ValidationException::withMessages([
                    'voting' => ['Waktu voting telah berakhir.'],
                ]);
            }

            $voter = UndercoverGameParticipant::query()
                ->where('game_id', $lockedGame->id)
                ->where('room_player_id', $player->id)
                ->first();

            $eligibleVoters = array_map('intval', $votingAction->metadata['eligible_voter_ids'] ?? []);
            $candidates = array_map('intval', $votingAction->metadata['candidate_ids'] ?? []);

            if (!$voter || !in_array((int) $voter->id, $eligibleVoters, true)) {
                throw new HttpException(403, 'Anda tidak memiliki hak voting pada Round ini.');
            }

            if ($targetParticipantId === (int) $voter->id) {
                throw ValidationException::withMessages([
                    'target_participant_id' => ['Pemain tidak boleh memilih dirinya sendiri.'],
                ]);
            }

            if (!in_array($targetParticipantId, $candidates, true)) {
                throw ValidationException::withMessages([
                    'target_participant_id' => ['Kandidat yang dipilih tidak valid untuk attempt voting ini.'],
                ]);
            }

            $alreadyVoted = UndercoverVote::query()
                ->where('round_id', $round->id)
                ->where('attempt_number', $attempt)
                ->where('voter_participant_id', $voter->id)
                ->exists();

            if ($alreadyVoted) {
                throw ValidationException::withMessages([
                    'voting' => ['Anda sudah mengirim suara pada attempt ini dan tidak dapat mengubah pilihan.'],
                ]);
            }

            $now = now();
            $vote = UndercoverVote::query()->create([
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'attempt_number' => $attempt,
                'voter_participant_id' => $voter->id,
                'target_participant_id' => $targetParticipantId,
                'submitted_at' => $now,
            ]);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $lockedGame->id,
                'round_id' => $round->id,
                'actor_participant_id' => $voter->id,
                'event_type' => 'vote_submitted',
                'visibility' => 'host_only',
                'metadata' => ['attempt_number' => $attempt],
                'created_at' => $now,
            ]);

            return $vote;
        });

        // Immediately check if all eligible voters (including bots) have voted so elimination starts right away
        $this->finalizeIfDeadlineExpired($room);

        return $vote;
    }

    /**
     * Close and evaluate the active voting attempt (early if all voted, or after server deadline).
     * Idempotent: if already finalized, returns the existing resolved state without re-evaluating.
     *
     * @return array<string, mixed>
     */
    public function finalizeVotingAttempt(User $host, UndercoverRoom $room): array
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return $this->finalizeInternal($room);
    }

    /**
     * Auto-finalize if server deadline has passed (safe to call from Host polling).
     */
    public function finalizeIfDeadlineExpired(UndercoverRoom $room): ?array
    {
        $game = $room->games()->orderByDesc('game_number')->first();
        if (!$game || !in_array($game->current_phase, ['voting', 'revote'], true)) {
            return null;
        }

        $round = UndercoverRound::query()
            ->where('game_id', $game->id)
            ->where('status', 'active')
            ->first();

        if (!$round) {
            return null;
        }

        $activeAction = UndercoverAction::query()
            ->where('round_id', $round->id)
            ->where('action_type', 'voting_attempt')
            ->where('status', 'active')
            ->first();

        if (!$activeAction) {
            return null;
        }

        app(UndercoverBotService::class)->processPendingBotVotes($room, $game, $round, $activeAction);

        $eligibleVoters = array_map('intval', $activeAction->metadata['eligible_voter_ids'] ?? []);
        $votesCast = UndercoverVote::query()
            ->where('round_id', $round->id)
            ->where('attempt_number', (int) $round->voting_attempt)
            ->count();
        $allEligibleVoted = count($eligibleVoters) > 0 && $votesCast >= count($eligibleVoters);

        if (!$allEligibleVoted && (!$activeAction->deadline_at || now()->lessThan($activeAction->deadline_at))) {
            return null;
        }

        return $this->finalizeInternal($room);
    }

    /**
     * @return array<string, mixed>
     */
    protected function finalizeInternal(UndercoverRoom $room): array
    {
        return DB::transaction(function () use ($room): array {
            $lockedGame = UndercoverGame::query()
                ->where('room_id', $room->id)
                ->orderByDesc('game_number')
                ->lockForUpdate()
                ->firstOrFail();

            $round = UndercoverRound::query()
                ->where('game_id', $lockedGame->id)
                ->orderByDesc('round_number')
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($round->current_phase, ['voting', 'revote'], true)) {
                return [
                    'already_finalized' => true,
                    'current_phase' => $lockedGame->current_phase,
                    'attempt_number' => $round->voting_attempt,
                ];
            }

            $votingAction = UndercoverAction::query()
                ->where('round_id', $round->id)
                ->where('action_type', 'voting_attempt')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (!$votingAction) {
                return [
                    'already_finalized' => true,
                    'current_phase' => $lockedGame->current_phase,
                    'attempt_number' => $round->voting_attempt,
                ];
            }

            $attempt = (int) ($votingAction->metadata['attempt_number'] ?? $round->voting_attempt);
            $eligibleVoterIds = array_map('intval', $votingAction->metadata['eligible_voter_ids'] ?? []);
            $candidateIds = array_map('intval', $votingAction->metadata['candidate_ids'] ?? []);

            $votes = UndercoverVote::query()
                ->where('round_id', $round->id)
                ->where('attempt_number', $attempt)
                ->get();

            $allVoted = $votes->count() >= count($eligibleVoterIds);
            $deadlineReached = $votingAction->deadline_at && now()->greaterThanOrEqualTo($votingAction->deadline_at);

            if (!$allVoted && !$deadlineReached) {
                throw ValidationException::withMessages([
                    'voting' => ['Voting belum dapat ditutup sebelum seluruh pemilih mengirim suara atau batas waktu 60 detik berakhir.'],
                ]);
            }

            $tally = [];
            foreach ($candidateIds as $cid) {
                $tally[$cid] = 0;
            }
            foreach ($votes as $v) {
                $tid = (int) $v->target_participant_id;
                if (array_key_exists($tid, $tally)) {
                    $tally[$tid]++;
                }
            }

            $abstainCount = max(0, count($eligibleVoterIds) - $votes->count());
            $maxVotes = $tally !== [] ? max($tally) : 0;
            $topCandidates = $maxVotes > 0
                ? array_keys(array_filter($tally, fn (int $count) => $count === $maxVotes))
                : [];

            $now = now();
            $outcome = 'no_elimination';
            $selectedId = null;

            if ($maxVotes === 0) {
                $outcome = 'no_elimination';
                $nextPhase = 'ready_for_next_round';
            } elseif (count($topCandidates) === 1) {
                $outcome = 'selected';
                $selectedId = (int) $topCandidates[0];
                $nextPhase = 'ready_for_elimination';
            } elseif ($attempt === 1) {
                $outcome = 'tie';
                $nextPhase = 'revote';
            } else {
                $outcome = 'no_elimination';
                $nextPhase = 'ready_for_next_round';
            }

            $votingAction->update([
                'status' => 'resolved',
                'resolved_at' => $now,
                'metadata' => array_merge($votingAction->metadata ?? [], [
                    'tally' => $tally,
                    'votes_cast' => $votes->count(),
                    'abstain_count' => $abstainCount,
                    'outcome' => $outcome,
                    'selected_participant_id' => $selectedId,
                    'tied_participant_ids' => $topCandidates,
                ]),
            ]);

            if ($outcome === 'tie' && $attempt === 1) {
                $revoteDeadline = $now->copy()->addSeconds($this->defaultVotingDurationSeconds());

                UndercoverAction::query()->create([
                    'game_id' => $lockedGame->id,
                    'round_id' => $round->id,
                    'actor_participant_id' => null,
                    'action_type' => 'voting_attempt',
                    'status' => 'active',
                    'deadline_at' => $revoteDeadline,
                    'metadata' => [
                        'attempt_number' => 2,
                        'eligible_voter_ids' => $eligibleVoterIds,
                        'candidate_ids' => $topCandidates,
                    ],
                ]);

                $round->update([
                    'voting_attempt' => 2,
                    'current_phase' => 'revote',
                ]);
                $lockedGame->update(['current_phase' => 'revote']);

                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $lockedGame->id,
                    'round_id' => $round->id,
                    'event_type' => 'revote_started',
                    'visibility' => 'public',
                    'metadata' => [
                        'round_number' => $round->round_number,
                        'tied_participant_ids' => $topCandidates,
                        'deadline_at' => $revoteDeadline->toIso8601String(),
                    ],
                    'created_at' => $now,
                ]);
            } else {
                $roundUpdates = ['current_phase' => $nextPhase];
                if ($nextPhase === 'ready_for_next_round') {
                    $roundUpdates['status'] = 'completed';
                    $roundUpdates['completed_at'] = $now;
                }
                $round->update($roundUpdates);
                $lockedGame->update(['current_phase' => $nextPhase]);

                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $lockedGame->id,
                    'round_id' => $round->id,
                    'event_type' => 'voting_finalized',
                    'visibility' => 'public',
                    'metadata' => [
                        'round_number' => $round->round_number,
                        'attempt_number' => $attempt,
                        'outcome' => $outcome,
                        'selected_participant_id' => $selectedId,
                        'abstain_count' => $abstainCount,
                    ],
                    'created_at' => $now,
                ]);
            }

            return [
                'already_finalized' => false,
                'attempt_number' => $attempt,
                'outcome' => $outcome,
                'selected_participant_id' => $selectedId,
                'tied_participant_ids' => $topCandidates,
                'abstain_count' => $abstainCount,
                'current_phase' => $lockedGame->current_phase,
            ];
        });
    }

    /**
     * Player-safe voting payload (zero voter identities, zero live tallies).
     *
     * @return array<string, mixed>|null
     */
    public function buildPlayerVotingPayload(UndercoverGame $game, UndercoverGameParticipant $myParticipant): ?array
    {
        $round = UndercoverRound::query()
            ->where('game_id', $game->id)
            ->orderByDesc('round_number')
            ->first();

        if (!$round || !in_array($round->current_phase, ['voting', 'revote', 'ready_for_elimination', 'ready_for_next_round'], true)) {
            return null;
        }

        $participantsById = UndercoverGameParticipant::query()
            ->where('game_id', $game->id)
            ->get()
            ->keyBy('id');

        $activeAction = UndercoverAction::query()
            ->where('round_id', $round->id)
            ->where('action_type', 'voting_attempt')
            ->where('status', 'active')
            ->first();

        if ($activeAction) {
            $attempt = (int) ($activeAction->metadata['attempt_number'] ?? $round->voting_attempt);
            $eligibleVoters = array_map('intval', $activeAction->metadata['eligible_voter_ids'] ?? []);
            $candidateIds = array_map('intval', $activeAction->metadata['candidate_ids'] ?? []);

            $myVote = UndercoverVote::query()
                ->where('round_id', $round->id)
                ->where('attempt_number', $attempt)
                ->where('voter_participant_id', $myParticipant->id)
                ->first();

            $candidates = [];
            foreach ($candidateIds as $cid) {
                $p = $participantsById->get($cid);
                if (!$p) {
                    continue;
                }
                $candidates[] = [
                    'participant_id' => $cid,
                    'nickname' => $p->nickname_snapshot,
                    'is_self' => $cid === (int) $myParticipant->id,
                ];
            }

            $secondsRemaining = $activeAction->deadline_at
                ? max(0, now()->diffInSeconds($activeAction->deadline_at, false))
                : 0;

            return [
                'is_active' => true,
                'attempt_number' => $attempt,
                'is_revote' => $attempt === 2,
                'deadline_at' => $activeAction->deadline_at?->toIso8601String(),
                'seconds_remaining' => $secondsRemaining,
                'is_eligible_voter' => in_array((int) $myParticipant->id, $eligibleVoters, true),
                'has_voted' => $myVote !== null,
                'my_target_nickname' => $myVote ? $participantsById->get($myVote->target_participant_id)?->nickname_snapshot : null,
                'candidates' => $candidates,
                'outcome' => null,
            ];
        }

        // Latest resolved attempt for this round
        $resolvedAction = UndercoverAction::query()
            ->where('round_id', $round->id)
            ->where('action_type', 'voting_attempt')
            ->where('status', 'resolved')
            ->orderByDesc('id')
            ->first();

        if (!$resolvedAction) {
            return null;
        }

        $selectedId = $resolvedAction->metadata['selected_participant_id'] ?? null;

        return [
            'is_active' => false,
            'attempt_number' => (int) ($resolvedAction->metadata['attempt_number'] ?? $round->voting_attempt),
            'is_revote' => ((int) ($resolvedAction->metadata['attempt_number'] ?? 1)) === 2,
            'outcome' => $resolvedAction->metadata['outcome'] ?? null,
            'selected_nickname' => $selectedId ? $participantsById->get($selectedId)?->nickname_snapshot : null,
            'abstain_count' => (int) ($resolvedAction->metadata['abstain_count'] ?? 0),
        ];
    }

    /**
     * Host-only full voting inspection payload (all tallies, per-voter details, attempts).
     *
     * @return array<string, mixed>|null
     */
    public function buildHostVotingPayload(UndercoverRoom $room): ?array
    {
        $game = $room->games()->orderByDesc('game_number')->first();
        if (!$game || $game->status === 'setup') {
            return null;
        }

        $round = UndercoverRound::query()
            ->where('game_id', $game->id)
            ->orderByDesc('round_number')
            ->first();

        if (!$round) {
            return null;
        }

        $participantsById = UndercoverGameParticipant::query()
            ->where('game_id', $game->id)
            ->get()
            ->keyBy('id');

        $actions = UndercoverAction::query()
            ->where('round_id', $round->id)
            ->where('action_type', 'voting_attempt')
            ->orderBy('id')
            ->get();

        if ($actions->isEmpty()) {
            return null;
        }

        $attempts = $actions->map(function (UndercoverAction $act) use ($round, $participantsById): array {
            $attemptNo = (int) ($act->metadata['attempt_number'] ?? 1);
            $eligibleIds = array_map('intval', $act->metadata['eligible_voter_ids'] ?? []);
            $candidateIds = array_map('intval', $act->metadata['candidate_ids'] ?? []);

            $votes = UndercoverVote::query()
                ->where('round_id', $round->id)
                ->where('attempt_number', $attemptNo)
                ->get();

            $tally = [];
            foreach ($candidateIds as $cid) {
                $tally[$cid] = [
                    'participant_id' => $cid,
                    'nickname' => $participantsById->get($cid)?->nickname_snapshot ?? '-',
                    'votes' => 0,
                ];
            }

            $voterDetails = [];
            $votedIds = [];
            foreach ($votes as $v) {
                $vid = (int) $v->voter_participant_id;
                $tid = (int) $v->target_participant_id;
                $votedIds[] = $vid;
                if (isset($tally[$tid])) {
                    $tally[$tid]['votes']++;
                }
                $voterDetails[] = [
                    'voter' => $participantsById->get($vid)?->nickname_snapshot ?? '-',
                    'target' => $participantsById->get($tid)?->nickname_snapshot ?? '-',
                ];
            }

            $pendingVoters = [];
            foreach ($eligibleIds as $eid) {
                if (!in_array($eid, $votedIds, true)) {
                    $pendingVoters[] = $participantsById->get($eid)?->nickname_snapshot ?? '-';
                }
            }

            return [
                'attempt_number' => $attemptNo,
                'status' => $act->status,
                'deadline_at' => $act->deadline_at?->toIso8601String(),
                'seconds_remaining' => $act->status === 'active' && $act->deadline_at
                    ? max(0, now()->diffInSeconds($act->deadline_at, false))
                    : 0,
                'eligible_count' => count($eligibleIds),
                'votes_cast' => $votes->count(),
                'abstain_count' => max(0, count($eligibleIds) - $votes->count()),
                'pending_voters' => $pendingVoters,
                'tally' => array_values($tally),
                'voter_details' => $voterDetails,
                'outcome' => $act->metadata['outcome'] ?? null,
                'selected_nickname' => isset($act->metadata['selected_participant_id'])
                    ? $participantsById->get($act->metadata['selected_participant_id'])?->nickname_snapshot
                    : null,
            ];
        })->values()->all();

        return [
            'round_number' => $round->round_number,
            'current_phase' => $game->current_phase,
            'voting_attempt' => $round->voting_attempt,
            'attempts' => $attempts,
        ];
    }
}
