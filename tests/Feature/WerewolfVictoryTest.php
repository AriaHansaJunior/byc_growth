<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfParticipantRepository;
use App\Services\Werewolf\WerewolfVictoryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfVictoryTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S12',
            'username' => 'ww_s12_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s12_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => ['games'],
        ]);
    }

    private function setupActiveRoom(string $code, array $roleDist, array $optional): array
    {
        $admin = $this->createAdmin();
        $capacity = array_sum($roleDist);

        $room = WerewolfRoom::create([
            'room_code' => $code,
            'player_capacity' => $capacity,
            'joined_players_count' => 0,
            'status' => WerewolfRoom::STATUS_WAITING,
            'role_distribution' => $roleDist,
            'enabled_optional_roles' => $optional,
            'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
            'current_phase' => 'lobby',
            'current_round' => 0,
            'state_version' => 1,
        ]);

        $tokens = [];
        for ($i = 1; $i <= $capacity; $i++) {
            $this->flushHeaders();
            $res = $this->postJson('/game-center/werewolf/join', [
                'room_code' => $code,
                'nickname' => "VicP{$i}",
            ])->assertStatus(200);
            $tokens["VicP{$i}"] = $res->json('device_token');
        }

        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(200);
        Auth::guard('admin')->logout();

        foreach ($tokens as $token) {
            $this->withHeaders(['X-Werewolf-Device-Token' => $token])
                ->postJson("/game-center/werewolf/rooms/{$code}/my-role/confirm")
                ->assertStatus(200);
        }

        $assignments = WerewolfRoleAssignment::where('room_id', $room->id)->with('participant')->get();
        $byRole = [];
        foreach ($assignments as $a) {
            $byRole[$a->original_role][] = $a->participant;
        }

        return [
            'admin' => $admin,
            'room' => $room->fresh(),
            'tokens' => $tokens,
            'byRole' => $byRole,
        ];
    }

    private function pairCrossFactionLovers(WerewolfRoom $room, WerewolfParticipant $a, WerewolfParticipant $b): WerewolfLover
    {
        $repo = new WerewolfParticipantRepository();
        $pair = $repo->createLoverPair($room, $a, $b);
        $a->update(['current_faction' => 'lovers']);
        $b->update(['current_faction' => 'lovers']);

        return $pair;
    }

    public function test_third_faction_victory_priority_and_same_faction_lovers_exclusion(): void
    {
        $setup = $this->setupActiveRoom('818818', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'cupid' => 1,
        ], ['cupid']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];
        /** @var WerewolfParticipant $v2 */
        $v2 = $byRole['villager'][1];
        /** @var WerewolfParticipant $cupid */
        $cupid = $byRole['cupid'][0];

        // Add a spectator to confirm spectators never affect victory counts
        WerewolfParticipant::create([
            'room_id' => $room->id,
            'nickname' => 'SpecWatcher',
            'participant_type' => WerewolfParticipant::TYPE_SPECTATOR,
            'participation_status' => WerewolfParticipant::STATUS_ALIVE,
            'connection_status' => WerewolfParticipant::CONN_CONNECTED,
            'device_token_hash' => hash('sha256', 'spec-token-818'),
        ]);

        // Cross-faction Lovers: v1 (Good) + wolf (Evil) -> both become current_faction = 'lovers'
        $this->pairCrossFactionLovers($room, $v1, $wolf);

        $victoryService = app(WerewolfVictoryService::class);

        // With 7 living players, no winner yet (Evil count is 0, but Third Faction Wolf is an active threat!)
        $this->assertNull($victoryService->evaluateVictory($room->fresh()));

        // Eliminate everyone except the 2 cross-faction Lovers -> Priority 1 Third Faction wins!
        WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->whereNotIn('id', [$v1->id, $wolf->id])
            ->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);

        $eval = $victoryService->evaluateVictory($room->fresh());
        $this->assertNotNull($eval);
        $this->assertSame('lovers', $eval['winning_faction']);
        $this->assertSame('third_faction_final_two', $eval['victory_condition']);
        $expectedIds = [$v1->id, $wolf->id];
        sort($expectedIds);
        $this->assertSame($expectedIds, $eval['winner_participant_ids']);

        // Unrelated pair of 2 living players (v2 + cupid) must NOT trigger Lovers victory
        $v1->refresh()->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $wolf->refresh()->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $v2->refresh()->update(['participation_status' => WerewolfParticipant::STATUS_ALIVE]);
        $cupid->refresh()->update(['participation_status' => WerewolfParticipant::STATUS_ALIVE]);

        $evalGood = $victoryService->evaluateVictory($room->fresh());
        $this->assertNotNull($evalGood);
        $this->assertSame('good', $evalGood['winning_faction']);

        // Good + Good Lovers pair does NOT trigger Third Faction victory
        $repo2 = new WerewolfParticipantRepository();
        WerewolfLover::where('room_id', $room->id)->delete();
        $repo2->createLoverPair($room, $v2, $cupid);
        $evalGoodCouple = $victoryService->evaluateVictory($room->fresh());
        $this->assertSame('good', $evalGoodCouple['winning_faction']);
    }

    public function test_oq17_third_faction_active_killing_threat_vs_sorcerer_and_consumed_witch(): void
    {
        $setup = $this->setupActiveRoom('828828', [
            'werewolf' => 1,
            'alpha_wolf' => 1,
            'sorcerer' => 1,
            'villager' => 1,
            'seer' => 2,
            'doctor' => 1,
            'witch' => 1,
        ], ['alpha_wolf', 'sorcerer', 'witch']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $alpha */
        $alpha = $byRole['alpha_wolf'][0];
        /** @var WerewolfParticipant $sorcerer */
        $sorcerer = $byRole['sorcerer'][0];
        /** @var WerewolfParticipant $witch */
        $witch = $byRole['witch'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];

        $victoryService = app(WerewolfVictoryService::class);

        // Eliminate regular wolf so only Alpha Wolf + Sorcerer remain as Evil roles
        $wolf->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);

        // Case A: Cross-faction Alpha Wolf + Villager Lovers -> living_evil_count = 0, but Alpha is active threat -> Good MUST NOT win
        $pair1 = $this->pairCrossFactionLovers($room, $v1, $alpha);
        $sorcerer->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);

        $summary = $victoryService->getVictorySummary($room->fresh());
        $this->assertSame(0, $summary['living_evil_count']);
        $this->assertSame(1, $summary['third_faction_killing_threats_count']);
        $this->assertNull($victoryService->evaluateVictory($room->fresh()));

        // Case B: Eliminate Alpha+v1 pair, revive Sorcerer and pair Sorcerer + Witch (with Witch Death Potion USED)
        $alpha->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $v1->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $pair1->update(['status' => WerewolfLover::STATUS_DECEASED]);

        $sorcerer->update(['participation_status' => WerewolfParticipant::STATUS_ALIVE, 'current_faction' => 'evil']);
        $witchAssignment = WerewolfRoleAssignment::where('participant_id', $witch->id)->firstOrFail();

        // Unused Witch Death Potion in Third Faction IS an active threat -> blocks Good victory
        $this->pairCrossFactionLovers($room, $witch, $sorcerer);
        $summaryUnused = $victoryService->getVictorySummary($room->fresh());
        $this->assertSame(0, $summaryUnused['living_evil_count']);
        $this->assertSame(1, $summaryUnused['third_faction_killing_threats_count']);
        $this->assertNull($victoryService->evaluateVictory($room->fresh()));

        // Once Witch Death Potion is consumed, Sorcerer (inspection only) + consumed Witch = 0 threats -> Good wins!
        $witchAssignment->update(['role_state' => ['heal_potion_used' => false, 'poison_potion_used' => true]]);
        $summaryUsed = $victoryService->getVictorySummary($room->fresh());
        $this->assertSame(0, $summaryUsed['third_faction_killing_threats_count']);
        $eval = $victoryService->evaluateVictory($room->fresh());
        $this->assertSame('good', $eval['winning_faction']);
    }

    public function test_evil_parity_victory_excludes_third_faction_and_uncovered_zero_zero_stays_unresolved(): void
    {
        $setup = $this->setupActiveRoom('838838', [
            'werewolf' => 1,
            'sorcerer' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
        ], ['sorcerer']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $sorcerer */
        $sorcerer = $byRole['sorcerer'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];
        /** @var WerewolfParticipant $v2 */
        $v2 = $byRole['villager'][1];

        $victoryService = app(WerewolfVictoryService::class);

        // Pair Sorcerer (Evil) + v1 (Good) -> both leave Good/Evil into Third Faction
        $this->pairCrossFactionLovers($room, $v1, $sorcerer);

        // Leave: wolf (1 Evil), v2 (1 Good), v1+sorcerer (2 Lovers) -> Evil (1) >= Good (1) -> Evil wins!
        WerewolfParticipant::where('room_id', $room->id)
            ->players()
            ->whereNotIn('id', [$wolf->id, $v2->id, $v1->id, $sorcerer->id])
            ->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);

        $evalEvil = $victoryService->evaluateVictory($room->fresh());
        $this->assertSame('evil', $evalEvil['winning_faction']);

        // If 0 Good and 0 Evil remain (e.g. >2 living or 0 living), uncovered edge case remains unresolved (null)
        $wolf->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $v2->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $v1->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $sorcerer->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $this->assertNull($victoryService->evaluateVictory($room->fresh()));
    }

    public function test_resolution_integration_completion_persistence_post_completion_blocking_and_privacy(): void
    {
        $setup = $this->setupActiveRoom('848848', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'hunter' => 1,
        ], ['hunter']);

        /** @var User $admin */
        $admin = $setup['admin'];
        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $hunter */
        $hunter = $byRole['hunter'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];

        // Night 1 Resolution targets Hunter -> Hunter must retaliate BEFORE victory is evaluated
        $stateData = $room->state_data ?? [];
        $stateData['night_resolution'][1] = [
            'werewolf_victim_id' => $hunter->id,
            'alpha_converted' => false,
            'doctor_protected_id' => $doctor->id,
            'witch_healed_id' => null,
            'witch_poisoned_id' => null,
            'prevented_by_doctor' => false,
            'prevented_by_witch_heal' => false,
            'pending_eliminations' => [$hunter->id],
        ];
        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_NIGHT_RESOLUTION,
            'current_round' => 1,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData,
        ]);

        // Poll triggers awaiting_hunter -> game MUST remain active (no premature victory)
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->getJson('/game-center/werewolf/rooms/848848/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.status', WerewolfRoom::STATUS_ACTIVE)
            ->assertJsonPath('private_turn.action_mode', 'hunter_retaliation');

        // Hunter retaliates against the last Werewolf -> Good wins immediately, game completes!
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->postJson('/game-center/werewolf/rooms/848848/actions/hunter', ['target_participant_id' => $wolf->id])
            ->assertStatus(200)
            ->assertJsonPath('room.status', WerewolfRoom::STATUS_COMPLETED)
            ->assertJsonPath('room.winning_faction', 'good')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_RESOLUTION)
            ->assertJsonPath('game_result.winning_faction', 'good');

        $completedRoom = $room->fresh();
        $this->assertSame(WerewolfRoom::STATUS_COMPLETED, $completedRoom->status);
        $this->assertSame('good', $completedRoom->winning_faction);
        $this->assertNotNull($completedRoom->completed_at);
        $this->assertSame('all_evil_and_threats_eliminated', $completedRoom->result_summary['victory_condition'] ?? null);

        // Repeated polling preserves exact state_version and does NOT duplicate game_completed event
        $versionAtCompletion = (int) $completedRoom->state_version;
        $pollRes = $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->getJson('/game-center/werewolf/rooms/848848/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.status', WerewolfRoom::STATUS_COMPLETED)
            ->assertJsonPath('room.state_version', $versionAtCompletion)
            ->assertJsonPath('game_result.winning_faction', 'good');

        // Privacy check: game_result participants expose only nickname & participation_status (no roles/factions)
        $firstParticipant = $pollRes->json('game_result.participants.0');
        $this->assertArrayHasKey('nickname', $firstParticipant);
        $this->assertArrayHasKey('participation_status', $firstParticipant);
        $this->assertArrayNotHasKey('original_role', $firstParticipant);
        $this->assertArrayNotHasKey('current_faction', $firstParticipant);

        $this->assertSame(1, WerewolfEventLog::where('room_id', $room->id)->where('event_type', 'game_completed')->count());

        // Post-completion security: all gameplay endpoints & admin phase advancement are rejected
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->postJson('/game-center/werewolf/rooms/848848/actions/day-vote', ['target_participant_id' => $doctor->id])
            ->assertStatus(422);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/848848/actions/werewolf', ['target_participant_id' => $v1->id])
            ->assertStatus(422);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->postJson('/game-center/werewolf/rooms/848848/actions/hunter', ['target_participant_id' => $v1->id])
            ->assertStatus(422);

        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/skip")
            ->assertStatus(422);
        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/pause")
            ->assertStatus(422);
    }
}
