<?php

namespace App\Http\Controllers\GameCenter\Undercover;

use App\Http\Controllers\Controller;
use App\Models\Undercover\UndercoverRoom;
use App\Services\Undercover\EliminationCascadeService;
use App\Services\Undercover\RoundProgressionService;
use App\Services\Undercover\SecretCardService;
use App\Services\Undercover\UndercoverLobbyService;
use App\Services\Undercover\VictoryAndGuessingService;
use App\Services\Undercover\VotingResolutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UndercoverMemberController extends Controller
{
    public function __construct(
        protected UndercoverLobbyService $lobbyService,
        protected SecretCardService $secretCardService,
        protected RoundProgressionService $roundService,
        protected VotingResolutionService $votingService,
        protected EliminationCascadeService $eliminationService,
        protected VictoryAndGuessingService $victoryService
    ) {
    }

    /**
     * Display the Member / Guest Undercover landing page with Join Room form.
     */
    public function index(): View
    {
        return view('games.game-center.undercover.index');
    }

    /**
     * Display the Undercover Base Roles & Special Modifiers page.
     */
    public function roles(): View
    {
        return view('games.game-center.undercover.roles');
    }

    /**
     * Join an Undercover Room (or reconnect with an existing device token).
     */
    public function join(Request $request): JsonResponse
    {
        $existingToken = $request->header('X-Undercover-Token');

        $result = $this->lobbyService->joinRoom(
            (string) $request->input('room_code', ''),
            $request->input('nickname'),
            is_string($existingToken) ? $existingToken : null
        );

        return response()->json([
            'success' => true,
            'room_code' => $result['room']->room_code,
            'player' => [
                'id' => $result['player']->id,
                'nickname' => $result['player']->nickname,
            ],
            'device_token' => $result['raw_token'],
            'reconnected' => $result['reconnected'],
            'redirect_url' => route('undercover.member.lobby', ['roomCode' => $result['room']->room_code]),
        ]);
    }

    /**
     * Display the Player Lobby shell (client authenticates via X-Undercover-Token).
     */
    public function lobby(string $roomCode): View
    {
        $room = UndercoverRoom::query()->where('room_code', $roomCode)->firstOrFail();

        return view('games.game-center.undercover.lobby', [
            'roomCode' => $room->room_code,
            'pollIntervalSeconds' => $this->lobbyService->memberLobbyPollSeconds(),
            'heartbeatIntervalSeconds' => $this->lobbyService->heartbeatIntervalSeconds(),
        ]);
    }

    /**
     * Return public-safe Player Lobby state for an authenticated device token.
     */
    public function lobbyState(Request $request, string $roomCode): JsonResponse
    {
        $auth = $this->lobbyService->authenticatePlayer(
            $roomCode,
            $request->header('X-Undercover-Token')
        );

        return response()->json(array_merge(
            ['success' => true],
            $this->lobbyService->buildPlayerLobbyPayload($auth['room'], $auth['player'])
        ));
    }

    /**
     * Update player presence heartbeat.
     */
    public function heartbeat(Request $request, string $roomCode): JsonResponse
    {
        $presence = $this->lobbyService->heartbeat(
            $roomCode,
            $request->header('X-Undercover-Token')
        );

        return response()->json(array_merge(['success' => true], $presence));
    }

    /**
     * Leave the Room while in waiting/setup state.
     */
    public function leave(Request $request, string $roomCode): JsonResponse
    {
        $this->lobbyService->leaveRoom(
            $roomCode,
            $request->header('X-Undercover-Token')
        );

        return response()->json([
            'success' => true,
            'redirect_url' => route('undercover.member.index'),
        ]);
    }

    /**
     * Display the Player Secret Card shell (client authenticates via X-Undercover-Token).
     */
    public function card(string $roomCode): \Illuminate\View\View
    {
        $room = UndercoverRoom::query()->where('room_code', $roomCode)->firstOrFail();

        return view('games.game-center.undercover.card', [
            'roomCode' => $room->room_code,
        ]);
    }

    /**
     * Return strictly the requesting player's private secret card.
     */
    public function myCard(Request $request, string $roomCode): JsonResponse
    {
        $card = $this->secretCardService->getPrivateCardForPlayer(
            $roomCode,
            $request->header('X-Undercover-Token')
        );

        return response()->json(array_merge(['success' => true], $card));
    }

    /**
     * Confirm that the requesting player has read their secret card (idempotent).
     */
    public function confirmMyCard(Request $request, string $roomCode): JsonResponse
    {
        $result = $this->secretCardService->confirmCardRead(
            $roomCode,
            $request->header('X-Undercover-Token')
        );

        return response()->json(array_merge(['success' => true], $result));
    }

    /**
     * Display the Player Game UI shell for Round, Speaking Order, and Discussion.
     */
    public function play(string $roomCode): \Illuminate\View\View
    {
        $room = UndercoverRoom::query()->where('room_code', $roomCode)->firstOrFail();

        return view('games.game-center.undercover.play', [
            'roomCode' => $room->room_code,
            'pollIntervalSeconds' => $this->lobbyService->memberLobbyPollSeconds(),
        ]);
    }

    /**
     * Return public-safe Player Game State for an authenticated device token.
     */
    public function playState(Request $request, string $roomCode): JsonResponse
    {
        $payload = $this->roundService->buildPlayerGameStatePayload(
            $roomCode,
            $request->header('X-Undercover-Token')
        );

        return response()->json(array_merge(['success' => true], $payload));
    }

    /**
     * Submit a private vote for the authenticated player on the active attempt.
     */
    public function submitVote(Request $request, string $roomCode): JsonResponse
    {
        $validated = $request->validate([
            'target_participant_id' => ['required', 'integer', 'min:1'],
        ]);

        $vote = $this->votingService->submitVote(
            $roomCode,
            $request->header('X-Undercover-Token'),
            (int) $validated['target_participant_id']
        );

        return response()->json([
            'success' => true,
            'attempt_number' => $vote->attempt_number,
        ]);
    }

    /**
     * Submit the active Revenger's retaliation target using their device token.
     */
    public function submitRevengerTarget(Request $request, string $roomCode): JsonResponse
    {
        $validated = $request->validate([
            'target_participant_id' => ['required', 'integer', 'min:1'],
        ]);

        $payload = $this->eliminationService->submitRevengerTarget(
            $roomCode,
            $request->header('X-Undercover-Token'),
            (int) $validated['target_participant_id']
        );

        return response()->json(array_merge(['success' => true], $payload));
    }

    /**
     * Submit the active Mr. White's Civilian Word guess using their device token.
     */
    public function submitMrWhiteGuess(Request $request, string $roomCode): JsonResponse
    {
        $validated = $request->validate([
            'guess_word' => ['required', 'string', 'max:120'],
        ]);

        $payload = $this->victoryService->submitMrWhiteGuess(
            $roomCode,
            $request->header('X-Undercover-Token'),
            (string) $validated['guess_word']
        );

        return response()->json(array_merge(['success' => true], $payload));
    }
}
