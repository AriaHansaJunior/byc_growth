<?php

namespace App\Http\Controllers\GameCenter\Undercover;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class UndercoverMemberController extends Controller
{
    /**
     * Display the Member / Guest Undercover landing page.
     */
    public function index(): View
    {
        return view('game-center.undercover.index');
    }

    /**
     * Display the Undercover Base Roles & Special Modifiers page.
     */
    public function roles(): View
    {
        return view('game-center.undercover.roles');
    }
}
