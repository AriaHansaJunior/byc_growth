<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfRoleTemplateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class WerewolfRoomConfigurationTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestUser(string $role = User::ROLE_USER, array $permissions = []): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf S4 ' . $role,
            'username' => 'ww_s4_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s4_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => $role,
            'permissions' => $permissions,
        ]);
    }

    public function test_recommended_template_satisfies_constraints_for_7_8_12_24_50_and_100_players(): void
    {
        $service = new WerewolfRoleTemplateService();

        foreach ([7, 8, 12, 24, 50, 100] as $count) {
            $tpl = $service->generateTemplate($count);

            $this->assertSame($count, $tpl['player_capacity']);
            $this->assertSame($count, $tpl['total_allocated']);
            $this->assertSame($count, array_sum($tpl['roles']));

            foreach (WerewolfRoleTemplateService::MANDATORY_ROLES as $mandatory) {
                $this->assertGreaterThanOrEqual(1, $tpl['roles'][$mandatory], "Mandatory {$mandatory} failed for N={$count}");
            }

            foreach (WerewolfRoleTemplateService::OPTIONAL_ROLES as $optional) {
                $this->assertSame(0, $tpl['roles'][$optional], "Optional {$optional} must default to 0 for N={$count}");
            }

            $this->assertGreaterThan($tpl['roles']['doctor'], $tpl['roles']['seer'], "Seer > Doctor failed for N={$count}");
            $this->assertGreaterThanOrEqual(
                $tpl['evil_count'] * 3,
                $tpl['good_count'],
                "Good >= 3x Evil failed for N={$count}"
            );
        }
    }

    public function test_template_rejects_fewer_than_7_players(): void
    {
        $service = new WerewolfRoleTemplateService();

        $this->expectException(InvalidArgumentException::class);
        $service->generateTemplate(6);
    }

    public function test_manual_configuration_allows_valid_optional_and_multi_count_roles_and_counts_minion_as_good(): void
    {
        $service = new WerewolfRoleTemplateService();

        $validated = $service->validateConfiguration(
            14,
            [
                'werewolf' => 2,
                'villager' => 2,
                'seer' => 2,
                'doctor' => 1,
                'witch' => 1,
                'hunter' => 1,
                'cupid' => 1,
                'mayor' => 2,
                'alpha_wolf' => 0,
                'sorcerer' => 1,
                'minion' => 1,
            ],
            ['witch', 'hunter', 'cupid', 'mayor', 'sorcerer', 'minion'],
            [
                'role_turn' => 45,
                'alpha_wolf' => 60,
                'cupid' => 90,
                'discussion' => 240,
            ]
        );

        // Good: villager(2)+seer(2)+doctor(1)+witch(1)+hunter(1)+cupid(1)+mayor(2)+minion(1) = 11
        // Evil: werewolf(2)+sorcerer(1) = 3
        $this->assertSame(11, $validated['good_count']);
        $this->assertSame(3, $validated['evil_count']);
        $this->assertSame(14, $validated['player_capacity']);
    }

    public function test_manual_configuration_rejects_single_max_exceeded_missing_mandatory_bad_ratios_and_mismatches(): void
    {
        $service = new WerewolfRoleTemplateService();
        $baseDurations = ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300];

        // 1. Witch > 1 rejected
        try {
            $service->validateConfiguration(10, [
                'werewolf' => 2, 'villager' => 3, 'seer' => 2, 'doctor' => 1, 'witch' => 2,
            ], ['witch'], $baseDurations);
            $this->fail('Expected ValidationException for witch > 1.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('roles.witch', $e->errors());
        }

        // 2. Missing mandatory doctor rejected
        try {
            $service->validateConfiguration(7, [
                'werewolf' => 1, 'villager' => 4, 'seer' => 2, 'doctor' => 0,
            ], [], $baseDurations);
            $this->fail('Expected ValidationException for doctor = 0.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('roles.doctor', $e->errors());
        }

        // 3. Seer <= Doctor rejected
        try {
            $service->validateConfiguration(8, [
                'werewolf' => 1, 'villager' => 3, 'seer' => 2, 'doctor' => 2,
            ], [], $baseDurations);
            $this->fail('Expected ValidationException for seer <= doctor.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('roles.seer', $e->errors());
        }

        // 4. Good <= Evil rejected
        try {
            $service->validateConfiguration(8, [
                'werewolf' => 4, 'villager' => 1, 'seer' => 2, 'doctor' => 1,
            ], [], $baseDurations);
            $this->fail('Expected ValidationException for Good <= Evil.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('factions', $e->errors());
        }

        // 5. Total allocation mismatch rejected
        try {
            $service->validateConfiguration(10, [
                'werewolf' => 2, 'villager' => 3, 'seer' => 2, 'doctor' => 1,
            ], [], $baseDurations);
            $this->fail('Expected ValidationException for allocation mismatch.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('role_allocation', $e->errors());
        }

        // 6. Decimal player count & zero duration rejected
        try {
            $service->validateConfiguration('7.5', [
                'werewolf' => 1, 'villager' => 3, 'seer' => 2, 'doctor' => 1,
            ], [], ['role_turn' => 0, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => -10]);
            $this->fail('Expected ValidationException for decimal player count & invalid durations.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('player_capacity', $e->errors());
            $this->assertArrayHasKey('phase_durations.role_turn', $e->errors());
            $this->assertArrayHasKey('phase_durations.discussion', $e->errors());
        }
    }

    public function test_authorized_admin_can_create_multiple_independent_rooms_and_preserve_leading_zeros(): void
    {
        $admin = $this->createTestUser(User::ROLE_ADMIN, ['games']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/games/werewolf/rooms/create')
            ->assertStatus(200)
            ->assertSee('Custom Room Configuration')
            ->assertSee('Allocated: 12 / 12 players');

        $payload = [
            'player_capacity' => 10,
            'enabled_optional_roles' => ['cupid', 'minion'],
            'roles' => [
                'werewolf' => 2,
                'villager' => 3,
                'seer' => 2,
                'doctor' => 1,
                'witch' => 0,
                'hunter' => 0,
                'cupid' => 1,
                'mayor' => 0,
                'alpha_wolf' => 0,
                'sorcerer' => 0,
                'minion' => 1,
            ],
            'phase_durations' => [
                'role_turn' => 60,
                'alpha_wolf' => 60,
                'cupid' => 120,
                'discussion' => 300,
            ],
        ];

        $response1 = $this->actingAs($admin, 'admin')
            ->post('/admin/games/werewolf/rooms', $payload);

        $room1 = WerewolfRoom::latest('id')->first();
        $this->assertNotNull($room1);
        $response1->assertRedirect(route('werewolf.admin.rooms.created', $room1));

        $this->assertMatchesRegularExpression('/^\d{6}$/', $room1->room_code);
        $this->assertSame(WerewolfRoom::STATUS_WAITING, $room1->status);
        $this->assertSame(10, $room1->player_capacity);
        $this->assertSame(['cupid', 'minion'], $room1->enabled_optional_roles);
        $this->assertSame(8, $room1->settings['good_count']);
        $this->assertSame(2, $room1->settings['evil_count']);

        $this->actingAs($admin, 'admin')
            ->get(route('werewolf.admin.rooms.created', $room1))
            ->assertStatus(200)
            ->assertSee($room1->room_code)
            ->assertSee('Room Status: Waiting')
            ->assertSee('Good Faction: 8')
            ->assertSee('Evil Faction: 2');

        // Second independent room
        $this->actingAs($admin, 'admin')
            ->post('/admin/games/werewolf/rooms', $payload)
            ->assertRedirect();

        $room2 = WerewolfRoom::latest('id')->first();
        $this->assertNotSame($room1->id, $room2->id);
        $this->assertNotSame($room1->room_code, $room2->room_code);

        // Leading-zero preservation check
        $leadingZeroRoom = WerewolfRoom::create([
            'room_code' => '000421',
            'created_by_user_id' => $admin->id,
            'player_capacity' => 7,
            'joined_players_count' => 0,
            'status' => WerewolfRoom::STATUS_WAITING,
            'role_distribution' => ['werewolf' => 1, 'villager' => 3, 'seer' => 2, 'doctor' => 1],
            'enabled_optional_roles' => [],
            'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
        ]);

        $this->assertSame('000421', $leadingZeroRoom->fresh()->room_code);
        $this->actingAs($admin, 'admin')
            ->get(route('werewolf.admin.rooms.created', $leadingZeroRoom))
            ->assertStatus(200)
            ->assertSee('000421');
    }

    public function test_unauthorized_users_and_invalid_submissions_cannot_create_rooms(): void
    {
        $initialCount = WerewolfRoom::count();

        // Guest rejected
        $this->get('/admin/games/werewolf/rooms/create')->assertRedirect('/admin-ganteng');
        $this->post('/admin/games/werewolf/rooms', [])->assertRedirect('/admin-ganteng');

        // Admin without games permission rejected
        $adminNoGames = $this->createTestUser(User::ROLE_ADMIN, ['members']);
        $this->actingAs($adminNoGames, 'admin')
            ->get('/admin/games/werewolf/rooms/create')
            ->assertRedirect('/admin/dashboard');
        $this->actingAs($adminNoGames, 'admin')
            ->post('/admin/games/werewolf/rooms', [])
            ->assertRedirect('/admin/dashboard');

        // Authorized admin submitting invalid payload does not persist
        $gamesAdmin = $this->createTestUser(User::ROLE_ADMIN, ['games']);
        $this->actingAs($gamesAdmin, 'admin')
            ->post('/admin/games/werewolf/rooms', [
                'player_capacity' => 5,
                'roles' => ['werewolf' => 1, 'villager' => 2, 'seer' => 1, 'doctor' => 1],
                'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
            ])
            ->assertSessionHasErrors(['player_capacity', 'roles.seer']);

        $this->assertSame($initialCount, WerewolfRoom::count());
    }
}
