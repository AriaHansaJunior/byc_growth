<?php

namespace App\Http\Controllers\GameCenter\Werewolf;

use App\Http\Controllers\Controller;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfDayVotingService;
use App\Services\Werewolf\WerewolfEliminationService;
use App\Services\Werewolf\WerewolfGuideCatalog;
use App\Services\Werewolf\WerewolfLobbyService;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfPackService;
use App\Services\Werewolf\WerewolfRoleAssignmentService;
use App\Services\Werewolf\WerewolfSpecialRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WerewolfMemberController extends Controller
{
    public function __construct(
        protected WerewolfGuideCatalog $catalog,
        protected WerewolfLobbyService $lobbyService,
        protected WerewolfRoleAssignmentService $roleAssignmentService,
        protected WerewolfModeratorService $moderatorService,
        protected WerewolfPackService $packService,
        protected WerewolfSpecialRoleService $specialRoleService,
        protected WerewolfDayVotingService $dayVotingService,
        protected WerewolfEliminationService $eliminationService
    ) {
    }

    /**
     * Display the Member / Guest Werewolf landing page with Join Room form.
     */
    public function index(): View
    {
        return view('games.game-center.werewolf.index');
    }

    /**
     * Display the Member How to Play guide.
     */
    public function howToPlay(): View
    {
        return view('games.game-center.werewolf.how-to-play', [
            'steps' => $this->catalog->getHowToPlaySteps(),
        ]);
    }

    /**
     * Display the Member Character Roles gallery.
     */
    public function roles(): View
    {
        $roles = collect($this->catalog->getRoles());

        return view('games.game-center.werewolf.roles', [
            'coreRoles' => $roles->where('is_core', true)->values()->all(),
            'optionalRoles' => $roles->where('is_core', false)->values()->all(),
        ]);
    }

    /**
     * Register a guest player/spectator or reconnect an existing device identity via header token.
     */
    public function join(Request $request): JsonResponse
    {
        $rawToken = $request->header('X-Werewolf-Device-Token');

        $result = $this->lobbyService->joinOrReconnect(
            $request->input('room_code'),
            $request->input('nickname'),
            is_string($rawToken) ? $rawToken : null
        );

        /** @var WerewolfRoom $room */
        $room = $result['room'];
        $participant = $result['participant'];

        return response()->json([
            'success' => true,
            'reconnected' => $result['reconnected'],
            'device_token' => $result['device_token'],
            'room_code' => $room->room_code,
            'redirect_url' => route('werewolf.member.waiting', ['roomCode' => $room->room_code]),
            'self' => [
                'nickname' => $participant->nickname,
                'participant_type' => $participant->participant_type,
                'participation_status' => $participant->participation_status,
                'connection_status' => $participant->connection_status,
            ],
        ]);
    }

    /**
     * Render the neutral waiting/spectator room shell (identity restored client-side via localStorage + header).
     */
    public function waiting(string $roomCode): View
    {
        return view('games.game-center.werewolf.rooms.waiting', [
            'roomCode' => $roomCode,
            'heartbeatIntervalSeconds' => WerewolfLobbyService::HEARTBEAT_INTERVAL_SECONDS,
            'waitingPollSeconds' => WerewolfLobbyService::MEMBER_WAITING_POLL_SECONDS,
        ]);
    }

    /**
     * Return strictly scoped status for the authenticated guest device token in this room.
     */
    public function joinStatus(Request $request, string $roomCode): JsonResponse
    {
        $rawToken = (string) $request->header('X-Werewolf-Device-Token', '');
        $resolved = $this->lobbyService->resolveParticipant($roomCode, $rawToken);

        if ($resolved === null) {
            return response()->json([
                'success' => false,
                'error' => 'Session not found for this room.',
            ], 401);
        }

        return response()->json(array_merge(
            ['success' => true],
            $this->lobbyService->buildMemberStatusPayload($resolved['room'], $resolved['participant'])
        ));
    }

    /**
     * Record a lightweight heartbeat from the guest's device.
     */
    public function heartbeat(Request $request, string $roomCode): JsonResponse
    {
        $rawToken = (string) $request->header('X-Werewolf-Device-Token', '');
        $payload = $this->lobbyService->recordHeartbeat($roomCode, $rawToken);

        if ($payload === null) {
            return response()->json([
                'success' => false,
                'error' => 'Session not found for this room.',
            ], 401);
        }

        return response()->json(array_merge(['success' => true], $payload));
    }

    /**
     * Render the private role reveal page shell (no role data in initial HTML).
     */
    public function roleReveal(string $roomCode): View
    {
        return view('games.game-center.werewolf.rooms.role-reveal', [
            'roomCode' => $roomCode,
            'heartbeatIntervalSeconds' => WerewolfLobbyService::HEARTBEAT_INTERVAL_SECONDS,
            'waitingPollSeconds' => WerewolfLobbyService::MEMBER_WAITING_POLL_SECONDS,
        ]);
    }

    /**
     * Return the authenticated player's own private role information.
     */
    public function myRole(Request $request, string $roomCode): JsonResponse
    {
        $rawToken = (string) $request->header('X-Werewolf-Device-Token', '');
        $resolved = $this->lobbyService->resolveParticipant($roomCode, $rawToken);

        if ($resolved === null) {
            return response()->json([
                'success' => false,
                'error' => 'Session not found for this room.',
            ], 401);
        }

        if ($resolved['participant']->participant_type !== \App\Models\Werewolf\WerewolfParticipant::TYPE_PLAYER) {
            return response()->json([
                'success' => false,
                'error' => 'Spectators do not receive a playable role.',
            ], 403);
        }

        $payload = $this->roleAssignmentService->getPrivateRoleForParticipant(
            $resolved['room'],
            $resolved['participant']
        );

        return response()->json(array_merge(['success' => true], $payload));
    }

    /**
     * Confirm that the authenticated player has read their private role.
     */
    public function confirmMyRole(Request $request, string $roomCode): JsonResponse
    {
        $rawToken = (string) $request->header('X-Werewolf-Device-Token', '');
        $resolved = $this->lobbyService->resolveParticipant($roomCode, $rawToken);

        if ($resolved === null) {
            return response()->json([
                'success' => false,
                'error' => 'Session not found for this room.',
            ], 401);
        }

        if ($resolved['participant']->participant_type !== \App\Models\Werewolf\WerewolfParticipant::TYPE_PLAYER) {
            return response()->json([
                'success' => false,
                'error' => 'Spectators cannot confirm role cards.',
            ], 403);
        }

        $payload = $this->roleAssignmentService->confirmRoleRead(
            $resolved['room'],
            $resolved['participant']
        );

        return response()->json(array_merge(['success' => true], $payload));
    }

    /**
     * Render the synchronized Player & Spectator Narration / Active-Role Stage shell.
     */
    public function play(string $roomCode): View
    {
        return view('games.game-center.werewolf.rooms.play', [
            'roomCode' => $roomCode,
            'heartbeatIntervalSeconds' => WerewolfLobbyService::HEARTBEAT_INTERVAL_SECONDS,
        ]);
    }

    /**
     * Return the current anti-cheating gated phase state for the authenticated device.
     */
    public function playState(Request $request, string $roomCode): JsonResponse
    {
        $rawToken = (string) $request->header('X-Werewolf-Device-Token', '');
        $resolved = $this->lobbyService->resolveParticipant($roomCode, $rawToken);

        if ($resolved === null) {
            return response()->json([
                'success' => false,
                'error' => 'Session not found for this room.',
            ], 401);
        }

        $state = $this->moderatorService->buildPlayerPhaseState(
            $resolved['room'],
            $resolved['participant']
        );

        return response()->json(array_merge(['success' => true], $state));
    }

    /**
     * Submit an individual Werewolf pack member's target vote.
     */
    public function submitWerewolfTarget(Request $request, string $roomCode): JsonResponse
    {
        $rawToken = (string) $request->header('X-Werewolf-Device-Token', '');
        $resolved = $this->lobbyService->resolveParticipant($roomCode, $rawToken);

        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $targetId = (int) $request->input('target_participant_id', 0);
        $updatedRoom = $this->packService->submitWerewolfTarget(
            $resolved['room'],
            $resolved['participant'],
            $targetId,
            $this->moderatorService
        );

        $state = $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh());

        return response()->json(array_merge(['success' => true], $state));
    }

    /**
     * Submit Alpha Wolf's one-time conversion decision (use_conversion: true/false).
     */
    public function submitAlphaDecision(Request $request, string $roomCode): JsonResponse
    {
        $rawToken = (string) $request->header('X-Werewolf-Device-Token', '');
        $resolved = $this->lobbyService->resolveParticipant($roomCode, $rawToken);

        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $useConversion = filter_var($request->input('use_conversion', false), FILTER_VALIDATE_BOOLEAN);
        $updatedRoom = $this->packService->submitAlphaDecision(
            $resolved['room'],
            $resolved['participant'],
            $useConversion,
            $this->moderatorService
        );

        $state = $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh());

        return response()->json(array_merge(['success' => true], $state));
    }

    public function submitCupidPairing(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $updatedRoom = $this->specialRoleService->submitCupidPairing(
            $resolved['room'],
            $resolved['participant'],
            (int) $request->input('first_lover_id', 0),
            (int) $request->input('second_lover_id', 0),
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function submitDoctorTarget(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $updatedRoom = $this->specialRoleService->submitDoctorTarget(
            $resolved['room'],
            $resolved['participant'],
            (int) $request->input('target_participant_id', 0),
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function submitSeerTarget(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $updatedRoom = $this->specialRoleService->submitSeerTarget(
            $resolved['room'],
            $resolved['participant'],
            (int) $request->input('target_participant_id', 0),
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function submitWitchAction(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $targetId = $request->input('target_participant_id');
        $updatedRoom = $this->specialRoleService->submitWitchAction(
            $resolved['room'],
            $resolved['participant'],
            (string) $request->input('choice', 'skip'),
            $targetId !== null ? (int) $targetId : null,
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function submitSorcererTarget(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $updatedRoom = $this->specialRoleService->submitSorcererTarget(
            $resolved['room'],
            $resolved['participant'],
            (int) $request->input('target_participant_id', 0),
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function submitDayVote(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $targetId = $request->boolean('abstain')
            ? null
            : (($rawTarget = (int) $request->input('target_participant_id', 0)) > 0 ? $rawTarget : null);

        $updatedRoom = $this->dayVotingService->submitDayVote(
            $resolved['room'],
            $resolved['participant'],
            $targetId,
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function claimMayorIdentity(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $updatedRoom = $this->dayVotingService->claimMayorIdentity(
            $resolved['room'],
            $resolved['participant']
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function submitHunterRetaliation(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $updatedRoom = $this->eliminationService->submitHunterRetaliation(
            $resolved['room'],
            $resolved['participant'],
            (int) $request->input('target_participant_id', 0),
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }

    public function submitWitchDayDeathPotion(Request $request, string $roomCode): JsonResponse
    {
        $resolved = $this->lobbyService->resolveParticipant($roomCode, (string) $request->header('X-Werewolf-Device-Token', ''));
        if ($resolved === null) {
            return response()->json(['success' => false, 'error' => 'Session not found for this room.'], 401);
        }

        $skip = filter_var($request->input('skip', false), FILTER_VALIDATE_BOOLEAN);
        $targetId = $request->input('target_participant_id');
        $updatedRoom = $this->eliminationService->submitWitchDayDeathPotion(
            $resolved['room'],
            $resolved['participant'],
            $targetId !== null ? (int) $targetId : null,
            $skip,
            $this->moderatorService
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->moderatorService->buildPlayerPhaseState($updatedRoom, $resolved['participant']->fresh())
        ));
    }
}
