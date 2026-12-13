<?php

namespace App\Http\Controllers\GameCenter\Undercover;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class UndercoverAdminController extends Controller
{
    /**
     * Display the Admin Host Undercover landing page.
     */
    public function index(): View
    {
        return view('games.game-center.undercover.admin.index');
    }
}
