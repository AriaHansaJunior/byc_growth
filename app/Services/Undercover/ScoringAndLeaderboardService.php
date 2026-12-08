<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverGameResult;
use App\Models\Undercover\UndercoverGameScoreAward;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomScore;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScoringAndLeaderboardService
{
    public const BASE_POINTS = [
        'civilian' => 2,
        'undercover' => 10,
        'mr_white' => 6,
    ];

    public const CROSS_FACTION_LOVERS_POINTS = 8;

    public const JOY_FOOL_BONUS = 4;

    public function __construct(
        protected RoomCreationService $roomCreationService,
        protected UndercoverGameRepository $games
    ) {
    }

    /**
     * Finalize per-game score awards and atomically accumulate into room scores.
     * Idempotent under concurrent Host requests.
     *
     * @return array<string, mixed>
     */
    public function finalizeGameScoring(User $host, UndercoverRoom $room, ?UndercoverGame $targetGame = null): array
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        return DB::transaction(function () use ($room, $targetGame): array {
            $lockedRoom = UndercoverRoom::query()
                ->whereKey($room->id)
                ->lockForUpdate()
                ->firstOrFail();

            $gameQuery = UndercoverGame::query()->where('room_id', $lockedRoom->id);
            if ($targetGame !== null) {
                $gameQuery->whereKey($targetGame->id);
            } else {
                $gameQuery->orderByDesc('game_number');
            }

            $lockedGame = $gameQuery->lockForUpdate()->first();

            if (!$lockedGame) {
                throw ValidationException::withMessages([
                    'game' => ['Game tidak ditemukan untuk Room ini.'],
                ]);
            }

            if ($lockedGame->status !== 'completed' || !$lockedGame->winning_result_id) {
                throw ValidationException::withMessages([
                    'scoring' => ['Skor hanya dapat difinalisasi setelah Game memiliki hasil akhir (completed).'],
                ]);
            }

            $result = UndercoverGameResult::query()
                ->whereKey($lockedGame->winning_result_id)
                ->lockForUpdate()
                ->firstOrFail();

            $alreadyAwarded = UndercoverGameScoreAward::query()
                ->where('game_id', $lockedGame->id)
                ->lockForUpdate()
                ->exists();

            if ($alreadyAwarded) {
                return $this->buildHostScoringPayload($lockedRoom, $lockedGame);
            }

            $participants = UndercoverGameParticipant::query()
                ->with(['roleAssignment', 'elimination'])
                ->where('game_id', $lockedGame->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $winnerParticipantIds = array_map('intval', $result->winner_participant_ids ?? []);
            $winningFactions = $result->winning_factions ?? [];
            $isCrossFactionLoversVictory = $this->isCrossFactionLoversResult($result);
            $now = now();

            foreach ($participants as $participant) {
                $baseRole = $participant->roleAssignment?->base_role;

                if ($isCrossFactionLoversVictory) {
                    $isWinner = in_array((int) $participant->id, $winnerParticipantIds, true);
                    $basePoints = $isWinner ? self::CROSS_FACTION_LOVERS_POINTS : 0;
                    // 1-modifier-per-player rule: Lovers cannot also be Joy Fool, so joy_fool_bonus is strictly 0 for Lovers winners.
                    $joyFoolBonus = $isWinner
                        ? 0
                        : (($participant->elimination && (bool) $participant->elimination->joy_fool_bonus_eligible)
                            ? self::JOY_FOOL_BONUS
                            : 0);
                    $awardClassification = $isWinner ? 'Cross-Faction Lovers' : ($baseRole ?? '-');
                } else {
                    $isWinner = in_array((int) $participant->id, $winnerParticipantIds, true)
                        && $baseRole !== null
                        && in_array($baseRole, $winningFactions, true);
                    $basePoints = $isWinner ? (self::BASE_POINTS[$baseRole] ?? 0) : 0;
                    $joyFoolBonus = ($participant->elimination && (bool) $participant->elimination->joy_fool_bonus_eligible)
                        ? self::JOY_FOOL_BONUS
                        : 0;
                    $awardClassification = $baseRole ?? '-';
                }
                $totalPoints = $basePoints + $joyFoolBonus;

                UndercoverGameScoreAward::query()->create([
                    'game_id' => $lockedGame->id,
                    'game_participant_id' => $participant->id,
                    'room_player_id' => $participant->room_player_id,
                    'base_points' => $basePoints,
                    'joy_fool_bonus' => $joyFoolBonus,
                    'total_points' => $totalPoints,
                    'result_type' => $result->result_type,
                    'award_classification' => $awardClassification,
                    'awarded_at' => $now,
                    'created_at' => $now,
                ]);

                $roomScore = UndercoverRoomScore::query()
                    ->where('room_id', $lockedRoom->id)
                    ->where('room_player_id', $participant->room_player_id)
                    ->lockForUpdate()
                    ->first();

                if (!$roomScore) {
                    $roomScore = UndercoverRoomScore::query()->create([
                        'room_id' => $lockedRoom->id,
                        'room_player_id' => $participant->room_player_id,
                        'total_score' => 0,
                        'games_played' => 0,
                        'games_won' => 0,
                        'joy_fool_bonus_total' => 0,
                    ]);
                    $roomScore = UndercoverRoomScore::query()
                        ->whereKey($roomScore->id)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                $roomScore->update([
                    'total_score' => (int) $roomScore->total_score + $totalPoints,
                    'games_played' => (int) $roomScore->games_played + 1,
                    'games_won' => (int) $roomScore->games_won + ($isWinner ? 1 : 0),
                    'joy_fool_bonus_total' => (int) $roomScore->joy_fool_bonus_total + $joyFoolBonus,
                ]);
            }

            $this->games->logEvent([
                'room_id' => $lockedRoom->id,
                'game_id' => $lockedGame->id,
                'round_id' => null,
                'actor_participant_id' => null,
                'event_type' => 'game_scoring_finalized',
                'visibility' => 'public',
                'metadata' => [
                    'game_number' => $lockedGame->game_number,
                    'result_type' => $result->result_type,
                    'awards_count' => $participants->count(),
                ],
                'created_at' => $now,
            ]);

            return $this->buildHostScoringPayload($lockedRoom, $lockedGame);
        });
    }

    /**
     * Build Room-isolated cumulative leaderboard with competition ranking (equal scores share rank).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildRoomLeaderboard(UndercoverRoom $room): array
    {
        $rows = UndercoverRoomScore::query()
            ->with('roomPlayer')
            ->where('room_id', $room->id)
            ->orderByDesc('total_score')
            ->get();

        $leaderboard = [];
        $currentRank = 0;
        $prevScore = null;

        foreach ($rows as $index => $row) {
            $score = (int) $row->total_score;
            if ($prevScore === null || $score !== $prevScore) {
                $currentRank = $index + 1;
                $prevScore = $score;
            }

            $leaderboard[] = [
                'rank' => $currentRank,
                'room_player_id' => (int) $row->room_player_id,
                'nickname' => $row->roomPlayer?->nickname ?? 'Unknown',
                'participation_status' => $row->roomPlayer?->participation_status ?? 'unknown',
                'total_score' => $score,
                'games_played' => (int) $row->games_played,
                'games_won' => (int) $row->games_won,
                'joy_fool_bonus_total' => (int) $row->joy_fool_bonus_total,
            ];
        }

        return $leaderboard;
    }

    /**
     * Build player-safe Final Results & Room Leaderboard payload.
     *
     * @return array<string, mixed>
     */
    public function buildPlayerScoringPayload(
        UndercoverRoom $room,
        UndercoverGame $game,
        UndercoverGameParticipant $myParticipant
    ): array {
        $leaderboard = $this->buildRoomLeaderboard($room);
        $myRoomScore = collect($leaderboard)->firstWhere('room_player_id', (int) $myParticipant->room_player_id);

        if ($game->status !== 'completed' || !$game->winning_result_id) {
            return [
                'scoring_status' => 'not_ready',
                'specification_gap' => null,
                'my_award' => null,
                'game_awards' => [],
                'my_room_score' => $myRoomScore,
                'leaderboard' => $leaderboard,
            ];
        }

        $result = UndercoverGameResult::query()->find($game->winning_result_id);
        $awards = $this->formatGameAwards($game, $result);
        $myAward = collect($awards)->firstWhere('game_participant_id', (int) $myParticipant->id);

        return [
            'scoring_status' => $awards !== [] ? 'finalized' : 'pending_finalization',
            'specification_gap' => null,
            'my_award' => $myAward,
            'game_awards' => $awards,
            'my_room_score' => $myRoomScore,
            'leaderboard' => $leaderboard,
        ];
    }

    /**
     * Build full Host-visibility scoring, awards, leaderboard, and room score history payload.
     *
     * @return array<string, mixed>
     */
    public function buildHostScoringPayload(UndercoverRoom $room, ?UndercoverGame $game = null): array
    {
        $game ??= $room->games()->orderByDesc('game_number')->first();
        $leaderboard = $this->buildRoomLeaderboard($room);
        $history = $this->buildRoomScoreHistory($room);

        if (!$game || $game->status !== 'completed' || !$game->winning_result_id) {
            return [
                'scoring_status' => 'not_ready',
                'specification_gap' => null,
                'game_awards' => [],
                'leaderboard' => $leaderboard,
                'room_score_history' => $history,
            ];
        }

        $result = UndercoverGameResult::query()->find($game->winning_result_id);
        $awards = $this->formatGameAwards($game, $result);

        return [
            'scoring_status' => $awards !== [] ? 'finalized' : 'pending_finalization',
            'specification_gap' => null,
            'game_awards' => $awards,
            'leaderboard' => $leaderboard,
            'room_score_history' => $history,
        ];
    }

    protected function isCrossFactionLoversResult(UndercoverGameResult $result): bool
    {
        return $result->result_type === 'lovers_third_faction_victory'
            || in_array('lovers', $result->winning_factions ?? [], true);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function formatGameAwards(UndercoverGame $game, ?UndercoverGameResult $result): array
    {
        $winnerIds = array_map('intval', $result?->winner_participant_ids ?? []);

        return UndercoverGameScoreAward::query()
            ->with(['gameParticipant.roleAssignment'])
            ->where('game_id', $game->id)
            ->orderByDesc('total_points')
            ->orderBy('id')
            ->get()
            ->map(function (UndercoverGameScoreAward $award) use ($winnerIds): array {
                $participant = $award->gameParticipant;
                $isWinner = in_array((int) $award->game_participant_id, $winnerIds, true);
                $baseRole = $participant?->roleAssignment?->base_role;
                $classification = $award->award_classification ?? (
                    ($award->result_type === 'lovers_third_faction_victory' && $isWinner)
                        ? 'Cross-Faction Lovers'
                        : ($baseRole ?? '-')
                );

                return [
                    'game_participant_id' => (int) $award->game_participant_id,
                    'room_player_id' => (int) $award->room_player_id,
                    'nickname' => $participant?->nickname_snapshot ?? 'Unknown',
                    'base_role' => $baseRole,
                    'special_role' => $participant?->roleAssignment?->special_role,
                    'award_classification' => $classification,
                    'is_winner' => $isWinner,
                    'base_points' => (int) $award->base_points,
                    'joy_fool_bonus' => (int) $award->joy_fool_bonus,
                    'total_points' => (int) $award->total_points,
                    'result_type' => $award->result_type,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildRoomScoreHistory(UndercoverRoom $room): array
    {
        $games = UndercoverGame::query()
            ->where('room_id', $room->id)
            ->where('status', 'completed')
            ->orderByDesc('game_number')
            ->get();

        $history = [];
        foreach ($games as $g) {
            $awards = UndercoverGameScoreAward::query()
                ->with('gameParticipant')
                ->where('game_id', $g->id)
                ->orderByDesc('total_points')
                ->orderBy('id')
                ->get();

            if ($awards->isEmpty()) {
                continue;
            }

            $history[] = [
                'game_id' => $g->id,
                'game_number' => (int) $g->game_number,
                'result_type' => $awards->first()->result_type,
                'awards' => $awards->map(fn (UndercoverGameScoreAward $a): array => [
                    'nickname' => $a->gameParticipant?->nickname_snapshot ?? 'Unknown',
                    'base_points' => (int) $a->base_points,
                    'joy_fool_bonus' => (int) $a->joy_fool_bonus,
                    'total_points' => (int) $a->total_points,
                ])->values()->all(),
            ];
        }

        return $history;
    }
}
