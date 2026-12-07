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
        return view('admin.games.undercover.index');
    }
}
