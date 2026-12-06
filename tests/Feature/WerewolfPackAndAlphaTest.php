<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfModeratorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfPackAndAlphaTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S8',
            'username' => 'ww_s8_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s8_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => ['games'],
        ]);
    }

    private function setupNightWerewolfGame(string $code): array
    {
        $admin = $this->createAdmin();
        $roleDist = [
            'werewolf' => 1,
            'alpha_wolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'sorcerer' => 1,
            'minion' => 1,
        ];
        $capacity = array_sum($roleDist);

        $room = WerewolfRoom::create([
            'room_code' => $code,
            'player_capacity' => $capacity,
            'joined_players_count' => 0,
            'status' => WerewolfRoom::STATUS_WAITING,
            'role_distribution' => $roleDist,
            'enabled_optional_roles' => ['alpha_wolf', 'sorcerer', 'minion'],
            'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
            'current_phase' => 'lobby',
            'current_round' => 0,
            'state_version' => 1,
        ]);

        $tokens = [];
        for ($i = 1; $i <= $capacity; $i++) {
            $res = $this->postJson('/game-center/werewolf/join', [
                'room_code' => $code,
                'nickname' => "Player{$i}",
            ])->assertStatus(200);
            $tokens["Player{$i}"] = $res->json('device_token');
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

        // Advance night_intro -> night_werewolf
        $room->refresh();
        $this->withHeaders(['X-Werewolf-Device-Token' => array_values($tokens)[0]])
            ->getJson("/game-center/werewolf/rooms/{$code}/play/state")
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO);

        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => array_values($tokens)[0]])
            ->getJson("/game-center/werewolf/rooms/{$code}/play/state")
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF);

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

    public function test_werewolf_target_eligibility_tie_revote_and_alpha_conversion_lifecycle(): void
    {
        $setup = $this->setupNightWerewolfGame('919191');
        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $alpha */
        $alpha = $byRole['alpha_wolf'][0];
        /** @var WerewolfParticipant $villager */
        $villager = $byRole['villager'][0];
        /** @var WerewolfParticipant $sorcerer */
        $sorcerer = $byRole['sorcerer'][0];
        /** @var WerewolfParticipant $minion */
        $minion = $byRole['minion'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];

        // Sorcerer & Minion are NOT in the Werewolf hunting group
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$sorcerer->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('private_turn.is_active_for_me', false);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$minion->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('private_turn.is_active_for_me', false);

        // Wolf cannot target Alpha teammate or self
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/werewolf', [
                'target_participant_id' => $alpha->id,
            ])
            ->assertStatus(422);

        // Wolf can target Sorcerer, Minion, Villager, etc. Let's create a tie: Wolf -> Villager, Alpha -> Doctor
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/werewolf', [
                'target_participant_id' => $villager->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('private_turn.action_payload.has_voted', true);

        // Duplicate vote in same attempt rejected
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/werewolf', [
                'target_participant_id' => $doctor->id,
            ])
            ->assertStatus(422);

        // Alpha votes Doctor -> Tie! Stays in night_werewolf, Attempt #2 starts
        $tieRes = $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/werewolf', [
                'target_participant_id' => $doctor->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF)
            ->assertJsonPath('private_turn.action_payload.attempt', 2)
            ->assertJsonPath('private_turn.action_payload.is_revote', true);

        // Attempt #1 votes preserved in history
        $this->assertSame(2, WerewolfAction::where('room_id', $room->id)->where('revote_attempt', 1)->count());

        // Revote Attempt #2: both agree on Villager -> advances to night_alpha_wolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/werewolf', [
                'target_participant_id' => $villager->id,
            ])
            ->assertStatus(200);

        $alphaTurnRes = $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/werewolf', [
                'target_participant_id' => $villager->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF)
            ->assertJsonPath('private_turn.is_active_for_me', true)
            ->assertJsonPath('private_turn.action_mode', 'alpha_decision')
            ->assertJsonPath('private_turn.action_payload.pending_victim.id', $villager->id);

        // Ordinary Wolf does NOT receive Alpha decision prompt
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('private_turn.is_active_for_me', false);

        // Alpha executes conversion
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/alpha-wolf', [
                'use_conversion' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_DOCTOR);

        // Verify converted Villager state: alive, original_role = villager, original_faction = good, current_faction = evil
        $villager->refresh();
        $villagerAssignment = WerewolfRoleAssignment::where('participant_id', $villager->id)->firstOrFail();
        $this->assertSame(WerewolfParticipant::STATUS_ALIVE, $villager->participation_status);
        $this->assertTrue($villager->is_alpha_converted);
        $this->assertNotNull($villager->converted_at);
        $this->assertSame('evil', $villager->current_faction);
        $this->assertSame('villager', $villagerAssignment->original_role);
        $this->assertSame('good', $villagerAssignment->original_faction);

        // Room faction counts updated (initially 6 Good, 3 Evil -> now 5 Good, 4 Evil)
        $room->refresh();
        $this->assertSame(5, $room->settings['good_count']);
        $this->assertSame(4, $room->settings['evil_count']);

        // Alpha conversion_used persisted & cannot be used again
        $alphaAssignment = WerewolfRoleAssignment::where('participant_id', $alpha->id)->firstOrFail();
        $this->assertTrue($alphaAssignment->role_state['conversion_used']);

        // Private Conversion Notifications:
        // 1. Converted Villager receives self_converted
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villager->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('conversion_notice.type', 'self_converted');

        // 2. Existing Wolf receives pack_joined with Villager's nickname
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('conversion_notice.type', 'pack_joined')
            ->assertJsonPath('conversion_notice.converted_nicknames.0', $villager->nickname);

        // 3. Sorcerer & Doctor receive conversion_notice = null
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$sorcerer->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('conversion_notice', null);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('conversion_notice', null);

        // Night 2: Converted Villager participates in night_werewolf & cannot be targeted by Wolf
        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
            'current_round' => 2,
            'phase_started_at' => now(),
            'phase_deadline_at' => now()->addMinute(),
        ]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villager->nickname]])
            ->getJson('/game-center/werewolf/rooms/919191/play/state')
            ->assertJsonPath('private_turn.is_active_for_me', true)
            ->assertJsonPath('private_turn.action_mode', 'werewolf_vote');

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/919191/actions/werewolf', [
                'target_participant_id' => $villager->id,
            ])
            ->assertStatus(422);
    }

    public function test_werewolf_timeout_fallback_and_alpha_timeout_skip(): void
    {
        $setup = $this->setupNightWerewolfGame('929292');
        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];
        $alpha = $byRole['alpha_wolf'][0];
        $anyToken = array_values($tokens)[0];

        // Expire night_werewolf without votes -> random fallback selects 1 eligible target & advances to night_alpha_wolf
        $room->update(['phase_deadline_at' => now()->subSecond()]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken])
            ->getJson('/game-center/werewolf/rooms/929292/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF);

        $room->refresh();
        $victimId = $room->state_data['night_werewolf'][1]['selected_victim_id'] ?? null;
        $this->assertNotNull($victimId);
        $this->assertSame('random_fallback', $room->state_data['night_werewolf'][1]['resolution_mode']);

        // Expire night_alpha_wolf without decision -> skips conversion without consuming Alpha ability
        $room->update(['phase_deadline_at' => now()->subSecond()]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken])
            ->getJson('/game-center/werewolf/rooms/929292/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_DOCTOR);

        $alphaAssignment = WerewolfRoleAssignment::where('participant_id', $alpha->id)->firstOrFail();
        $this->assertFalse((bool) ($alphaAssignment->role_state['conversion_used'] ?? false));
    }
}
