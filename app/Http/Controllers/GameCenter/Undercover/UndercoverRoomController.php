<?php

namespace App\Http\Controllers\GameCenter\Undercover;

use App\Http\Controllers\Controller;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomPlayer;
use App\Models\User;
use App\Repositories\Undercover\UndercoverWordPairRepository;
use App\Services\Undercover\EliminationCascadeService;
use App\Services\Undercover\GameInitializationService;
use App\Services\Undercover\RoleConfigurationService;
use App\Services\Undercover\RoomCreationService;
use App\Services\Undercover\RoomLifecycleService;
use App\Services\Undercover\RoundProgressionService;
use App\Services\Undercover\ScoringAndLeaderboardService;
use App\Services\Undercover\SecretCardService;
use App\Services\Undercover\UndercoverBotService;
use App\Services\Undercover\UndercoverLobbyService;
use App\Services\Undercover\VictoryAndGuessingService;
use App\Services\Undercover\VotingResolutionService;
use App\Services\Undercover\WordPairSelectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UndercoverRoomController extends Controller
{
    public function __construct(
        protected UndercoverWordPairRepository $wordPairs,
        protected RoleConfigurationService $roleConfigService,
        protected RoomCreationService $roomCreationService,
        protected WordPairSelectionService $wordPairSelection,
        protected UndercoverLobbyService $lobbyService,
        protected GameInitializationService $gameInitService,
        protected SecretCardService $secretCardService,
        protected RoundProgressionService $roundService,
        protected VotingResolutionService $votingService,
        protected EliminationCascadeService $eliminationService,
        protected VictoryAndGuessingService $victoryService,
        protected ScoringAndLeaderboardService $scoringService,
        protected RoomLifecycleService $lifecycleService,
        protected UndercoverBotService $botService
    ) {
    }

    public function create(): View
    {
        $activeWordPairs = $this->wordPairs->activeByFilter();
        $categories = $this->wordPairs->distinctCategories();
        $defaultRecommended = $this->roleConfigService->recommendedComposition(6);

        return view('games.game-center.undercover.admin.rooms.create', [
            'activeWordPairs' => $activeWordPairs,
            'categories' => $categories,
            'defaultRecommended' => $defaultRecommended,
        ]);
    }

    public function previewRandomWordPair(Request $request): JsonResponse
    {
        $category = $request->input('word_category');
        $difficulty = $request->input('word_difficulty');

        try {
            // Room ID 0 has no prior games; previews active matching pool
            $selection = $this->wordPairSelection->selectRandom(
                0,
                is_string($category) && $category !== '' ? $category : null,
                is_string($difficulty) && $difficulty !== '' ? $difficulty : null
            );

            $pair = $selection['word_pair'];

            return response()->json([
                'success' => true,
                'word_pair' => [
                    'id' => $pair->id,
                    'civilian_word' => $pair->civilian_word,
                    'undercover_word' => $pair->undercover_word,
                    'category' => $pair->category,
                    'difficulty' => $pair->difficulty,
                    'source_type' => $pair->source_type,
                ],
                'pool_exhausted' => $selection['pool_exhausted'],
                'notice' => $selection['notice'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'No matching active word pair found.',
            ], 422);
        }
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();

        $result = $this->roomCreationService->createRoomWithInitialGame($host, $request->all());

        return redirect()
            ->route('undercover.admin.rooms.created', $result['room'])
            ->with('success', 'UNDERCOVER Room created successfully.')
            ->with('word_notice', $result['word_selection']['notice'] ?? null);
    }

    public function created(UndercoverRoom $room): View
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        $game = $room->games()->with('roleConfigs')->orderBy('game_number')->firstOrFail();

        return view('games.game-center.undercover.admin.rooms.created', [
            'room' => $room,
            'game' => $game,
        ]);
    }

    public function lobby(UndercoverRoom $room): View
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        $game = $room->games()->with('roleConfigs')->orderByDesc('game_number')->firstOrFail();

        $this->roundService->syncAutoProgression($room);
        $game = $room->games()->with('roleConfigs')->orderByDesc('game_number')->firstOrFail();

        return view('games.game-center.undercover.admin.rooms.lobby', [
            'room' => $room,
            'game' => $game,
            'lobbyPayload' => $this->lobbyService->buildHostLobbyPayload($room),
            'hostInspection' => $this->secretCardService->buildHostInspectionPayload($room),
            'hostRound' => $this->roundService->buildHostRoundPayload($room),
            'hostVoting' => $this->votingService->buildHostVotingPayload($room),
            'hostElimination' => $this->eliminationService->buildHostEliminationPayload($room, $game),
            'hostVictory' => $this->victoryService->buildHostVictoryAndGuessingPayload($room, $game),
            'hostScoring' => $this->scoringService->buildHostScoringPayload($room, $game),
            'hostLifecycle' => $this->lifecycleService->buildHostLifecyclePayload($room),
        ]);
    }

    public function lobbyStatus(UndercoverRoom $room): JsonResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        $this->roundService->syncAutoProgression($room);

        return response()->json(array_merge(
            ['success' => true],
            $this->lobbyService->buildHostLobbyPayload($room),
            [
                'host_inspection' => $this->secretCardService->buildHostInspectionPayload($room),
                'host_round' => $this->roundService->buildHostRoundPayload($room),
                'host_voting' => $this->votingService->buildHostVotingPayload($room),
                'host_elimination' => $this->eliminationService->buildHostEliminationPayload($room),
                'host_victory' => $this->victoryService->buildHostVictoryAndGuessingPayload($room),
                'host_scoring' => $this->scoringService->buildHostScoringPayload($room),
                'host_lifecycle' => $this->lifecycleService->buildHostLifecyclePayload($room),
            ]
        ));
    }

    public function addBots(Request $request, UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $count = (int) $request->input('bot_count', 1);
        $result = $this->botService->addBots($host, $room, $count);

        $msg = $result['expanded_by'] > 0
            ? "Added {$count} bot(s) (capacity expanded by +{$result['expanded_by']} Civilian)."
            : "Added {$count} bot(s) to the Room.";

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', $msg);
    }

    public function startGame(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->gameInitService->startGame($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Game started! Secret cards have been dealt to each player.');
    }

    public function startRound(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $round = $this->roundService->startRound($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', "Round {$round->round_number} started! Speaking order has been randomized.");
    }

    public function completeClueTurn(Request $request, UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $expected = $request->input('expected_speaker_id');
        $this->roundService->completeCurrentTurn($host, $room, $expected !== null ? (int) $expected : null);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Clue turn completed.');
    }

    public function endCluePhase(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roundService->endCluePhase($host, $room);
        $this->roundService->syncAutoProgression($room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Clue Phase ended. Discussion Phase has started.');
    }

    public function startDiscussion(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roundService->startDiscussion($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Discussion Phase started.');
    }

    public function endDiscussion(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roundService->endDiscussion($host, $room);
        $this->roundService->syncAutoProgression($room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Discussion skipped. Private Voting is now open.');
    }

    public function startVoting(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->votingService->startVoting($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Private Voting started.');
    }

    public function closeVoting(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $result = $this->votingService->finalizeVotingAttempt($host, $room);
        $this->roundService->syncAutoProgression($room);

        $msg = match ($result['outcome'] ?? null) {
            'tie' => 'Voting tied! A revote has started for the tied candidates.',
            'selected' => 'Voting closed! Elimination and victory evaluation have been processed.',
            'no_elimination' => 'Voting closed with no elimination.',
            default => 'Voting closed.',
        };

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', $msg);
    }

    public function resolveElimination(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $result = $this->eliminationService->resolveVotingElimination($host, $room);
        $this->roundService->syncAutoProgression($room);

        $msg = ($result['current_phase'] ?? null) === 'elimination_cascade'
            ? 'Elimination processed! Waiting for Revenger retaliation (30s).'
            : 'Elimination resolved.';

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', $msg);
    }

    public function evaluateVictory(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $result = $this->victoryService->initializeGuessingOrEvaluateVictory($host, $room);
        $this->roundService->syncAutoProgression($room);

        $msg = match ($result['current_phase'] ?? null) {
            'mr_white_guessing' => 'Eliminated Mr. White is now guessing the Civilian Word (30s).',
            'game_completed' => 'Game completed! Final results and scores have been recorded.',
            'ready_for_next_round' => 'No winner yet. Preparing the next round.',
            default => 'Victory evaluation processed.',
        };

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', $msg);
    }

    public function finalizeScoring(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->scoringService->finalizeGameScoring($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Game Score & Room Leaderboard finalized.');
    }

    public function rematch(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $nextGame = $this->roomCreationService->createRematchGame($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', "Game #{$nextGame->game_number} is ready! Players can rejoin the lobby with the same Room Code.");
    }

    public function closeRoom(Request $request, UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->lifecycleService->closeRoom($host, $room);

        if ($request->input('redirect_to') === 'game_center') {
            return redirect()
                ->route('admin.games')
                ->with('success', "Room {$room->room_code} closed and removed from Active Rooms.");
        }

        if ($request->input('redirect_to') === 'hub') {
            return redirect()
                ->route('undercover.admin.index')
                ->with('success', "Room {$room->room_code} closed and removed from Active Rooms.");
        }

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Room closed. Match history and leaderboard scores are preserved.');
    }

    public function kickPlayer(Request $request, UndercoverRoom $room, UndercoverRoomPlayer $player): RedirectResponse|JsonResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->lobbyService->kickPlayer($host, $room, $player);

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', "Player {$player->nickname} has been removed from the Room.");
    }
}
