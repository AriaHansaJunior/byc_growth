<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfPackService;
use App\Services\Werewolf\WerewolfSpecialRoleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfSpecialRolesTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S9',
            'username' => 'ww_s9_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s9_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => ['games'],
        ]);
    }

    private function setupGame(string $code, array $roleDist, array $optional): array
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
                'nickname' => "S9P{$i}",
            ])->assertStatus(200);
            $tokens["S9P{$i}"] = $res->json('device_token');
        }

        $startRes = $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start");
        if ($startRes->status() !== 200) {
            $this->fail('Start failed with ' . $startRes->status() . ': ' . $startRes->content());
        }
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

    public function test_cupid_cross_faction_lovers_and_timeout_random_pairing(): void
    {
        $setup = $this->setupGame('515151', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'cupid' => 1,
            'sorcerer' => 1,
        ], ['cupid', 'sorcerer']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $cupid */
        $cupid = $byRole['cupid'][0];
        /** @var WerewolfParticipant $sorcerer */
        $sorcerer = $byRole['sorcerer'][0];
        /** @var WerewolfParticipant $villager */
        $villager = $byRole['villager'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];

        // Cupid phase starts cleanly
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$cupid->nickname]])
            ->getJson('/game-center/werewolf/rooms/515151/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_CUPID)
            ->assertJsonPath('private_turn.is_active_for_me', true)
            ->assertJsonPath('private_turn.action_mode', 'cupid_pair');

        // Cupid cannot select self
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$cupid->nickname]])
            ->postJson('/game-center/werewolf/rooms/515151/actions/cupid', [
                'first_lover_id' => $cupid->id,
                'second_lover_id' => $villager->id,
            ])
            ->assertStatus(422);

        // Non-Cupid cannot submit Cupid pairing
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villager->nickname]])
            ->postJson('/game-center/werewolf/rooms/515151/actions/cupid', [
                'first_lover_id' => $villager->id,
                'second_lover_id' => $sorcerer->id,
            ])
            ->assertStatus(422);

        // Cupid pairs Villager (Good) + Sorcerer (Evil) -> Third Faction 'lovers' & advances to night_intro
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$cupid->nickname]])
            ->postJson('/game-center/werewolf/rooms/515151/actions/cupid', [
                'first_lover_id' => $villager->id,
                'second_lover_id' => $sorcerer->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO);

        $this->assertSame('lovers', $villager->fresh()->current_faction);
        $this->assertSame('lovers', $sorcerer->fresh()->current_faction);
        $this->assertSame('good', $cupid->fresh()->current_faction);

        $room->refresh();
        $this->assertSame(5, $room->settings['good_count']);
        $this->assertSame(1, $room->settings['evil_count']);
        $this->assertSame(2, $room->settings['lovers_count']);

        // Lovers receive ONLY partner nickname (no role or faction)
        $loverRes = $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villager->nickname]])
            ->getJson('/game-center/werewolf/rooms/515151/play/state')
            ->assertJsonPath('lover_notice.partner_nickname', $sorcerer->nickname)
            ->assertJsonMissing(['Sorcerer', 'evil']);

        // Doctor does NOT receive lover_notice
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->getJson('/game-center/werewolf/rooms/515151/play/state')
            ->assertJsonPath('lover_notice', null);

        // Sorcerer Lover remains outside Werewolf pack & retains Sorcerer ability
        $packService = app(WerewolfPackService::class);
        $this->assertFalse($packService->isPackMember($sorcerer->fresh()));

        // Timeout test in a second Cupid room
        $setup2 = $this->setupGame('525252', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'cupid' => 1,
        ], ['cupid']);
        $room2 = $setup2['room'];
        $cupid2 = $setup2['byRole']['cupid'][0];
        $anyToken2 = array_values($setup2['tokens'])[0];

        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken2])
            ->getJson('/game-center/werewolf/rooms/525252/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_CUPID);

        $room2->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken2])
            ->getJson('/game-center/werewolf/rooms/525252/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO);

        $pair2 = WerewolfLover::where('room_id', $room2->id)->firstOrFail();
        $this->assertNotSame($cupid2->id, $pair2->first_lover_id);
        $this->assertNotSame($cupid2->id, $pair2->second_lover_id);
        $this->assertNotSame($pair2->first_lover_id, $pair2->second_lover_id);
    }

    public function test_full_special_role_night_sequence_witch_doctor_seer_sorcerer_and_resolution(): void
    {
        $setup = $this->setupGame('535353', [
            'werewolf' => 1,
            'villager' => 1,
            'seer' => 3,
            'doctor' => 2,
            'witch' => 1,
            'sorcerer' => 1,
        ], ['witch', 'sorcerer']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        $wolf = $byRole['werewolf'][0];
        $villager = $byRole['villager'][0];
        $seer1 = $byRole['seer'][0];
        $seer2 = $byRole['seer'][1];
        $seer3 = $byRole['seer'][2];
        $doc1 = $byRole['doctor'][0];
        $doc2 = $byRole['doctor'][1];
        $witch = $byRole['witch'][0];
        $sorcerer = $byRole['sorcerer'][0];

        // Start night_intro -> expire -> night_werewolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/535353/play/state');
        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/535353/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF);

        // Werewolf selects Villager -> advances to night_witch
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/werewolf', [
                'target_participant_id' => $villager->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WITCH);

        // Non-Witch cannot submit Witch action
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villager->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/witch', ['choice' => 'skip'])
            ->assertStatus(422);

        // Witch uses Death Potion on Sorcerer -> advances to night_doctor; Heal remains unused
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/witch', [
                'choice' => 'poison',
                'target_participant_id' => $sorcerer->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_DOCTOR);

        $witchAssignment = WerewolfRoleAssignment::where('participant_id', $witch->id)->firstOrFail();
        $this->assertFalse((bool) ($witchAssignment->role_state['heal_potion_used'] ?? false));
        $this->assertTrue((bool) ($witchAssignment->role_state['poison_potion_used'] ?? false));

        // Verify S11 Witch elimination exception helper
        $specialService = app(WerewolfSpecialRoleService::class);
        $elimState = $specialService->getWitchEliminationPotionState($witch->fresh());
        $this->assertFalse($elimState['heal_allowed']);
        $this->assertFalse($elimState['can_use_death_potion']);

        // Collective Doctor voting: tie first, then both protect Villager -> advances to night_seer
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doc1->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/doctor', ['target_participant_id' => $doc1->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doc2->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/doctor', ['target_participant_id' => $doc2->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_DOCTOR)
            ->assertJsonPath('private_turn.action_payload.attempt', 2);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doc1->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/doctor', ['target_participant_id' => $villager->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doc2->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/doctor', ['target_participant_id' => $villager->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_SEER);

        // Collective Seer voting: all 3 Seers inspect Werewolf -> advances to night_sorcerer
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$seer1->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/seer', ['target_participant_id' => $wolf->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$seer2->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/seer', ['target_participant_id' => $wolf->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$seer3->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/seer', ['target_participant_id' => $wolf->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_SORCERER);

        // Seer sees private Werewolf result; Villager does NOT
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$seer1->nickname]])
            ->getJson('/game-center/werewolf/rooms/535353/play/state')
            ->assertJsonPath('seer_result.label', 'Werewolf');
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villager->nickname]])
            ->getJson('/game-center/werewolf/rooms/535353/play/state')
            ->assertJsonPath('seer_result', null);

        // Sorcerer inspects Seer -> advances to night_resolution (which holds for S11!)
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$sorcerer->nickname]])
            ->postJson('/game-center/werewolf/rooms/535353/actions/sorcerer', ['target_participant_id' => $seer1->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_RESOLUTION);

        // Sorcerer sees private IS the Seer result; Seer does NOT
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$sorcerer->nickname]])
            ->getJson('/game-center/werewolf/rooms/535353/play/state')
            ->assertJsonPath('sorcerer_result.is_seer', true);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$seer1->nickname]])
            ->getJson('/game-center/werewolf/rooms/535353/play/state')
            ->assertJsonPath('sorcerer_result', null);

        // Verify night_resolution summary: Villager saved by Doctor, Sorcerer pending poison elimination
        $summary = $room->fresh()->state_data['night_resolution'][1] ?? [];
        $this->assertTrue($summary['prevented_by_doctor']);
        $this->assertSame([$sorcerer->id], $summary['pending_eliminations']);
    }

    public function test_witch_can_submit_heal_when_victim_was_selected_for_alpha_conversion_and_self_heal_is_blocked(): void
    {
        $setup = $this->setupGame('545454', [
            'werewolf' => 1,
            'alpha_wolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'witch' => 1,
        ], ['alpha_wolf', 'witch']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        $wolf = $byRole['werewolf'][0];
        $alpha = $byRole['alpha_wolf'][0];
        $villager = $byRole['villager'][0];
        $witch = $byRole['witch'][0];

        // Enter night_intro -> expire -> night_werewolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/545454/play/state');
        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/545454/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF);

        // Pack selects Villager -> advances to night_alpha_wolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/545454/actions/werewolf', ['target_participant_id' => $villager->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/545454/actions/werewolf', ['target_participant_id' => $villager->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF);

        // Alpha converts Villager -> advances to night_witch
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/545454/actions/alpha-wolf', ['use_conversion' => true])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WITCH);

        // Witch still sees pending_victim and is NOT blocked from using Heal Potion by Alpha conversion
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->getJson('/game-center/werewolf/rooms/545454/play/state')
            ->assertJsonPath('private_turn.action_payload.pending_victim.id', $villager->id);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->postJson('/game-center/werewolf/rooms/545454/actions/witch', ['choice' => 'heal'])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_DOCTOR);

        $witchAssignment = WerewolfRoleAssignment::where('participant_id', $witch->id)->firstOrFail();
        $this->assertTrue((bool) ($witchAssignment->role_state['heal_potion_used'] ?? false));
        $this->assertSame($villager->id, $room->fresh()->state_data['night_actions'][1]['witch_healed_id']);
    }

    public function test_witch_heal_same_night_protection_works_and_rejects_already_eliminated_target(): void
    {
        $setup = $this->setupGame('555555', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'witch' => 1,
        ], ['witch']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        $wolf = $byRole['werewolf'][0];
        $villager = $byRole['villager'][0];
        $witch = $byRole['witch'][0];

        // Enter night_intro -> expire -> night_werewolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/555555/play/state');
        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/555555/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF);

        // Wolf targets Villager -> advances to night_witch
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/555555/actions/werewolf', ['target_participant_id' => $villager->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WITCH);

        // If target is already eliminated, Witch Heal must be rejected without consuming Heal Potion
        $villager->update(['participation_status' => WerewolfParticipant::STATUS_ELIMINATED]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->postJson('/game-center/werewolf/rooms/555555/actions/witch', ['choice' => 'heal'])
            ->assertStatus(422);

        $witchAssignment = WerewolfRoleAssignment::where('participant_id', $witch->id)->firstOrFail();
        $this->assertFalse((bool) ($witchAssignment->role_state['heal_potion_used'] ?? false));

        // Restore living target -> same-night Witch Heal succeeds and prevents Werewolf elimination
        $villager->update(['participation_status' => WerewolfParticipant::STATUS_ALIVE]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->postJson('/game-center/werewolf/rooms/555555/actions/witch', ['choice' => 'heal'])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_DOCTOR);

        $summary = $room->fresh()->state_data['night_resolution'][1] ?? [];
        $this->assertTrue($summary['prevented_by_witch_heal']);
        $this->assertSame([], $summary['pending_eliminations']);
    }

    public function test_oq18_option_b_simultaneous_werewolf_attack_alpha_conversion_and_witch_heal_keeps_target_alive_as_evil(): void
    {
        $setup = $this->setupGame('565656', [
            'werewolf' => 1,
            'alpha_wolf' => 1,
            'villager' => 1,
            'seer' => 2,
            'doctor' => 1,
            'witch' => 1,
        ], ['alpha_wolf', 'witch']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        $wolf = $byRole['werewolf'][0];
        $alpha = $byRole['alpha_wolf'][0];
        $seer1 = $byRole['seer'][0];
        $seer2 = $byRole['seer'][1];
        $doctor = $byRole['doctor'][0];
        $witch = $byRole['witch'][0];
        $villager = $byRole['villager'][0];

        // Enter night_intro -> expire -> night_werewolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/565656/play/state');
        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->getJson('/game-center/werewolf/rooms/565656/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WEREWOLF);

        // 1. Pack selects Seer 1 -> advances to night_alpha_wolf
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/565656/actions/werewolf', ['target_participant_id' => $seer1->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/565656/actions/werewolf', ['target_participant_id' => $seer1->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF);

        // 2. Alpha Wolf converts Seer 1 -> advances to night_witch
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$alpha->nickname]])
            ->postJson('/game-center/werewolf/rooms/565656/actions/alpha-wolf', ['use_conversion' => true])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_WITCH);

        // 3. Witch heals Seer 1 on the same night -> advances to night_doctor
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->postJson('/game-center/werewolf/rooms/565656/actions/witch', ['choice' => 'heal'])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_DOCTOR);

        // 4. Doctor protects Villager; remaining Seer 2 inspects Wolf -> reaches night_resolution
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->postJson('/game-center/werewolf/rooms/565656/actions/doctor', ['target_participant_id' => $villager->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_SEER);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$seer2->nickname]])
            ->postJson('/game-center/werewolf/rooms/565656/actions/seer', ['target_participant_id' => $wolf->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_RESOLUTION);

        // Expire night_resolution -> S11 executes night resolution -> advances to daybreak
        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villager->nickname]])
            ->getJson('/game-center/werewolf/rooms/565656/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAYBREAK);

        // OQ-18 Option B assertions: Seer 1 survives, remains converted to Evil, joins pack, loses Seer ability, keeps original history
        $converted = $seer1->fresh();
        $assignment = WerewolfRoleAssignment::where('participant_id', $seer1->id)->firstOrFail();
        $witchAssignment = WerewolfRoleAssignment::where('participant_id', $witch->id)->firstOrFail();

        $this->assertSame(WerewolfParticipant::STATUS_ALIVE, $converted->participation_status);
        $this->assertTrue((bool) $converted->is_alpha_converted);
        $this->assertSame('evil', $converted->current_faction);
        $this->assertSame('seer', $assignment->original_role);
        $this->assertSame('good', $assignment->original_faction);
        $this->assertTrue((bool) ($witchAssignment->role_state['heal_potion_used'] ?? false));
        $this->assertTrue(app(\App\Services\Werewolf\WerewolfPackService::class)->isPackMember($converted));
        $this->assertFalse(app(\App\Services\Werewolf\WerewolfSpecialRoleService::class)->hasActiveSpecialRole($converted, 'seer'));
    }
}
