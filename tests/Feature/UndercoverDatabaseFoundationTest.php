<?php

namespace Tests\Feature;

use App\Models\Undercover\UndercoverAction;
use App\Models\Undercover\UndercoverElimination;
use App\Models\Undercover\UndercoverEventLog;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverGameResult;
use App\Models\Undercover\UndercoverGameRoleConfig;
use App\Models\Undercover\UndercoverGameScoreAward;
use App\Models\Undercover\UndercoverLover;
use App\Models\Undercover\UndercoverRoleAssignment;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomPlayer;
use App\Models\Undercover\UndercoverRoomScore;
use App\Models\Undercover\UndercoverRound;
use App\Models\Undercover\UndercoverVote;
use App\Models\Undercover\UndercoverWordPair;
use App\Repositories\Undercover\UndercoverGameRepository;
use App\Repositories\Undercover\UndercoverRoomRepository;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class UndercoverDatabaseFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private function createRoom(string $code = '900001'): UndercoverRoom
    {
        return UndercoverRoom::query()->create([
            'created_by_user_id' => null,
            'room_code' => $code,
            'status' => 'waiting',
            'last_activity_at' => now(),
        ]);
    }

    private function createRoomPlayer(UndercoverRoom $room, string $nickname, string $rawToken): UndercoverRoomPlayer
    {
        return UndercoverRoomPlayer::query()->create([
            'room_id' => $room->id,
            'user_id' => null,
            'nickname' => $nickname,
            'device_token_hash' => hash('sha256', $rawToken),
            'participation_status' => 'active',
            'joined_at' => now(),
            'last_activity_at' => now(),
        ]);
    }

    private function createWordPair(string $civ = 'Kopi', string $uc = 'Teh'): UndercoverWordPair
    {
        return UndercoverWordPair::query()->create([
            'civilian_word' => $civ,
            'undercover_word' => $uc,
            'category' => 'Minuman',
            'difficulty' => 'easy',
            'source_type' => 'built_in',
            'is_active' => true,
        ]);
    }

    private function createGame(UndercoverRoom $room, int $gameNumber, UndercoverWordPair $pair, int $totalPlayers = 4): UndercoverGame
    {
        return UndercoverGame::query()->create([
            'room_id' => $room->id,
            'game_number' => $gameNumber,
            'status' => 'active',
            'total_players' => $totalPlayers,
            'word_pair_id' => $pair->id,
            'word_selection_mode' => 'random',
            'civilian_word_snapshot' => $pair->civilian_word,
            'undercover_word_snapshot' => $pair->undercover_word,
            'word_category_snapshot' => $pair->category,
            'word_difficulty_snapshot' => $pair->difficulty,
            'word_source_snapshot' => $pair->source_type,
            'configuration_snapshot' => ['civilian' => 2, 'undercover' => 1, 'mr_white' => 1],
            'current_round_number' => 1,
            'current_phase' => 'clues',
            'started_at' => now(),
        ]);
    }

    public function test_room_creation_uniqueness_and_player_membership_work(): void
    {
        $room = $this->createRoom('900002');
        $p1 = $this->createRoomPlayer($room, 'Nadia', 'raw-token-1');
        $p2 = $this->createRoomPlayer($room, 'Bima', 'raw-token-2');

        $this->assertCount(2, $room->players);
        $this->assertArrayNotHasKey('device_token_hash', $p1->toArray());

        // Duplicate room code rejected
        $this->expectException(QueryException::class);
        $this->createRoom('900002');
    }

    public function test_room_player_nickname_uniqueness_and_departure_history(): void
    {
        $room = $this->createRoom('900003');
        $p1 = $this->createRoomPlayer($room, 'Tari', 'raw-token-3');

        $p1->update([
            'participation_status' => 'left',
            'left_at' => now(),
        ]);

        $this->assertNotNull(UndercoverRoomPlayer::query()->find($p1->id));

        $this->expectException(QueryException::class);
        $this->createRoomPlayer($room, 'Tari', 'raw-token-4');
    }

    public function test_room_score_uniqueness_and_persistence_across_games_and_departure(): void
    {
        $room = $this->createRoom('900004');
        $p1 = $this->createRoomPlayer($room, 'Dimas', 'raw-token-5');

        $repo = new UndercoverRoomRepository();
        $score = $repo->ensureRoomScore($room->id, $p1->id);
        $score->update(['total_score' => 6, 'games_played' => 1, 'games_won' => 1]);

        $p1->update(['participation_status' => 'left', 'left_at' => now()]);
        $this->assertSame(6, $p1->fresh()->roomScore->total_score);

        $this->expectException(QueryException::class);
        UndercoverRoomScore::query()->create([
            'room_id' => $room->id,
            'room_player_id' => $p1->id,
            'total_score' => 0,
        ]);
    }

    public function test_multiple_games_per_room_and_immutable_snapshots(): void
    {
        $room = $this->createRoom('900005');
        $pair1 = $this->createWordPair('Kopi', 'Teh');
        $pair2 = $this->createWordPair('Bus', 'Kereta');

        $game1 = $this->createGame($room, 1, $pair1, 4);
        $game2 = $this->createGame($room, 2, $pair2, 5);

        UndercoverGameRoleConfig::query()->create([
            'game_id' => $game1->id,
            'configuration_type' => 'base_role',
            'role_key' => 'civilian',
            'quantity' => 2,
        ]);

        // Editing source WordPair does not alter Game 1 snapshot
        $pair1->update(['civilian_word' => 'Matcha', 'undercover_word' => 'Coklat']);
        $this->assertSame('Kopi', $game1->fresh()->civilian_word_snapshot);
        $this->assertSame('Teh', $game1->fresh()->undercover_word_snapshot);
        $this->assertCount(2, $room->games);

        $gameRepo = new UndercoverGameRepository();
        $this->assertEqualsCanonicalizing([$pair1->id, $pair2->id], $gameRepo->usedWordPairIdsForRoom($room->id));

        // Duplicate game_number in same room rejected
        $this->expectException(QueryException::class);
        $this->createGame($room, 1, $pair2, 5);
    }

    public function test_word_pair_rejects_identical_normalized_words(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createWordPair('  Kopi ', 'kopi');
    }

    public function test_role_assignments_and_secret_serialization_isolation(): void
    {
        $room = $this->createRoom('900006');
        $pair = $this->createWordPair('Apel', 'Pir');
        $game = $this->createGame($room, 1, $pair, 3);

        $rp1 = $this->createRoomPlayer($room, 'Sinta', 'tok-1');
        $rp2 = $this->createRoomPlayer($room, 'Raka', 'tok-2');

        $gp1 = UndercoverGameParticipant::query()->create([
            'game_id' => $game->id,
            'room_player_id' => $rp1->id,
            'nickname_snapshot' => 'Sinta',
        ]);
        $gp2 = UndercoverGameParticipant::query()->create([
            'game_id' => $game->id,
            'room_player_id' => $rp2->id,
            'nickname_snapshot' => 'Raka',
        ]);

        $ra1 = UndercoverRoleAssignment::query()->create([
            'game_id' => $game->id,
            'game_participant_id' => $gp1->id,
            'base_role' => 'civilian',
            'special_role' => 'joy_fool',
            'assigned_word' => 'Apel',
        ]);
        $ra2 = UndercoverRoleAssignment::query()->create([
            'game_id' => $game->id,
            'game_participant_id' => $gp2->id,
            'base_role' => 'mr_white',
            'special_role' => null,
            'assigned_word' => null,
        ]);

        $this->assertNull($ra2->assigned_word);
        $this->assertArrayNotHasKey('assigned_word', $ra1->toArray());
        $this->assertArrayNotHasKey('base_role', $ra1->toArray());
        $this->assertArrayNotHasKey('civilian_word_snapshot', $game->toArray());

        // Duplicate assignment for same participant rejected
        $this->expectException(QueryException::class);
        UndercoverRoleAssignment::query()->create([
            'game_id' => $game->id,
            'game_participant_id' => $gp1->id,
            'base_role' => 'undercover',
            'assigned_word' => 'Pir',
        ]);
    }

    public function test_lovers_requires_two_different_participants_in_same_game_and_max_one_pair(): void
    {
        $room = $this->createRoom('900007');
        $pair = $this->createWordPair('Kucing', 'Anjing');
        $game1 = $this->createGame($room, 1, $pair, 4);
        $game2 = $this->createGame($room, 2, $pair, 4);

        $rp1 = $this->createRoomPlayer($room, 'Ayu', 'tok-a');
        $rp2 = $this->createRoomPlayer($room, 'Budi', 'tok-b');

        $gp1 = UndercoverGameParticipant::query()->create(['game_id' => $game1->id, 'room_player_id' => $rp1->id, 'nickname_snapshot' => 'Ayu']);
        $gp2 = UndercoverGameParticipant::query()->create(['game_id' => $game1->id, 'room_player_id' => $rp2->id, 'nickname_snapshot' => 'Budi']);
        $gpOtherGame = UndercoverGameParticipant::query()->create(['game_id' => $game2->id, 'room_player_id' => $rp2->id, 'nickname_snapshot' => 'Budi']);

        // Self-pair rejected
        try {
            UndercoverLover::query()->create([
                'game_id' => $game1->id,
                'first_participant_id' => $gp1->id,
                'second_participant_id' => $gp1->id,
            ]);
            $this->fail('Expected InvalidArgumentException for identical Lovers.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('different', $e->getMessage());
        }

        // Cross-game pair rejected
        try {
            UndercoverLover::query()->create([
                'game_id' => $game1->id,
                'first_participant_id' => $gp1->id,
                'second_participant_id' => $gpOtherGame->id,
            ]);
            $this->fail('Expected InvalidArgumentException for cross-game Lovers.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same game', $e->getMessage());
        }

        $lover = UndercoverLover::query()->create([
            'game_id' => $game1->id,
            'first_participant_id' => $gp1->id,
            'second_participant_id' => $gp2->id,
        ]);
        $this->assertSame('active', $lover->status);

        // Second Lovers pair in same game rejected
        $this->expectException(QueryException::class);
        UndercoverLover::query()->create([
            'game_id' => $game1->id,
            'first_participant_id' => $gp2->id,
            'second_participant_id' => $gp1->id,
        ]);
    }

    public function test_rounds_votes_eliminations_actions_results_and_score_awards(): void
    {
        $room = $this->createRoom('900008');
        $pair = $this->createWordPair('Gitar', 'Biola');
        $game = $this->createGame($room, 1, $pair, 4);

        $rp1 = $this->createRoomPlayer($room, 'Cici', 'tok-c');
        $rp2 = $this->createRoomPlayer($room, 'Deni', 'tok-d');

        $gp1 = UndercoverGameParticipant::query()->create(['game_id' => $game->id, 'room_player_id' => $rp1->id, 'nickname_snapshot' => 'Cici']);
        $gp2 = UndercoverGameParticipant::query()->create(['game_id' => $game->id, 'room_player_id' => $rp2->id, 'nickname_snapshot' => 'Deni']);

        $round = UndercoverRound::query()->create([
            'game_id' => $game->id,
            'round_number' => 1,
            'status' => 'active',
            'current_phase' => 'voting',
            'speaking_order' => [$gp1->id, $gp2->id],
            'voting_attempt' => 1,
        ]);

        // Self-voting rejected
        try {
            UndercoverVote::query()->create([
                'game_id' => $game->id,
                'round_id' => $round->id,
                'attempt_number' => 1,
                'voter_participant_id' => $gp1->id,
                'target_participant_id' => $gp1->id,
                'submitted_at' => now(),
            ]);
            $this->fail('Expected InvalidArgumentException for self-vote.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Self-voting', $e->getMessage());
        }

        // Attempt 1 & Revote Attempt 2 preserved
        UndercoverVote::query()->create([
            'game_id' => $game->id,
            'round_id' => $round->id,
            'attempt_number' => 1,
            'voter_participant_id' => $gp1->id,
            'target_participant_id' => $gp2->id,
            'submitted_at' => now(),
        ]);
        UndercoverVote::query()->create([
            'game_id' => $game->id,
            'round_id' => $round->id,
            'attempt_number' => 2,
            'voter_participant_id' => $gp1->id,
            'target_participant_id' => $gp2->id,
            'submitted_at' => now(),
        ]);
        $this->assertCount(2, $round->votes);

        // Revenger action + Elimination + Result + ScoreAward + EventLog
        $action = UndercoverAction::query()->create([
            'game_id' => $game->id,
            'round_id' => $round->id,
            'actor_participant_id' => $gp2->id,
            'action_type' => 'revenger_retaliation',
            'target_participant_id' => $gp1->id,
            'status' => 'resolved',
            'resolved_at' => now(),
        ]);

        $elim = UndercoverElimination::query()->create([
            'game_id' => $game->id,
            'round_id' => $round->id,
            'participant_id' => $gp2->id,
            'elimination_cause' => 'vote',
            'elimination_sequence' => 1,
            'is_direct_vote_elimination' => true,
            'joy_fool_bonus_eligible' => false,
            'created_at' => now(),
        ]);
        $this->assertSame('vote', $elim->elimination_cause);
        $this->assertSame('revenger_retaliation', $action->action_type);

        $result = UndercoverGameResult::query()->create([
            'game_id' => $game->id,
            'result_type' => 'civilian_win',
            'winning_factions' => ['civilian'],
            'winner_participant_ids' => [$gp1->id],
            'final_round' => 1,
            'completed_at' => now(),
        ]);
        $game->update(['winning_result_id' => $result->id, 'status' => 'completed']);

        $award = UndercoverGameScoreAward::query()->create([
            'game_id' => $game->id,
            'game_participant_id' => $gp1->id,
            'room_player_id' => $rp1->id,
            'base_points' => 2,
            'joy_fool_bonus' => 4,
            'total_points' => 6,
            'result_type' => 'civilian_win',
            'awarded_at' => now(),
            'created_at' => now(),
        ]);
        $this->assertSame(6, $award->total_points);

        $log = (new UndercoverGameRepository())->logEvent([
            'room_id' => $room->id,
            'game_id' => $game->id,
            'round_id' => $round->id,
            'event_type' => 'game_completed',
            'visibility' => 'public',
            'metadata' => ['result_type' => 'civilian_win'],
            'created_at' => now(),
        ]);
        $this->assertSame('public', $log->visibility);

        // Deleting Room cascades cleanly
        $roomId = $room->id;
        $room->delete();
        $this->assertNull(UndercoverRoom::query()->find($roomId));
        $this->assertNull(UndercoverGame::query()->find($game->id));
    }

    public function test_database_triggers_enforce_self_vote_and_lovers_integrity_even_when_bypassing_eloquent(): void
    {
        $room = $this->createRoom('900009');
        $pair = $this->createWordPair('Pena', 'Pensil');
        $game1 = $this->createGame($room, 1, $pair, 4);
        $game2 = $this->createGame($room, 2, $pair, 4);

        $rp1 = $this->createRoomPlayer($room, 'Eka', 'tok-e');
        $rp2 = $this->createRoomPlayer($room, 'Fajar', 'tok-f');

        $gp1 = UndercoverGameParticipant::query()->create(['game_id' => $game1->id, 'room_player_id' => $rp1->id, 'nickname_snapshot' => 'Eka']);
        $gp2 = UndercoverGameParticipant::query()->create(['game_id' => $game1->id, 'room_player_id' => $rp2->id, 'nickname_snapshot' => 'Fajar']);
        $gpOther = UndercoverGameParticipant::query()->create(['game_id' => $game2->id, 'room_player_id' => $rp2->id, 'nickname_snapshot' => 'Fajar']);

        $round = UndercoverRound::query()->create([
            'game_id' => $game1->id,
            'round_number' => 1,
            'status' => 'active',
            'current_phase' => 'voting',
            'speaking_order' => [$gp1->id, $gp2->id],
            'voting_attempt' => 1,
        ]);

        // Raw DB::table self-vote rejected by trigger
        try {
            DB::table('undercover_votes')->insert([
                'game_id' => $game1->id,
                'round_id' => $round->id,
                'attempt_number' => 1,
                'voter_participant_id' => $gp1->id,
                'target_participant_id' => $gp1->id,
                'submitted_at' => now(),
            ]);
            $this->fail('Expected QueryException for raw DB self-vote.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Self-voting is not allowed', $e->getMessage());
        }

        // Raw DB::table cross-game Lovers rejected by trigger
        try {
            DB::table('undercover_lovers')->insert([
                'game_id' => $game1->id,
                'first_participant_id' => $gp1->id,
                'second_participant_id' => $gpOther->id,
                'status' => 'active',
            ]);
            $this->fail('Expected QueryException for raw DB cross-game Lovers.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('same game', $e->getMessage());
        }

        // Valid insert, then raw DB::table update to cross-game participant rejected by trigger
        $loverId = DB::table('undercover_lovers')->insertGetId([
            'game_id' => $game1->id,
            'first_participant_id' => $gp1->id,
            'second_participant_id' => $gp2->id,
            'status' => 'active',
        ]);

        $this->expectException(QueryException::class);
        DB::table('undercover_lovers')
            ->where('id', $loverId)
            ->update(['second_participant_id' => $gpOther->id]);
    }
}
