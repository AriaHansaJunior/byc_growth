<?php

namespace Tests\Feature;

use App\Models\Werewolf\WerewolfAction;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfLover;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfActionRepository;
use App\Services\Werewolf\WerewolfEventLogger;
use App\Services\Werewolf\WerewolfParticipantRepository;
use App\Services\Werewolf\WerewolfRoomRepository;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\TestCase;

class WerewolfDatabaseFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestRoom(string $code = '004819'): WerewolfRoom
    {
        $repo = new WerewolfRoomRepository();

        return $repo->create([
            'room_code' => $code,
            'player_capacity' => 7,
            'joined_players_count' => 0,
            'status' => WerewolfRoom::STATUS_WAITING,
            'role_distribution' => [
                'werewolf' => 2,
                'villager' => 3,
                'seer' => 1,
                'doctor' => 1,
            ],
            'enabled_optional_roles' => ['witch', 'cupid'],
            'phase_durations' => [
                'role_turn' => 60,
                'cupid' => 120,
                'discussion' => 300,
            ],
            'current_phase' => 'lobby',
            'current_round' => 0,
        ]);
    }

    public function test_room_creation_and_independent_state_per_room(): void
    {
        $roomRepo = new WerewolfRoomRepository();
        $roomA = $this->createTestRoom('001122');
        $roomB = $this->createTestRoom('003344');

        $roomRepo->updatePhaseState($roomA, 'night_werewolf', 1, now(), now()->addMinute(), ['tie' => false]);

        $roomA->refresh();
        $roomB->refresh();

        $this->assertSame('001122', $roomA->room_code);
        $this->assertSame('night_werewolf', $roomA->current_phase);
        $this->assertSame(1, $roomA->current_round);
        $this->assertSame(2, $roomA->state_version);

        $this->assertSame('lobby', $roomB->current_phase);
        $this->assertSame(0, $roomB->current_round);
        $this->assertSame(1, $roomB->state_version);
    }

    public function test_guest_participant_without_user_relationship_and_nickname_uniqueness(): void
    {
        $room = $this->createTestRoom('005566');
        $participantRepo = new WerewolfParticipantRepository();

        $p1 = $participantRepo->createParticipant($room, [
            'nickname' => 'Alex',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('raw-secret-token-1'),
            'participant_type' => WerewolfParticipant::TYPE_PLAYER,
        ]);

        $this->assertSame($room->id, $p1->room->id);
        $this->assertCount(1, $room->participants);

        $found = $participantRepo->findByRawToken($room, 'raw-secret-token-1');
        $this->assertNotNull($found);
        $this->assertSame($p1->id, $found->id);

        $this->expectException(QueryException::class);
        $participantRepo->createParticipant($room, [
            'nickname' => 'Alex',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('raw-secret-token-2'),
            'participant_type' => WerewolfParticipant::TYPE_PLAYER,
        ]);
    }

    public function test_spectator_cannot_receive_role_assignment_and_sensitive_fields_are_hidden(): void
    {
        $room = $this->createTestRoom('007788');
        $participantRepo = new WerewolfParticipantRepository();

        $player = $participantRepo->createParticipant($room, [
            'nickname' => 'Bella',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('token-bella'),
            'participant_type' => WerewolfParticipant::TYPE_PLAYER,
            'current_faction' => 'good',
        ]);

        $assignment = $participantRepo->assignRole($player, 'doctor', 'good', ['self_protected_last' => false]);
        $this->assertSame($player->id, $assignment->participant->id);

        // Automatic serialization must hide sensitive fields
        $participantSerialized = $player->fresh('roleAssignment')->toArray();
        $this->assertArrayNotHasKey('device_token_hash', $participantSerialized);
        $this->assertArrayNotHasKey('current_faction', $participantSerialized);
        $this->assertArrayNotHasKey('role_assignment', $participantSerialized);

        $assignmentSerialized = $assignment->toArray();
        $this->assertArrayNotHasKey('assigned_role', $assignmentSerialized);
        $this->assertArrayNotHasKey('original_role', $assignmentSerialized);
        $this->assertArrayNotHasKey('original_faction', $assignmentSerialized);

        // Explicit private accessor still provides authorized role data
        $this->assertSame('doctor', $assignment->toPrivateArray()['assigned_role']);

        // Spectator rejection
        $spectator = $participantRepo->createParticipant($room, [
            'nickname' => 'Watcher',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('token-watcher'),
            'participant_type' => WerewolfParticipant::TYPE_SPECTATOR,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $participantRepo->assignRole($spectator, 'villager', 'good');
    }

    public function test_multiple_actions_per_actor_and_targeting_same_participant(): void
    {
        $room = $this->createTestRoom('008899');
        $participantRepo = new WerewolfParticipantRepository();
        $actionRepo = new WerewolfActionRepository();

        $wolf1 = $participantRepo->createParticipant($room, [
            'nickname' => 'WolfOne',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('w1'),
        ]);
        $wolf2 = $participantRepo->createParticipant($room, [
            'nickname' => 'WolfTwo',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('w2'),
        ]);
        $victim = $participantRepo->createParticipant($room, [
            'nickname' => 'TargetGuy',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('v1'),
        ]);

        // Same actor submits multiple actions (initial vote + revote)
        $a1 = $actionRepo->recordAction($room, $wolf1, 'werewolf_vote', 'night_werewolf', 1, $victim, 1, 0);
        $a2 = $actionRepo->recordAction($room, $wolf1, 'werewolf_vote', 'night_werewolf', 1, $victim, 1, 1);
        // Second actor targets same victim
        $a3 = $actionRepo->recordAction($room, $wolf2, 'werewolf_vote', 'night_werewolf', 1, $victim, 1, 0);

        $this->assertCount(2, $wolf1->submittedActions);
        $this->assertCount(3, $victim->targetedActions);
        $this->assertSame($a1->room_id, $a2->room_id);
        $this->assertSame($a3->target_participant_id, $victim->id);
    }

    public function test_event_logs_lovers_and_cascade_deletion(): void
    {
        $room = $this->createTestRoom('009900');
        $participantRepo = new WerewolfParticipantRepository();
        $logger = new WerewolfEventLogger();

        $cupid = $participantRepo->createParticipant($room, [
            'nickname' => 'CupidPlayer',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('c1'),
        ]);
        $lover1 = $participantRepo->createParticipant($room, [
            'nickname' => 'Romeo',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('l1'),
        ]);
        $lover2 = $participantRepo->createParticipant($room, [
            'nickname' => 'Juliet',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('l2'),
        ]);

        $pair = $participantRepo->createLoverPair($room, $lover1, $lover2, $cupid);
        $this->assertSame($lover1->id, $pair->firstLover->id);
        $this->assertSame($lover2->id, $pair->secondLover->id);

        $logger->log($room, 'game_started', 'role_reveal', 0, WerewolfEventLog::VISIBILITY_PUBLIC);
        $logger->log($room, 'cupid_paired', 'cupid', 0, WerewolfEventLog::VISIBILITY_ADMIN_ONLY, $cupid, $lover1);

        $this->assertCount(1, $logger->getPublicLogs($room));
        $this->assertCount(2, $logger->getModeratorLogs($room));

        $roomId = $room->id;
        $room->delete();

        $this->assertSame(0, WerewolfParticipant::where('room_id', $roomId)->count());
        $this->assertSame(0, WerewolfRoleAssignment::where('room_id', $roomId)->count());
        $this->assertSame(0, WerewolfAction::where('room_id', $roomId)->count());
        $this->assertSame(0, WerewolfEventLog::where('room_id', $roomId)->count());
        $this->assertSame(0, WerewolfLover::where('room_id', $roomId)->count());
    }

    public function test_cupid_cannot_select_self_or_pair_same_person_with_self(): void
    {
        $room = $this->createTestRoom('004455');
        $participantRepo = new WerewolfParticipantRepository();

        $cupid = $participantRepo->createParticipant($room, [
            'nickname' => 'CupidActor',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('cupid-self'),
        ]);
        $partner1 = $participantRepo->createParticipant($room, [
            'nickname' => 'PartnerOne',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('partner-one'),
        ]);
        $partner2 = $participantRepo->createParticipant($room, [
            'nickname' => 'PartnerTwo',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('partner-two'),
        ]);

        // Cupid selecting themselves as a Lover is forbidden
        try {
            $participantRepo->createLoverPair($room, $cupid, $partner1, $cupid);
            $this->fail('Expected InvalidArgumentException when Cupid selects self.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Cupid cannot select themselves', $e->getMessage());
        }

        // Valid pair of two different non-Cupid players succeeds
        $validPair = $participantRepo->createLoverPair($room, $partner1, $partner2, $cupid);
        $this->assertSame($cupid->id, $validPair->cupid_participant_id);
        $this->assertSame($partner1->id, $validPair->first_lover_id);
        $this->assertSame($partner2->id, $validPair->second_lover_id);

        // Pairing the exact same participant with themselves is rejected
        $other = $participantRepo->createParticipant($room, [
            'nickname' => 'SoloPlayer',
            'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken('solo-player'),
        ]);

        $this->expectException(InvalidArgumentException::class);
        $participantRepo->createLoverPair($room, $other, $other, $cupid);
    }
}
