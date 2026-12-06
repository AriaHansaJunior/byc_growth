<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfRoleAssignmentTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(array $permissions = ['games']): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S6',
            'username' => 'ww_s6_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s6_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => $permissions,
        ]);
    }

    private function createConfiguredRoom(string $code, array $roleDist, array $optional = []): WerewolfRoom
    {
        $capacity = array_sum($roleDist);

        return WerewolfRoom::create([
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
    }

    private function joinGuests(WerewolfRoom $room, int $count): array
    {
        $tokens = [];
        for ($i = 1; $i <= $count; $i++) {
            $res = $this->postJson('/game-center/werewolf/join', [
                'room_code' => $room->room_code,
                'nickname' => "Player{$i}",
            ])->assertStatus(200);

            $tokens["Player{$i}"] = $res->json('device_token');
        }

        return $tokens;
    }

    public function test_admin_start_game_authorization_full_check_and_duplicate_protection(): void
    {
        $gamesAdmin = $this->createAdmin(['games']);
        $otherAdmin = $this->createAdmin(['members']);
        $room = $this->createConfiguredRoom('101010', [
            'werewolf' => 1,
            'villager' => 3,
            'seer' => 2,
            'doctor' => 1,
        ]);

        // Guest cannot start
        $this->post("/admin/games/werewolf/rooms/{$room->id}/start")->assertRedirect('/admin-ganteng');

        // Admin without games permission cannot start
        $this->actingAs($otherAdmin, 'admin')
            ->post("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertRedirect('/admin/dashboard');
        Auth::guard('admin')->logout();

        // Incomplete room (only 6 of 7) cannot start
        $tokens = $this->joinGuests($room, 6);
        $this->actingAs($gamesAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['room']);

        // 7th player joins
        Auth::guard('admin')->logout();
        $res7 = $this->postJson('/game-center/werewolf/join', [
            'room_code' => '101010',
            'nickname' => 'Player7',
        ])->assertStatus(200);
        $tokens['Player7'] = $res7->json('device_token');

        // Now full -> Admin starts game
        $this->actingAs($gamesAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('snapshot.room.status', 'active')
            ->assertJsonPath('snapshot.room.current_phase', 'role_reveal');

        // Second start request rejected cleanly without duplicating assignments
        $this->actingAs($gamesAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(422);

        $this->assertSame(7, WerewolfRoleAssignment::where('room_id', $room->id)->count());
    }

    public function test_private_role_access_minion_info_confirmation_and_night_1_transition(): void
    {
        $gamesAdmin = $this->createAdmin(['games']);
        $room = $this->createConfiguredRoom('202020', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'alpha_wolf' => 1,
            'sorcerer' => 1,
            'minion' => 1,
        ], ['alpha_wolf', 'sorcerer', 'minion']);

        $tokens = $this->joinGuests($room, 9);

        $this->actingAs($gamesAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(200);

        Auth::guard('admin')->logout();

        // Late joiner after start becomes spectator and cannot retrieve a role
        $specRes = $this->postJson('/game-center/werewolf/join', [
            'room_code' => '202020',
            'nickname' => 'SpectatorGuy',
        ])->assertStatus(200);
        $specToken = $specRes->json('device_token');

        $this->withHeaders(['X-Werewolf-Device-Token' => $specToken])
            ->getJson('/game-center/werewolf/rooms/202020/my-role')
            ->assertStatus(403);

        // Initial HTML of role-reveal never contains role names or secret info
        $html = $this->get('/game-center/werewolf/rooms/202020/role-reveal')->assertStatus(200);
        $html->assertDontSee('Alpha Wolf')
            ->assertDontSee('Sorcerer')
            ->assertDontSee('You recognize the following members');

        // Verify each player's private role & Minion's Werewolf knowledge
        $assignments = WerewolfRoleAssignment::where('room_id', $room->id)->with('participant')->get();
        $expectedWolves = $assignments
            ->whereIn('original_role', ['werewolf', 'alpha_wolf'])
            ->map(fn ($a) => $a->participant->nickname)
            ->sort(fn ($a, $b) => strcasecmp($a, $b))
            ->values()
            ->all();
        $sorcererNick = $assignments->firstWhere('original_role', 'sorcerer')->participant->nickname;

        $this->assertCount(2, $expectedWolves);

        foreach ($tokens as $nick => $token) {
            // Public status polling never exposes role
            $this->withHeaders(['X-Werewolf-Device-Token' => $token])
                ->getJson('/game-center/werewolf/rooms/202020/status')
                ->assertStatus(200)
                ->assertJsonMissing(['assigned_role', 'minion_wolves']);

            $myRole = $this->withHeaders(['X-Werewolf-Device-Token' => $token])
                ->getJson('/game-center/werewolf/rooms/202020/my-role')
                ->assertStatus(200);

            $roleKey = $myRole->json('role.assigned_role');
            if ($roleKey === 'minion') {
                $this->assertSame('good', $myRole->json('role.original_faction'));
                $this->assertSame($expectedWolves, $myRole->json('role.minion_wolves'));
                $this->assertNotContains($sorcererNick, $myRole->json('role.minion_wolves'));
            } else {
                $this->assertNull($myRole->json('role.minion_wolves'));
            }

            if ($roleKey === 'sorcerer') {
                $this->assertSame('evil', $myRole->json('role.original_faction'));
            }
        }

        // Confirm 8 of 9 players -> still role_reveal
        $tokenValues = array_values($tokens);
        for ($i = 0; $i < 8; $i++) {
            $confirm = $this->withHeaders(['X-Werewolf-Device-Token' => $tokenValues[$i]])
                ->postJson('/game-center/werewolf/rooms/202020/my-role/confirm')
                ->assertStatus(200);

            $this->assertTrue($confirm->json('role.confirmed'));
            $this->assertSame('role_reveal', $confirm->json('room.current_phase'));
        }

        // Duplicate confirmation on player 1 does not advance early
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokenValues[0]])
            ->postJson('/game-center/werewolf/rooms/202020/my-role/confirm')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', 'role_reveal');

        // Admin sees 8 / 9 confirmed
        $this->actingAs($gamesAdmin, 'admin')
            ->getJson("/admin/games/werewolf/rooms/{$room->id}/lobby/status")
            ->assertStatus(200)
            ->assertJsonPath('snapshot.role_monitoring.confirmed_count', 8)
            ->assertJsonPath('snapshot.role_monitoring.total_players', 9);
        Auth::guard('admin')->logout();

        // 9th player confirms -> transitions to night_1 (no Cupid configured)
        $finalConfirm = $this->withHeaders(['X-Werewolf-Device-Token' => $tokenValues[8]])
            ->postJson('/game-center/werewolf/rooms/202020/my-role/confirm')
            ->assertStatus(200);

        $this->assertSame('night_1', $finalConfirm->json('room.current_phase'));
        $this->assertSame('night_1', $room->fresh()->current_phase);
    }

    public function test_role_reveal_transitions_to_cupid_phase_when_cupid_is_configured(): void
    {
        $gamesAdmin = $this->createAdmin(['games']);
        $room = $this->createConfiguredRoom('303030', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'cupid' => 1,
        ], ['cupid']);

        $tokens = $this->joinGuests($room, 7);

        $this->actingAs($gamesAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(200);
        Auth::guard('admin')->logout();

        foreach ($tokens as $token) {
            $res = $this->withHeaders(['X-Werewolf-Device-Token' => $token])
                ->postJson('/game-center/werewolf/rooms/303030/my-role/confirm')
                ->assertStatus(200);
        }

        $this->assertSame('cupid', $res->json('room.current_phase'));
        $this->assertSame('cupid', $room->fresh()->current_phase);
    }
}
