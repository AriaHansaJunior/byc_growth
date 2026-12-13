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
                'message' => collect($e->errors())->flatten()->first() ?? 'Tidak ada pasangan kata aktif yang cocok.',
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
            ->with('success', 'Room UNDERCOVER berhasil dibuat.')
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

        $this->votingService->finalizeIfDeadlineExpired($room);
        $this->eliminationService->processRevengerTimeoutIfExpired($room);
        $this->victoryService->processMrWhiteTimeoutIfExpired($room);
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

        $this->votingService->finalizeIfDeadlineExpired($room);
        $this->eliminationService->processRevengerTimeoutIfExpired($room);
        $this->victoryService->processMrWhiteTimeoutIfExpired($room);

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
            ? "Berhasil menambahkan {$count} bot (kapasitas diperluas +{$result['expanded_by']} Civilian)."
            : "Berhasil menambahkan {$count} bot ke Room.";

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
            ->with('success', 'Game berhasil dimulai! Kartu rahasia telah dibagikan ke perangkat masing-masing pemain.');
    }

    public function startRound(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $round = $this->roundService->startRound($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', "Round {$round->round_number} dimulai! Urutan berbicara telah diacak.");
    }

    public function completeClueTurn(Request $request, UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $expected = $request->input('expected_speaker_id');
        $this->roundService->completeCurrentTurn($host, $room, $expected !== null ? (int) $expected : null);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Giliran clue selesai.');
    }

    public function endCluePhase(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roundService->endCluePhase($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Clue Phase selesai. Host dapat memulai Discussion Phase.');
    }

    public function startDiscussion(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roundService->startDiscussion($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Discussion Phase dimulai. Pemain berdiskusi secara langsung.');
    }

    public function endDiscussion(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->roundService->endDiscussion($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Discussion Phase selesai. Siap memulai Voting.');
    }

    public function startVoting(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->votingService->startVoting($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Voting dimulai! Batas waktu 60 detik.');
    }

    public function closeVoting(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $result = $this->votingService->finalizeVotingAttempt($host, $room);

        $msg = match ($result['outcome'] ?? null) {
            'tie' => 'Hasil seri! Revote dimulai untuk kandidat yang seri.',
            'selected' => 'Voting selesai! Kandidat eliminasi telah terpilih. Host dapat memproses Eliminasi.',
            'no_elimination' => 'Voting selesai tanpa eliminasi.',
            default => 'Voting selesai.',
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

        $msg = ($result['current_phase'] ?? null) === 'elimination_cascade'
            ? 'Eliminasi diproses! Menunggu aksi Revenger (30 detik).'
            : 'Cascade eliminasi selesai. Siap memeriksa Mr. White & kondisi kemenangan.';

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', $msg);
    }

    public function evaluateVictory(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $result = $this->victoryService->initializeGuessingOrEvaluateVictory($host, $room);

        $msg = match ($result['current_phase'] ?? null) {
            'mr_white_guessing' => 'Mr. White yang tereliminasi mendapat giliran menebak kata (30 detik).',
            'game_completed' => 'Game selesai! Hasil kemenangan telah ditetapkan.',
            'ready_for_next_round' => 'Belum ada pemenang. Game siap melanjutkan ke Round berikutnya.',
            default => 'Evaluasi kemenangan diproses.',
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
            ->with('success', 'Skor Game & Room Leaderboard berhasil difinalisasi.');
    }

    public function closeRoom(UndercoverRoom $room): RedirectResponse
    {
        /** @var User $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();
        $this->lifecycleService->closeRoom($host, $room);

        return redirect()
            ->route('undercover.admin.rooms.lobby', $room)
            ->with('success', 'Room berhasil ditutup. Riwayat game dan skor tetap tersimpan.');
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
            ->with('success', "Pemain {$player->nickname} dikeluarkan dari Room.");
    }
}
