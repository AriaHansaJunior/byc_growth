<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfEliminationService;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfParticipantRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfEliminationTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S11',
            'username' => 'ww_s11_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s11_' . $suffix . '@example.test',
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
                'nickname' => "ElimP{$i}",
            ])->assertStatus(200);
            $tokens["ElimP{$i}"] = $res->json('device_token');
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

    public function test_night_resolution_hunter_retaliation_and_lovers_chain_elimination(): void
    {
        $setup = $this->setupActiveRoom('717717', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'hunter' => 1,
        ], ['hunter']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $hunter */
        $hunter = $byRole['hunter'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];
        /** @var WerewolfParticipant $v2 */
        $v2 = $byRole['villager'][1];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];

        // Pair v1 and v2 as Good+Good Lovers
        $repo = new WerewolfParticipantRepository();
        $pair = $repo->createLoverPair($room, $v1, $v2);

        // Set up night_resolution where Hunter is Werewolf victim (unprotected)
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

        // Polling triggers night_resolution -> eliminates Hunter & holds for Hunter retaliation!
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->getJson('/game-center/werewolf/rooms/717717/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_RESOLUTION)
            ->assertJsonPath('private_turn.is_active_for_me', true)
            ->assertJsonPath('private_turn.action_mode', 'hunter_retaliation');

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $hunter->fresh()->participation_status);
        $this->assertSame('werewolf_attack', $hunter->fresh()->elimination_reason);

        // Non-Hunter cannot submit retaliation
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->postJson('/game-center/werewolf/rooms/717717/actions/hunter', ['target_participant_id' => $wolf->id])
            ->assertStatus(422);

        // Hunter retaliates against v1 (Lover) -> v1 AND v2 die in same resolution, advances to daybreak, no winner declared!
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->postJson('/game-center/werewolf/rooms/717717/actions/hunter', ['target_participant_id' => $v1->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAYBREAK)
            ->assertJsonPath('room.status', WerewolfRoom::STATUS_ACTIVE);

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $v1->fresh()->participation_status);
        $this->assertSame('hunter_retaliation', $v1->fresh()->elimination_reason);
        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $v2->fresh()->participation_status);
        $this->assertSame('lovers_chain', $v2->fresh()->elimination_reason);
        $this->assertSame(WerewolfLover::STATUS_DECEASED, $pair->fresh()->status);

        // No duplicate elimination events
        $this->assertSame(3, WerewolfEventLog::where('room_id', $room->id)->where('event_type', 'participant_eliminated')->count());

        // S12 boundary snapshot reflects 3 dead, 4 living (3 Good, 1 Evil)
        $summary = app(WerewolfEliminationService::class)->getPostResolutionSummary($room->fresh());
        $this->assertSame(3, $summary['living_good_count']);
        $this->assertSame(1, $summary['living_evil_count']);
        $this->assertSame(4, $summary['total_living_players']);
    }

    public function test_witch_day_vote_death_potion_exception_and_abstain_day_resolution(): void
    {
        $setup = $this->setupActiveRoom('727727', [
            'werewolf' => 2,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'witch' => 1,
        ], ['witch']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $witch */
        $witch = $byRole['witch'][0];
        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];

        // Day 1 Resolution selects Witch -> awaits Witch Death Potion
        $stateData = $room->state_data ?? [];
        $stateData['day_resolution'][1] = [
            'room_id' => $room->id,
            'round' => 1,
            'attempt' => 1,
            'selected_candidate_id' => $witch->id,
            'selected_candidate_nickname' => $witch->nickname,
            'vote_totals' => [],
            'outcome' => 'candidate_selected',
            'status' => 'pending_elimination',
            'idempotency_key' => 'day_1_attempt_1',
        ];
        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            'current_round' => 1,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData,
        ]);

        // Witch receives witch_day_poison turn; remains alive until she uses or skips Death Potion
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->getJson('/game-center/werewolf/rooms/727727/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_RESOLUTION)
            ->assertJsonPath('private_turn.is_active_for_me', true)
            ->assertJsonPath('private_turn.action_mode', 'witch_day_poison');
        $this->assertSame(WerewolfParticipant::STATUS_ALIVE, $witch->fresh()->participation_status);

        // Witch uses Death Potion on Werewolf -> both Witch & Werewolf eliminated, advances to Round 2 night_intro
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->postJson('/game-center/werewolf/rooms/727727/actions/witch-day-poison', [
                'skip' => false,
                'target_participant_id' => $wolf->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO)
            ->assertJsonPath('room.current_round', 2);

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $witch->fresh()->participation_status);
        $this->assertSame('day_vote', $witch->fresh()->elimination_reason);
        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $wolf->fresh()->participation_status);
        $this->assertSame('witch_poison', $wolf->fresh()->elimination_reason);

        // Potion cannot be reused
        $witchAssignment = WerewolfRoleAssignment::where('participant_id', $witch->id)->firstOrFail();
        $this->assertTrue((bool) ($witchAssignment->role_state['poison_potion_used'] ?? false));

        // No-elimination abstain day_resolution test
        $stateData2 = $room->fresh()->state_data ?? [];
        $stateData2['day_resolution'][2] = [
            'room_id' => $room->id,
            'round' => 2,
            'attempt' => 1,
            'selected_candidate_id' => null,
            'outcome' => 'no_elimination_abstain',
            'status' => 'pending_resolution',
            'idempotency_key' => 'day_2_abstain',
        ];
        $room->fresh()->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            'current_round' => 2,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData2,
        ]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->getJson('/game-center/werewolf/rooms/727727/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO)
            ->assertJsonPath('room.current_round', 3);
    }

    public function test_hunter_lover_chain_triggers_retaliation_once_and_blocks_polling_until_resolved(): void
    {
        $setup = $this->setupActiveRoom('737737', [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'hunter' => 1,
        ], ['hunter']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $hunter */
        $hunter = $byRole['hunter'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];
        /** @var WerewolfParticipant $v2 */
        $v2 = $byRole['villager'][1];

        // Pair v1 and Hunter as Good+Good Lovers
        $repo = new WerewolfParticipantRepository();
        $pair = $repo->createLoverPair($room, $v1, $hunter);

        // Day 1 Resolution selects v1 -> v1 dies by day_vote, Hunter dies by lovers_chain, holds for Hunter retaliation
        $stateData = $room->state_data ?? [];
        $stateData['day_resolution'][1] = [
            'room_id' => $room->id,
            'round' => 1,
            'attempt' => 1,
            'selected_candidate_id' => $v1->id,
            'selected_candidate_nickname' => $v1->nickname,
            'vote_totals' => [],
            'outcome' => 'candidate_selected',
            'status' => 'pending_elimination',
            'idempotency_key' => 'day_1_hunter_lover',
        ];
        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            'current_round' => 1,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData,
        ]);

        // Repeated polling stays gated at awaiting_hunter
        for ($i = 0; $i < 2; $i++) {
            $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
                ->getJson('/game-center/werewolf/rooms/737737/play/state')
                ->assertStatus(200)
                ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_RESOLUTION)
                ->assertJsonPath('private_turn.is_active_for_me', true)
                ->assertJsonPath('private_turn.action_mode', 'hunter_retaliation');
        }

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $v1->fresh()->participation_status);
        $this->assertSame('day_vote', $v1->fresh()->elimination_reason);
        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $hunter->fresh()->participation_status);
        $this->assertSame('lovers_chain', $hunter->fresh()->elimination_reason);
        $this->assertSame(WerewolfLover::STATUS_DECEASED, $pair->fresh()->status);

        // Hunter cannot target self or already dead lover
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->postJson('/game-center/werewolf/rooms/737737/actions/hunter', ['target_participant_id' => $hunter->id])
            ->assertStatus(422);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->postJson('/game-center/werewolf/rooms/737737/actions/hunter', ['target_participant_id' => $v1->id])
            ->assertStatus(422);

        // Hunter retaliates against v2 -> advances to Round 2 night_intro, no winner declared
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->postJson('/game-center/werewolf/rooms/737737/actions/hunter', ['target_participant_id' => $v2->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO)
            ->assertJsonPath('room.current_round', 2)
            ->assertJsonPath('room.status', WerewolfRoom::STATUS_ACTIVE);

        // Retaliation cannot be submitted a second time
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->postJson('/game-center/werewolf/rooms/737737/actions/hunter', ['target_participant_id' => $wolf->id])
            ->assertStatus(422);

        $this->assertSame(3, WerewolfEventLog::where('room_id', $room->id)->where('event_type', 'participant_eliminated')->count());
        $summary = app(WerewolfEliminationService::class)->getPostResolutionSummary($room->fresh());
        $this->assertSame(3, $summary['living_good_count']);
        $this->assertSame(1, $summary['living_evil_count']);
        $this->assertSame(4, $summary['total_living_players']);
    }

    public function test_independent_both_lovers_duplicate_death_sources_and_used_witch_potion_skip(): void
    {
        $setup = $this->setupActiveRoom('747747', [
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

        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];
        /** @var WerewolfParticipant $v2 */
        $v2 = $byRole['villager'][1];
        /** @var WerewolfParticipant $witch */
        $witch = $byRole['witch'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];

        $repo = new WerewolfParticipantRepository();
        $pair = $repo->createLoverPair($room, $v1, $v2);

        // Both Lovers independently targeted in the same night + duplicate ID in pending_eliminations
        $stateData = $room->state_data ?? [];
        $stateData['night_resolution'][1] = [
            'werewolf_victim_id' => $v1->id,
            'alpha_converted' => false,
            'doctor_protected_id' => $doctor->id,
            'witch_healed_id' => null,
            'witch_poisoned_id' => $v2->id,
            'prevented_by_doctor' => false,
            'prevented_by_witch_heal' => false,
            'pending_eliminations' => [$v1->id, $v2->id, $v1->id],
        ];
        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_NIGHT_RESOLUTION,
            'current_round' => 1,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData,
        ]);

        // Polling resolves night_resolution once and advances to daybreak
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->getJson('/game-center/werewolf/rooms/747747/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAYBREAK);

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $v1->fresh()->participation_status);
        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $v2->fresh()->participation_status);
        $this->assertSame(WerewolfLover::STATUS_DECEASED, $pair->fresh()->status);
        $this->assertSame(2, WerewolfEventLog::where('room_id', $room->id)->where('event_type', 'participant_eliminated')->count());

        // Mark Witch Death Potion as already used; Day vote on Witch must NOT open witch_day_poison window
        $witchAssignment = WerewolfRoleAssignment::where('participant_id', $witch->id)->firstOrFail();
        $witchAssignment->update(['role_state' => ['heal_potion_used' => false, 'poison_potion_used' => true]]);

        $stateData2 = $room->fresh()->state_data ?? [];
        $stateData2['day_resolution'][1] = [
            'room_id' => $room->id,
            'round' => 1,
            'attempt' => 1,
            'selected_candidate_id' => $witch->id,
            'selected_candidate_nickname' => $witch->nickname,
            'vote_totals' => [],
            'outcome' => 'candidate_selected',
            'status' => 'pending_elimination',
            'idempotency_key' => 'day_1_used_witch',
        ];
        $room->fresh()->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            'current_round' => 1,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData2,
        ]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->getJson('/game-center/werewolf/rooms/747747/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO)
            ->assertJsonPath('room.current_round', 2);

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $witch->fresh()->participation_status);
        $this->assertSame('day_vote', $witch->fresh()->elimination_reason);
    }

    public function test_witch_and_hunter_60s_timeouts_auto_skip_and_polling_does_not_bump_state_version(): void
    {
        $setup = $this->setupActiveRoom('757757', [
            'werewolf' => 1,
            'villager' => 1,
            'seer' => 2,
            'doctor' => 1,
            'witch' => 1,
            'hunter' => 1,
        ], ['witch', 'hunter']);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $witch */
        $witch = $byRole['witch'][0];
        /** @var WerewolfParticipant $hunter */
        $hunter = $byRole['hunter'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];

        // 1. Witch Day-vote Death Potion window: repeated gate/poll before 60s must NOT bump state_version
        $stateData = $room->state_data ?? [];
        $stateData['day_resolution'][1] = [
            'room_id' => $room->id,
            'round' => 1,
            'attempt' => 1,
            'selected_candidate_id' => $witch->id,
            'selected_candidate_nickname' => $witch->nickname,
            'vote_totals' => [],
            'outcome' => 'candidate_selected',
            'status' => 'pending_elimination',
            'idempotency_key' => 'day_1_witch_timeout',
        ];
        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            'current_round' => 1,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData,
        ]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$witch->nickname]])
            ->getJson('/game-center/werewolf/rooms/757757/play/state')
            ->assertStatus(200)
            ->assertJsonPath('private_turn.action_mode', 'witch_day_poison');

        $versionAfterOpen = (int) $room->fresh()->state_version;
        $elimService = app(WerewolfEliminationService::class);
        $this->assertFalse($elimService->handleDayResolutionGate($room->fresh(), 'poll_check'));
        $this->assertSame($versionAfterOpen, (int) $room->fresh()->state_version);

        // Travel 61 seconds -> Witch Death Potion auto-skips, Witch eliminated, advances to Round 2 night_intro
        $this->travel(61)->seconds();

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->getJson('/game-center/werewolf/rooms/757757/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO)
            ->assertJsonPath('room.current_round', 2);

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $witch->fresh()->participation_status);
        $this->assertSame('day_vote', $witch->fresh()->elimination_reason);
        $this->assertSame('timed_out_skipped', $room->fresh()->state_data['day_resolution'][1]['witch_day_decision'] ?? null);

        // 2. Hunter Retaliation 60s timeout auto-skips and advances to daybreak
        $stateData2 = $room->fresh()->state_data ?? [];
        $stateData2['night_resolution'][2] = [
            'werewolf_victim_id' => $hunter->id,
            'alpha_converted' => false,
            'doctor_protected_id' => $doctor->id,
            'witch_healed_id' => null,
            'witch_poisoned_id' => null,
            'prevented_by_doctor' => false,
            'prevented_by_witch_heal' => false,
            'pending_eliminations' => [$hunter->id],
        ];
        $room->fresh()->update([
            'current_phase' => WerewolfModeratorService::PHASE_NIGHT_RESOLUTION,
            'current_round' => 2,
            'phase_started_at' => now()->subMinute(),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => $stateData2,
        ]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$hunter->nickname]])
            ->getJson('/game-center/werewolf/rooms/757757/play/state')
            ->assertStatus(200)
            ->assertJsonPath('private_turn.action_mode', 'hunter_retaliation');

        $hunterVersion = (int) $room->fresh()->state_version;
        $this->assertFalse($elimService->handleNightResolutionGate($room->fresh(), 'poll_check'));
        $this->assertSame($hunterVersion, (int) $room->fresh()->state_version);

        // Travel 61 seconds -> Hunter retaliation auto-skips and advances to daybreak
        $this->travel(61)->seconds();

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->getJson('/game-center/werewolf/rooms/757757/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAYBREAK);

        $hunterAssignment = WerewolfRoleAssignment::where('participant_id', $hunter->id)->firstOrFail();
        $this->assertTrue((bool) ($hunterAssignment->role_state['retaliation_used'] ?? false));
        $this->assertTrue((bool) ($hunterAssignment->role_state['retaliation_timed_out'] ?? false));
    }
}
