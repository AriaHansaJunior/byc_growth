<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfLobbyService;
use App\Services\Werewolf\WerewolfParticipantRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfGuestLobbyTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(array $permissions = ['games']): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S5',
            'username' => 'ww_s5_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s5_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => $permissions,
        ]);
    }

    private function createRoom(string $code = '004210', int $capacity = 7, string $status = WerewolfRoom::STATUS_WAITING): WerewolfRoom
    {
        return WerewolfRoom::create([
            'room_code' => $code,
            'player_capacity' => $capacity,
            'joined_players_count' => 0,
            'status' => $status,
            'role_distribution' => ['werewolf' => 1, 'villager' => 3, 'seer' => 2, 'doctor' => 1],
            'enabled_optional_roles' => [],
            'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
            'current_phase' => $status === WerewolfRoom::STATUS_ACTIVE ? 'night_1' : 'lobby',
            'current_round' => $status === WerewolfRoom::STATUS_ACTIVE ? 1 : 0,
            'state_version' => 1,
        ]);
    }

    public function test_guest_can_join_leading_zero_room_and_reuse_token_without_duplicates(): void
    {
        $room = $this->createRoom('000777', 7);

        $join = $this->postJson('/game-center/werewolf/join', [
            'room_code' => '000777',
            'nickname' => '  Alex 🐺  ',
        ]);

        $join->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('reconnected', false)
            ->assertJsonPath('room_code', '000777')
            ->assertJsonPath('self.nickname', 'Alex 🐺')
            ->assertJsonPath('self.participant_type', 'player');

        $token = $join->json('device_token');
        $this->assertNotEmpty($token);

        // Raw token must never be stored in DB; only SHA-256 hash
        $participant = WerewolfParticipant::where('room_id', $room->id)->first();
        $this->assertNotNull($participant);
        $this->assertSame(WerewolfParticipantRepository::hashDeviceToken($token), $participant->device_token_hash);
        $this->assertNotSame($token, $participant->device_token_hash);

        // Repeated request with same device token reconnects instead of duplicating
        $rejoin = $this->withHeaders(['X-Werewolf-Device-Token' => $token])
            ->postJson('/game-center/werewolf/join', [
                'room_code' => '000777',
                'nickname' => 'Alex 🐺',
            ]);

        $rejoin->assertStatus(200)
            ->assertJsonPath('reconnected', true)
            ->assertJsonPath('self.nickname', 'Alex 🐺');

        $this->assertSame(1, WerewolfParticipant::where('room_id', $room->id)->count());
        $this->assertSame(1, $room->fresh()->joined_players_count);
    }

    public function test_nickname_validation_and_case_insensitive_uniqueness(): void
    {
        $this->createRoom('123456', 7);

        // Invalid room code
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '12AB',
            'nickname' => 'Alex',
        ])->assertStatus(422)->assertJsonValidationErrors(['room_code']);

        // HTML / script injection rejected
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '123456',
            'nickname' => '<script>alert(1)</script>',
        ])->assertStatus(422)->assertJsonValidationErrors(['nickname']);

        // Exceeds 24 chars rejected
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '123456',
            'nickname' => str_repeat('A', 25),
        ])->assertStatus(422)->assertJsonValidationErrors(['nickname']);

        // First player joins
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '123456',
            'nickname' => 'Budi',
        ])->assertStatus(200);

        // Case-insensitive collision rejected
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '123456',
            'nickname' => 'bUDI',
        ])->assertStatus(422)->assertJsonValidationErrors(['nickname']);
    }

    public function test_capacity_enforcement_spectator_exception_and_completed_room_rejection(): void
    {
        $waitingRoom = $this->createRoom('222333', 7);

        // Fill 7 slots
        for ($i = 1; $i <= 7; $i++) {
            $this->postJson('/game-center/werewolf/join', [
                'room_code' => '222333',
                'nickname' => 'Player' . $i,
            ])->assertStatus(200);
        }

        $this->assertSame(7, $waitingRoom->fresh()->joined_players_count);

        // 8th player rejected with generic unavailable message (no enumeration leak)
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '222333',
            'nickname' => 'Player8',
        ])->assertStatus(422)->assertJsonPath('errors.room_code.0', 'Room is unavailable or cannot be joined.');

        // Non-existent room returns identical generic message
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '999888',
            'nickname' => 'Player8',
        ])->assertStatus(422)->assertJsonPath('errors.room_code.0', 'Room is unavailable or cannot be joined.');

        // Active room allows new user as Spectator without increasing joined_players_count
        $activeRoom = $this->createRoom('444555', 7, WerewolfRoom::STATUS_ACTIVE);
        $activeRoom->update(['joined_players_count' => 7]);

        $specRes = $this->postJson('/game-center/werewolf/join', [
            'room_code' => '444555',
            'nickname' => 'LateViewer',
        ]);

        $specRes->assertStatus(200)
            ->assertJsonPath('self.participant_type', 'spectator');
        $this->assertSame(7, $activeRoom->fresh()->joined_players_count);

        // Completed room cannot be joined
        $this->createRoom('666777', 7, WerewolfRoom::STATUS_COMPLETED);
        $this->postJson('/game-center/werewolf/join', [
            'room_code' => '666777',
            'nickname' => 'AfterMatch',
        ])->assertStatus(422);
    }

    public function test_waiting_page_privacy_and_token_isolation(): void
    {
        $roomA = $this->createRoom('111222', 7);
        $roomB = $this->createRoom('333444', 7);

        $p1 = $this->postJson('/game-center/werewolf/join', ['room_code' => '111222', 'nickname' => 'Alice']);
        $p2 = $this->postJson('/game-center/werewolf/join', ['room_code' => '111222', 'nickname' => 'Bob']);

        $token1 = $p1->json('device_token');

        // Member waiting page renders cleanly without other players
        $this->get('/game-center/werewolf/rooms/111222/waiting')
            ->assertStatus(200)
            ->assertDontSee('Alice')
            ->assertDontSee('Bob');

        // Status response strictly contains self & room summary — never other participants, hashes, or role_distribution
        $statusRes = $this->withHeaders(['X-Werewolf-Device-Token' => $token1])
            ->getJson('/game-center/werewolf/rooms/111222/status');

        $statusRes->assertStatus(200)
            ->assertJsonPath('self.nickname', 'Alice')
            ->assertJsonMissing(['Bob', 'device_token_hash', 'role_distribution', 'participants']);

        // Token from Room A cannot access Room B
        $this->withHeaders(['X-Werewolf-Device-Token' => $token1])
            ->getJson('/game-center/werewolf/rooms/' . $roomB->room_code . '/status')
            ->assertStatus(401);

        // Invalid token rejected
        $this->withHeaders(['X-Werewolf-Device-Token' => 'invalid-token'])
            ->getJson('/game-center/werewolf/rooms/111222/status')
            ->assertStatus(401);
    }

    public function test_admin_lobby_authorization_heartbeat_timeout_reconnection_and_kick_flows(): void
    {
        $gamesAdmin = $this->createAdmin(['games']);
        $otherAdmin = $this->createAdmin(['members']);
        $room = $this->createRoom('555666', 7);

        // Unauthorized access blocked
        $this->get("/admin/games/werewolf/rooms/{$room->id}/lobby")->assertRedirect('/admin-ganteng');
        $this->actingAs($otherAdmin, 'admin')
            ->get("/admin/games/werewolf/rooms/{$room->id}/lobby")
            ->assertRedirect('/admin/dashboard');
        \Illuminate\Support\Facades\Auth::guard('admin')->logout();

        // Guest joins
        $join = $this->postJson('/game-center/werewolf/join', [
            'room_code' => '555666',
            'nickname' => 'Chris',
        ])->assertStatus(200);
        $token = $join->json('device_token');
        $participant = WerewolfParticipant::where('room_id', $room->id)->firstOrFail();

        // Simulate stale heartbeat (>30s) -> Admin lobby poll marks disconnected without eliminating
        $participant->update([
            'last_activity_at' => now()->subSeconds(WerewolfLobbyService::DISCONNECT_TIMEOUT_SECONDS + 10),
        ]);

        $lobbyPoll = $this->actingAs($gamesAdmin, 'admin')
            ->getJson("/admin/games/werewolf/rooms/{$room->id}/lobby/status")
            ->assertStatus(200);

        $lobbyPoll->assertJsonPath('snapshot.participants.0.nickname', 'Chris')
            ->assertJsonPath('snapshot.participants.0.connection_status', 'disconnected')
            ->assertJsonPath('snapshot.participants.0.participation_status', 'alive');

        // Player sends heartbeat -> transitions back to connected
        \Illuminate\Support\Facades\Auth::guard('admin')->logout();
        $this->withHeaders(['X-Werewolf-Device-Token' => $token])
            ->postJson('/game-center/werewolf/rooms/555666/heartbeat')
            ->assertStatus(200)
            ->assertJsonPath('self.connection_status', 'connected');

        // Kick before game start frees slot and allows rejoin
        $this->actingAs($gamesAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/participants/{$participant->id}/kick")
            ->assertStatus(200)
            ->assertJsonPath('mode', 'removed_from_lobby');

        $this->assertSame(0, $room->fresh()->joined_players_count);

        \Illuminate\Support\Facades\Auth::guard('admin')->logout();
        $rejoinAfterLobbyKick = $this->withHeaders(['X-Werewolf-Device-Token' => $token])
            ->postJson('/game-center/werewolf/join', [
                'room_code' => '555666',
                'nickname' => 'Chris',
            ])->assertStatus(200);
        $this->assertSame(1, $room->fresh()->joined_players_count);
        $chrisActive = WerewolfParticipant::where('room_id', $room->id)->firstOrFail();

        // Transition room to active (simulating started game) and kick after start
        $room->update(['status' => WerewolfRoom::STATUS_ACTIVE, 'current_phase' => 'night_1']);
        $repo = new WerewolfParticipantRepository();
        $repo->assignRole($chrisActive, 'seer', 'good');

        $this->actingAs($gamesAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/participants/{$chrisActive->id}/kick")
            ->assertStatus(200)
            ->assertJsonPath('mode', 'moderator_forced_elimination');

        $chrisAfter = $chrisActive->fresh();
        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $chrisAfter->participation_status);
        $this->assertSame('moderator_kick', $chrisAfter->elimination_reason);
        $this->assertNotNull($chrisAfter->roleAssignment);
        $this->assertSame(1, $room->fresh()->joined_players_count);

        // Event log recorded
        $this->assertDatabaseHas('werewolf_event_logs', [
            'room_id' => $room->id,
            'event_type' => 'moderator_forced_elimination',
            'target_participant_id' => $chrisActive->id,
        ]);

        // Eliminated player reconnecting remains eliminated (cannot reactivate)
        \Illuminate\Support\Facades\Auth::guard('admin')->logout();
        $this->withHeaders(['X-Werewolf-Device-Token' => $token])
            ->postJson('/game-center/werewolf/join', [
                'room_code' => '555666',
                'nickname' => 'Chris',
            ])
            ->assertStatus(200)
            ->assertJsonPath('reconnected', true)
            ->assertJsonPath('self.participation_status', 'eliminated');
    }
}
