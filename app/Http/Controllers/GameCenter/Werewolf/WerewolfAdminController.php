<?php

namespace App\Http\Controllers\GameCenter\Werewolf;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfBotService;
use App\Services\Werewolf\WerewolfGuideCatalog;
use App\Services\Werewolf\WerewolfLobbyService;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfRoleAssignmentService;
use App\Services\Werewolf\WerewolfRoleTemplateService;
use App\Services\Werewolf\WerewolfRoomCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WerewolfAdminController extends Controller
{
    public function __construct(
        protected WerewolfGuideCatalog $catalog,
        protected WerewolfRoleTemplateService $templateService,
        protected WerewolfRoomCreationService $roomCreationService,
        protected WerewolfLobbyService $lobbyService,
        protected WerewolfRoleAssignmentService $roleAssignmentService,
        protected WerewolfModeratorService $moderatorService,
        protected WerewolfBotService $botService
    ) {
    }

    /**
     * Display the Admin Moderator Werewolf landing page.
     */
    public function index(): View
    {
        /** @var User|null $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();

        $activeRooms = $host
            ? WerewolfRoom::query()
                ->where('created_by_user_id', $host->id)
                ->whereIn('status', [WerewolfRoom::STATUS_WAITING, WerewolfRoom::STATUS_ACTIVE])
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        return view('games.game-center.werewolf.admin.index', [
            'activeRooms' => $activeRooms,
        ]);
    }

    /**
     * Display the Admin How to Play guide.
     */
    public function howToPlay(): View
    {
        return view('games.game-center.werewolf.admin.how-to-play', [
            'steps' => $this->catalog->getHowToPlaySteps(),
        ]);
    }

    /**
     * Display the Admin Character Roles gallery.
     */
    public function roles(): View
    {
        $roles = collect($this->catalog->getRoles());

        return view('games.game-center.werewolf.admin.roles', [
            'coreRoles' => $roles->where('is_core', true)->values()->all(),
            'optionalRoles' => $roles->where('is_core', false)->values()->all(),
        ]);
    }

    /**
     * Display the Step 1 Custom Room & Role Configuration page.
     */
    public function createRoom(): View
    {
        $defaultPlayers = 5;
        $template = $this->templateService->generateTemplate($defaultPlayers);

        return view('games.game-center.werewolf.admin.create-room', [
            'rolesCatalog' => $this->catalog->getRoles(),
            'defaultTemplate' => $template,
            'defaultDurations' => WerewolfRoleTemplateService::DEFAULT_DURATIONS,
            'singleMaxRoles' => WerewolfRoleTemplateService::SINGLE_MAX_ROLES,
            'goodFactionRoles' => WerewolfRoleTemplateService::GOOD_FACTION_ROLES,
            'evilFactionRoles' => WerewolfRoleTemplateService::EVIL_FACTION_ROLES,
        ]);
    }

    /**
     * Validate and persist a new Werewolf room, then redirect to Step 2 (Room Created).
     */
    public function storeRoom(Request $request): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::guard('admin')->user();

        $room = $this->roomCreationService->createRoom($admin, [
            'player_capacity' => $request->input('player_capacity'),
            'roles' => $request->input('roles', []),
            'enabled_optional_roles' => $request->input('enabled_optional_roles', []),
            'phase_durations' => $request->input('phase_durations', []),
        ]);

        return redirect()
            ->route('werewolf.admin.rooms.created', $room)
            ->with('status', 'Werewolf room created successfully.');
    }

    /**
     * Display the Step 2 Room Created confirmation page with the 6-digit code.
     */
    public function roomCreated(WerewolfRoom $room): View
    {
        $factions = $this->templateService->calculateFactions($room->role_distribution ?? []);
        $roleLabels = collect($this->catalog->getRoles())->keyBy('key');

        return view('games.game-center.werewolf.admin.room-created', [
            'room' => $room,
            'goodCount' => $factions['good'],
            'evilCount' => $factions['evil'],
            'roleLabels' => $roleLabels,
        ]);
    }

    /**
     * Display the Admin Moderator Room Lobby with participant roster & connection status.
     */
    public function lobby(WerewolfRoom $room): View
    {
        $snapshot = $this->lobbyService->getAdminLobbySnapshot($room);
        $factions = $this->templateService->calculateFactions($room->role_distribution ?? []);
        $roleLabels = collect($this->catalog->getRoles())->keyBy('key');

        return view('games.game-center.werewolf.admin.lobby', [
            'room' => $room->fresh(),
            'snapshot' => $snapshot,
            'goodCount' => $factions['good'],
            'evilCount' => $factions['evil'],
            'roleLabels' => $roleLabels,
        ]);
    }

    /**
     * Return live Admin Lobby polling JSON (participant list, capacity, and connection alerts).
     */
    public function lobbyStatus(WerewolfRoom $room): JsonResponse
    {
        return response()->json([
            'success' => true,
            'snapshot' => $this->lobbyService->getAdminLobbySnapshot($room),
        ]);
    }

    /**
     * Kick a participant from the room (lobby removal before start, forced elimination after start).
     */
    public function kickParticipant(Request $request, WerewolfRoom $room, WerewolfParticipant $participant): JsonResponse|RedirectResponse
    {
        if ((int) $participant->room_id !== (int) $room->id) {
            abort(404);
        }

        $result = $this->lobbyService->kickParticipant($room, $participant);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'mode' => $result['mode'],
                'message' => $result['message'],
                'snapshot' => $this->lobbyService->getAdminLobbySnapshot($room),
            ]);
        }

        return redirect()
            ->route('werewolf.admin.rooms.lobby', $room)
            ->with('status', $result['message']);
    }

    /**
     * Add one or more Bot players to a waiting Werewolf room.
     */
    public function addBots(Request $request, WerewolfRoom $room): JsonResponse|RedirectResponse
    {
        $count = (int) $request->input('bot_count', 1);
        $result = $this->botService->addBots($room, $count);
        $message = $result['expanded_by'] > 0
            ? "Added {$count} bot(s) and expanded capacity by {$result['expanded_by']} (+{$result['expanded_by']} Villager)."
            : "Added {$count} bot(s) to the lobby.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'snapshot' => $this->lobbyService->getAdminLobbySnapshot($result['room']),
            ]);
        }

        return redirect()
            ->route('werewolf.admin.rooms.lobby', $result['room'])
            ->with('status', $message);
    }

    /**
     * Start a full waiting Werewolf room and assign private roles atomically.
     */
    public function startGame(Request $request, WerewolfRoom $room): JsonResponse|RedirectResponse
    {
        $startedRoom = $this->roleAssignmentService->startGame($room);
        $message = 'Game started! All players have received their private roles.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'snapshot' => $this->lobbyService->getAdminLobbySnapshot($startedRoom),
            ]);
        }

        return redirect()
            ->route('werewolf.admin.rooms.lobby', $startedRoom)
            ->with('status', $message);
    }

    /**
     * Pause the active game phase.
     */
    public function pauseGame(Request $request, WerewolfRoom $room): JsonResponse|RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::guard('admin')->user();
        $updated = $this->moderatorService->pauseGame($room, $admin);

        return $this->moderatorActionResponse($request, $updated, 'Game paused.');
    }

    /**
     * Resume a paused game phase.
     */
    public function resumeGame(Request $request, WerewolfRoom $room): JsonResponse|RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::guard('admin')->user();
        $updated = $this->moderatorService->resumeGame($room, $admin);

        return $this->moderatorActionResponse($request, $updated, 'Game resumed.');
    }

    /**
     * Skip the current game phase.
     */
    public function skipPhase(Request $request, WerewolfRoom $room): JsonResponse|RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::guard('admin')->user();
        $updated = $this->moderatorService->skipCurrentPhase($room, $admin);

        return $this->moderatorActionResponse($request, $updated, 'Phase skipped.');
    }

    /**
     * Fast-forward Day Discussion directly to Day Voting.
     */
    public function proceedToVoting(Request $request, WerewolfRoom $room): JsonResponse|RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::guard('admin')->user();
        $updated = $this->moderatorService->proceedToVoting($room, $admin);

        return $this->moderatorActionResponse($request, $updated, 'Proceeded to Day Voting.');
    }

    /**
     * Delete an unstarted waiting lobby so the Admin can discard a misconfigured room before Start Game.
     *
     * @throws ValidationException
     */
    public function destroyLobby(Request $request, WerewolfRoom $room): JsonResponse|RedirectResponse
    {
        $actionLabel = DB::transaction(function () use ($room) {
            /** @var WerewolfRoom $locked */
            $locked = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            $code = $locked->room_code;

            if ($locked->status === WerewolfRoom::STATUS_WAITING && $locked->started_at === null) {
                $locked->delete();
                return "Lobby {$code} has been deleted.";
            }

            if (in_array($locked->status, [WerewolfRoom::STATUS_WAITING, WerewolfRoom::STATUS_ACTIVE], true)) {
                $locked->update([
                    'status' => WerewolfRoom::STATUS_CANCELLED,
                    'completed_at' => now(),
                ]);
                return "Room {$code} has been closed and removed from Active Rooms.";
            }

            throw ValidationException::withMessages([
                'room' => ['This room is already closed or completed.'],
            ]);
        });

        $message = $actionLabel;

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'redirect' => route('werewolf.admin.index'),
            ]);
        }

        return redirect()
            ->route('werewolf.admin.index')
            ->with('status', $message);
    }

    private function moderatorActionResponse(Request $request, WerewolfRoom $room, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'snapshot' => $this->lobbyService->getAdminLobbySnapshot($room),
            ]);
        }

        return redirect()
            ->route('werewolf.admin.rooms.lobby', $room)
            ->with('status', $message);
    }
}
