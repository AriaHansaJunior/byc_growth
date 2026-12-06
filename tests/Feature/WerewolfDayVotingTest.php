<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfParticipantRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfDayVotingTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S10',
            'username' => 'ww_s10_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s10_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => ['games'],
        ]);
    }

    private function setupDayDiscussionGame(string $code): array
    {
        $admin = $this->createAdmin();
        $roleDist = [
            'werewolf' => 1,
            'villager' => 2,
            'seer' => 2,
            'doctor' => 1,
            'mayor' => 1,
        ];
        $capacity = array_sum($roleDist);

        $room = WerewolfRoom::create([
            'room_code' => $code,
            'player_capacity' => $capacity,
            'joined_players_count' => 0,
            'status' => WerewolfRoom::STATUS_WAITING,
            'role_distribution' => $roleDist,
            'enabled_optional_roles' => ['mayor'],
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
                'nickname' => "DayP{$i}",
            ])->assertStatus(200);
            $tokens["DayP{$i}"] = $res->json('device_token');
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

        // Transition directly into Day 1 Discussion
        $room->fresh()->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_DISCUSSION,
            'current_round' => 1,
            'phase_started_at' => now(),
            'phase_deadline_at' => now()->addSeconds(300),
        ]);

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

    public function test_day_discussion_mayor_claim_tie_revote_and_day_resolution_handoff(): void
    {
        $setup = $this->setupDayDiscussionGame('616161');
        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $admin = $setup['admin'];
        $tokens = $setup['tokens'];
        $byRole = $setup['byRole'];

        /** @var WerewolfParticipant $mayor */
        $mayor = $byRole['mayor'][0];
        /** @var WerewolfParticipant $wolf */
        $wolf = $byRole['werewolf'][0];
        /** @var WerewolfParticipant $doctor */
        $doctor = $byRole['doctor'][0];
        /** @var WerewolfParticipant $v1 */
        $v1 = $byRole['villager'][0];
        /** @var WerewolfParticipant $v2 */
        $v2 = $byRole['villager'][1];
        /** @var WerewolfParticipant $s1 */
        $s1 = $byRole['seer'][0];
        /** @var WerewolfParticipant $s2 */
        $s2 = $byRole['seer'][1];

        // Third Faction Lovers (Wolf + Villager 1) remain eligible voters & targets
        $repo = new WerewolfParticipantRepository();
        $repo->createLoverPair($room, $wolf, $v1);
        $wolf->update(['current_faction' => 'lovers']);
        $v1->update(['current_faction' => 'lovers']);

        // During day_discussion: Mayor sees can_claim_mayor = true; Villager sees false
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$mayor->nickname]])
            ->getJson('/game-center/werewolf/rooms/616161/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_DISCUSSION)
            ->assertJsonPath('can_claim_mayor', true);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->getJson('/game-center/werewolf/rooms/616161/play/state')
            ->assertJsonPath('can_claim_mayor', false);

        // Non-Mayor cannot claim Mayor
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/mayor-claim')
            ->assertStatus(422);

        // Mayor claims -> public announcement broadcast, cannot claim twice
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$mayor->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/mayor-claim')
            ->assertStatus(200)
            ->assertJsonPath('can_claim_mayor', false)
            ->assertJsonPath('public_announcements.0.type', 'mayor_revealed');

        // Admin fast-forwards Day Discussion -> Day Voting
        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/proceed-voting")
            ->assertStatus(200)
            ->assertJsonPath('snapshot.moderator.current_phase', WerewolfModeratorService::PHASE_DAY_VOTING);
        Auth::guard('admin')->logout();

        // Self-voting rejected
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', [
                'target_participant_id' => $v1->id,
            ])
            ->assertStatus(422);

        // Spectator cannot vote
        $this->flushHeaders();
        $spec = $this->postJson('/game-center/werewolf/join', [
            'room_code' => '616161',
            'nickname' => 'DaySpectator',
        ])->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $spec->json('device_token')])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', [
                'target_participant_id' => $wolf->id,
            ])
            ->assertStatus(422);

        // Create a weighted tie in Attempt #1:
        // Mayor (weight 3) + v1 (1) + v2 (1) = 5 votes for Wolf
        // s1 (1) + s2 (1) + doctor (1) + wolf -> wait: wolf votes Doctor (1), s1/s2/doctor vote v2 (3)?
        // Let's make exact 4 vs 4 tie or 3 vs 3 tie:
        // Mayor (3) votes Wolf (=3). v1(1)+v2(1)+s1(1) = 3 votes for Doctor. s2(1)+doctor(1)+wolf(1) = 3 votes for v1!
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$mayor->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $wolf->id])
            ->assertStatus(200);

        // Duplicate vote in same attempt rejected
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$mayor->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $doctor->id])
            ->assertStatus(422);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $doctor->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v2->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $doctor->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$s1->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $doctor->id])
            ->assertStatus(200);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$s2->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $v1->id])
            ->assertStatus(200);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $v1->id])
            ->assertStatus(200);

        // 7th vote creates 3-way tie (3 vs 3 vs 3) -> stays in day_voting, Attempt #2 starts!
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $v1->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_VOTING)
            ->assertJsonPath('private_turn.action_payload.attempt', 2)
            ->assertJsonPath('private_turn.action_payload.is_revote', true);

        // Attempt #2: Mayor (3) + v1 (1) + v2 (1) = 5 for Wolf; others vote Doctor (4) -> Wolf wins!
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$mayor->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $wolf->id]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v1->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $wolf->id]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v2->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $wolf->id]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$s1->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $doctor->id]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$s2->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $doctor->id]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$doctor->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $wolf->id]);

        $finalVote = $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolf->nickname]])
            ->postJson('/game-center/werewolf/rooms/616161/actions/day-vote', ['target_participant_id' => $doctor->id])
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_RESOLUTION)
            ->assertJsonPath('day_results.selected_candidate_nickname', $wolf->nickname)
            ->assertJsonPath('day_results.status', 'pending_elimination');

        // Public day_results must NEVER leak voter identities or roles
        $finalVote->assertJsonMissing(['actor_participant_id', 'werewolf', 'lovers']);

        // S10 MUST NOT eliminate the player before day_resolution runs (remains alive until S11 resolution!)
        $this->assertSame(WerewolfParticipant::STATUS_ALIVE, $wolf->fresh()->participation_status);

        // Once day_resolution deadline expires, S11 handler executes elimination (+ Lovers chain) & S12 completes Good Victory (last Werewolf eliminated)
        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$v2->nickname]])
            ->getJson('/game-center/werewolf/rooms/616161/play/state')
            ->assertJsonPath('room.status', WerewolfRoom::STATUS_COMPLETED)
            ->assertJsonPath('room.winning_faction', 'good');

        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $wolf->fresh()->participation_status);
        $this->assertSame(WerewolfParticipant::STATUS_ELIMINATED, $v1->fresh()->participation_status);
    }

    public function test_day_voting_timeout_treats_non_voters_as_abstain(): void
    {
        $setup = $this->setupDayDiscussionGame('626262');
        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $anyToken = array_values($tokens)[0];

        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_VOTING,
            'current_round' => 1,
            'phase_started_at' => now()->subMinutes(2),
            'phase_deadline_at' => now()->subSecond(),
        ]);

        // Zero votes submitted before deadline -> all abstain -> advances to day_resolution with no candidate
        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken])
            ->getJson('/game-center/werewolf/rooms/626262/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_RESOLUTION)
            ->assertJsonPath('day_results.outcome', 'no_elimination_abstain')
            ->assertJsonPath('day_results.selected_candidate_nickname', null);
    }
}
