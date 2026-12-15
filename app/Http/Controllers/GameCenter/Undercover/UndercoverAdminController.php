<?php

namespace App\Http\Controllers\GameCenter\Undercover;

use App\Http\Controllers\Controller;
use App\Models\Undercover\UndercoverRoom;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UndercoverAdminController extends Controller
{
    /**
     * Display the Admin Host Undercover landing page.
     */
    public function index(): View
    {
        /** @var User|null $host */
        $host = Auth::guard('admin')->user() ?? Auth::user();

        $activeRooms = $host
            ? UndercoverRoom::query()
                ->where('created_by_user_id', $host->id)
                ->whereIn('status', ['waiting', 'active'])
                ->with([
                    'games' => fn ($q) => $q->orderByDesc('game_number'),
                    'players' => fn ($q) => $q->where('participation_status', 'active'),
                ])
                ->orderByDesc('last_activity_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        return view('games.game-center.undercover.admin.index', [
            'activeRooms' => $activeRooms,
        ]);
    }
}
