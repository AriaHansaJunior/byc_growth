<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfPackService;
use App\Services\Werewolf\WerewolfParticipantRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class WerewolfThirdFactionRevisionTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin Rev',
            'username' => 'ww_rev_' . str_replace('.', '_', $suffix),
            'email' => 'ww_rev_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => ['games'],
        ]);
    }

    private function setupActiveGameWithRoles(string $code): array
    {
        $admin = $this->createAdmin();
        $roleDist = [
            'werewolf' => 1,
            'alpha_wolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'cupid' => 1,
            'sorcerer' => 1,
        ];
        $capacity = array_sum($roleDist);

        $room = WerewolfRoom::create([
            'room_code' => $code,
            'player_capacity' => $capacity,
            'joined_players_count' => 0,
            'status' => WerewolfRoom::STATUS_WAITING,
            'role_distribution' => $roleDist,
            'enabled_optional_roles' => ['alpha_wolf', 'cupid', 'sorcerer'],
            'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
            'current_phase' => 'lobby',
            'current_round' => 0,
            'state_version' => 1,
        ]);

        $tokens = [];
        for ($i = 1; $i <= $capacity; $i++) {
            $res = $this->postJson('/game-center/werewolf/join', [
                'room_code' => $code,
                'nickname' => "RevP{$i}",
            ])->assertStatus(200);
            $tokens["RevP{$i}"] = $res->json('device_token');
        }

        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(200);
        Auth::guard('admin')->logout();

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

    public function test_third_faction_schema_and_pack_membership_for_werewolf_alpha_and_sorcerer_lovers(): void
    {
        $setup = $this->setupActiveGameWithRoles('414141');
        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $cupid */
        $cupid = $byRole['cupid'][0];
        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $alpha */
        $alpha = $byRole['alpha_wolf'][0];
        /** @var WerewolfParticipant $sorcerer */
        $sorcerer = $byRole['sorcerer'][0];
        /** @var WerewolfParticipant $villager */
        $villager = $byRole['villager'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];

        $repo = new WerewolfParticipantRepository();
        $packService = app(WerewolfPackService::class);

        // 1. Cupid cannot select themselves
        try {
            $repo->createLoverPair($room, $cupid, $villager, $cupid);
            $this->fail('Cupid self-selection must be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Cupid cannot select themselves', $e->getMessage());
        }

        // 2. Simulate Cross-Faction Lovers: Good (Villager) + Evil (Werewolf) -> current_faction = 'lovers'
        $pair = $repo->createLoverPair($room, $villager, $wolf, $cupid);
        $this->assertSame(WerewolfLover::STATUS_ACTIVE, $pair->status);

        $villager->update(['current_faction' => 'lovers']);
        $wolf->update(['current_faction' => 'lovers']);

        // Also verify Alpha Wolf Lover & Sorcerer Lover pack membership independence
        $alpha->update(['current_faction' => 'lovers']);
        $sorcerer->update(['current_faction' => 'lovers']);

        // Cupid remains permanently Good
        $this->assertSame('good', $cupid->fresh()->current_faction);

        // Original roles and factions remain intact
        $wolfAssignment = WerewolfRoleAssignment::where('participant_id', $wolf->id)->firstOrFail();
        $villagerAssignment = WerewolfRoleAssignment::where('participant_id', $villager->id)->firstOrFail();
        $this->assertSame('werewolf', $wolfAssignment->original_role);
        $this->assertSame('evil', $wolfAssignment->original_faction);
        $this->assertSame('villager', $villagerAssignment->original_role);
        $this->assertSame('good', $villagerAssignment->original_faction);

        // Hunting group membership is independent of current_faction === 'lovers'
        $this->assertTrue($packService->isPackMember($wolf->fresh()));
        $this->assertTrue($packService->isPackMember($alpha->fresh()));
        $this->assertFalse($packService->isPackMember($sorcerer->fresh()));
        $this->assertFalse($packService->isPackMember($villager->fresh()));
        $this->assertFalse($packService->isPackMember($cupid->fresh()));

        // Transition room to night_werewolf -> Third Faction Werewolf Lover & Alpha Lover can still vote,
        // and cannot be targeted by fellow pack members!
        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
            'current_round' => 1,
            'phase_started_at' => now(),
            'phase_deadline_at' => now()->addMinute(),
        ]);

        // Third Faction Werewolf Lover sees active Werewolf turn
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/414141/play/state')
            ->assertJsonPath('private_turn.is_active_for_me', true)
            ->assertJsonPath('private_turn.action_mode', 'werewolf_vote');

        // Third Faction Sorcerer Lover does NOT see Werewolf turn or pack notifications
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$sorcerer->nickname]])
            ->getJson('/game-center/werewolf/rooms/414141/play/state')
            ->assertJsonPath('private_turn.is_active_for_me', false)
            ->assertJsonPath('conversion_notice', null);

        // Alpha Wolf Lover cannot target Third Faction Werewolf Lover
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/414141/actions/werewolf', [
                'target_participant_id' => $wolf->id,
            ])
            ->assertStatus(422);

        // Both Third Faction Werewolf Lover and Alpha Wolf Lover vote for Doctor -> advances to night_alpha_wolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/414141/actions/werewolf', [
                'target_participant_id' => $doctor->id,
            ])
            ->assertStatus(200);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/414141/actions/werewolf', [
                'target_participant_id' => $doctor->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF);

        // Third Faction Alpha Wolf Lover still retains Alpha conversion decision prompt
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->getJson('/game-center/werewolf/rooms/414141/play/state')
            ->assertJsonPath('private_turn.is_active_for_me', true)
            ->assertJsonPath('private_turn.action_mode', 'alpha_decision');

        // Public status polling never leaks current_faction = 'lovers' or Lovers pair data
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$cupid->nickname]])
            ->getJson('/game-center/werewolf/rooms/414141/status')
            ->assertStatus(200)
            ->assertJsonMissing(['lovers', 'current_faction']);
    }

    public function test_same_faction_lovers_retain_original_factions_and_guide_reflects_third_faction(): void
    {
        $setup = $this->setupActiveGameWithRoles('424242');
        $room = $setup['room'];
        $byRole = $setup['byRole'];

        $cupid = $byRole['cupid'][0];
        $villager1 = $byRole['villager'][0];
        $villager2 = $byRole['villager'][1];

        $repo = new WerewolfParticipantRepository();
        $repo->createLoverPair($room, $villager1, $villager2, $cupid);

        // Good + Good Lovers remain Good
        $this->assertSame('good', $villager1->fresh()->current_faction);
        $this->assertSame('good', $villager2->fresh()->current_faction);
        $this->assertSame('good', $cupid->fresh()->current_faction);

        // Educational pages reflect updated Cupid & Third Faction rules
        $this->get('/game-center/werewolf/roles')
            ->assertStatus(200)
            ->assertSee('Cupid cannot select themselves')
            ->assertSee('Third Faction (Lovers)');
    }

    public function test_evil_plus_evil_lovers_and_conflicting_or_identical_lover_pair_rejection(): void
    {
        $setup = $this->setupActiveGameWithRoles('434343');
        $room = $setup['room'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $cupid */
        $cupid = $byRole['cupid'][0];
        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $sorcerer */
        $sorcerer = $byRole['sorcerer'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];

        $repo = new WerewolfParticipantRepository();
        $packService = app(WerewolfPackService::class);

        // 1. Both Lovers must be two different players
        try {
            $repo->createLoverPair($room, $doctor, $doctor, $cupid);
            $this->fail('Expected InvalidArgumentException when pairing the same player with themselves.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('paired with themselves', $e->getMessage());
        }

        // 2. Evil + Evil pair (Werewolf + Sorcerer)
        $pair = $repo->createLoverPair($room, $wolf, $sorcerer, $cupid);
        $this->assertSame($cupid->id, $pair->cupid_participant_id);
        $this->assertSame('evil', $wolf->fresh()->current_faction);
        $this->assertSame('evil', $sorcerer->fresh()->current_faction);

        // Cupid remains Good after creating the Evil + Evil pair
        $this->assertSame('good', $cupid->fresh()->current_faction);

        // Original roles & pack boundaries preserved
        $this->assertTrue($packService->isPackMember($wolf->fresh()));
        $this->assertFalse($packService->isPackMember($sorcerer->fresh()));

        // 3. Conflicting Lovers pair (pairing an already-paired player with another player) is rejected
        $this->expectException(InvalidArgumentException::class);
        $repo->createLoverPair($room, $wolf, $doctor, $cupid);
    }
}
