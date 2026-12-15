<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\ActivityController as AdminActivityController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\BirthdayWishController;
use App\Http\Controllers\Admin\CashManagementController;
use App\Http\Controllers\Admin\GameController as AdminGameController;
use App\Http\Controllers\Admin\HomepageController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BirthdayController;
use App\Http\Controllers\GameCenter\Undercover\UndercoverAdminController;
use App\Http\Controllers\GameCenter\Undercover\UndercoverMemberController;
use App\Http\Controllers\GameCenter\Undercover\UndercoverRoomController;
use App\Http\Controllers\GameCenter\Undercover\UndercoverWordPairController;
use App\Http\Controllers\GameCenter\Werewolf\WerewolfAdminController;
use App\Http\Controllers\GameCenter\Werewolf\WerewolfMemberController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — BYC GROWTH 2.0
|--------------------------------------------------------------------------
|
| Public website architecture, interactive games, and administrator portal.
|
*/

// Public & Member Website Architecture (Strictly Denied While Admin Session Is Active)
Route::middleware('deny.admin')->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/about', [PageController::class, 'about'])->name('about');
    Route::get('/activity', [ActivityController::class, 'index'])->name('activity');
    Route::get('/members', [PageController::class, 'members'])->name('members');
    Route::get('/game-center', [GameController::class, 'gameCenter'])->name('game.center');

    // Legacy Contact Route — Redirects Safely to Combined About & Contact Page
    Route::get('/contact', [PageController::class, 'contact'])->name('contact');

    // Birthday System Endpoints
    Route::get('/birthday/today', [BirthdayController::class, 'today'])->name('birthday.today');
    Route::post('/birthday/letter', [BirthdayController::class, 'submitLetter'])->name('birthday.letter');
    Route::match(['put', 'patch', 'post'], '/birthday/letter/{id}', [BirthdayController::class, 'updateLetter'])->name('birthday.letter.update');
    Route::get('/birthday/letter/{id}', [BirthdayController::class, 'showLetter'])->name('birthday.letter.show');
    Route::get('/birthday-wishes', [BirthdayController::class, 'wishes'])->name('birthday.wishes');
    Route::get('/birthday-wishes/received', [BirthdayController::class, 'wishes'])->name('birthday.wishes.received');
    Route::get('/birthday-wishes/sent', [BirthdayController::class, 'sentWishes'])->name('birthday.wishes.sent');
    Route::get('/birthday-resolution', [BirthdayController::class, 'resolution'])->name('birthday.resolution');

    // Member Profile Routes (Authenticated Web User)
    Route::get('/profile', [PageController::class, 'profile'])->name('profile');
    Route::match(['put', 'post'], '/profile', [PageController::class, 'updateProfile'])->name('profile.update');

    // Interactive Games (User Portal Views)
    Route::get('/guess-me', [GameController::class, 'guessMe'])->name('game.guess-me');
    Route::get('/growth-100', [GameController::class, 'growth100'])->name('game.growth-100');

    // Undercover Isolated Member / Guest Module
    Route::get('/game-center/undercover', [UndercoverMemberController::class, 'index'])->name('undercover.member.index');
    Route::get('/game-center/undercover/roles', [UndercoverMemberController::class, 'roles'])->name('undercover.member.roles');
    Route::post('/game-center/undercover/join', [UndercoverMemberController::class, 'join'])
        ->middleware('throttle:undercover-join')
        ->name('undercover.member.join');
    Route::get('/game-center/undercover/rooms/{roomCode}/lobby', [UndercoverMemberController::class, 'lobby'])
        ->where('roomCode', '[0-9]{6}')
        ->name('undercover.member.lobby');
    Route::get('/game-center/undercover/rooms/{roomCode}/lobby/state', [UndercoverMemberController::class, 'lobbyState'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.lobby-state');
    Route::post('/game-center/undercover/rooms/{roomCode}/heartbeat', [UndercoverMemberController::class, 'heartbeat'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.heartbeat');
    Route::post('/game-center/undercover/rooms/{roomCode}/leave', [UndercoverMemberController::class, 'leave'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.leave');
    Route::get('/game-center/undercover/rooms/{roomCode}/card', [UndercoverMemberController::class, 'card'])
        ->where('roomCode', '[0-9]{6}')
        ->name('undercover.member.card');
    Route::get('/game-center/undercover/rooms/{roomCode}/my-card', [UndercoverMemberController::class, 'myCard'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.my-card');
    Route::post('/game-center/undercover/rooms/{roomCode}/my-card/confirm', [UndercoverMemberController::class, 'confirmMyCard'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.my-card.confirm');
    Route::get('/game-center/undercover/rooms/{roomCode}/play', [UndercoverMemberController::class, 'play'])
        ->where('roomCode', '[0-9]{6}')
        ->name('undercover.member.play');
    Route::get('/game-center/undercover/rooms/{roomCode}/play/state', [UndercoverMemberController::class, 'playState'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.play-state');
    Route::post('/game-center/undercover/rooms/{roomCode}/vote', [UndercoverMemberController::class, 'submitVote'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.vote');
    Route::post('/game-center/undercover/rooms/{roomCode}/revenger/retaliate', [UndercoverMemberController::class, 'submitRevengerTarget'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.revenger.retaliate');
    Route::post('/game-center/undercover/rooms/{roomCode}/mr-white/guess', [UndercoverMemberController::class, 'submitMrWhiteGuess'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:undercover-token')
        ->name('undercover.member.mr-white.guess');

    // Werewolf Isolated Member / Guest Module
    Route::get('/game-center/werewolf', [WerewolfMemberController::class, 'index'])->name('werewolf.member.index');
    Route::get('/game-center/werewolf/how-to-play', [WerewolfMemberController::class, 'howToPlay'])->name('werewolf.member.how-to-play');
    Route::get('/game-center/werewolf/roles', [WerewolfMemberController::class, 'roles'])->name('werewolf.member.roles');
    Route::post('/game-center/werewolf/join', [WerewolfMemberController::class, 'join'])
        ->middleware('throttle:werewolf-join')
        ->name('werewolf.member.join');
    Route::get('/game-center/werewolf/rooms/{roomCode}/waiting', [WerewolfMemberController::class, 'waiting'])
        ->where('roomCode', '[0-9]{6}')
        ->name('werewolf.member.waiting');
    Route::get('/game-center/werewolf/rooms/{roomCode}/status', [WerewolfMemberController::class, 'joinStatus'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.join-status');
    Route::post('/game-center/werewolf/rooms/{roomCode}/heartbeat', [WerewolfMemberController::class, 'heartbeat'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.heartbeat');
    Route::get('/game-center/werewolf/rooms/{roomCode}/role-reveal', [WerewolfMemberController::class, 'roleReveal'])
        ->where('roomCode', '[0-9]{6}')
        ->name('werewolf.member.role-reveal');
    Route::get('/game-center/werewolf/rooms/{roomCode}/my-role', [WerewolfMemberController::class, 'myRole'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.my-role');
    Route::post('/game-center/werewolf/rooms/{roomCode}/my-role/confirm', [WerewolfMemberController::class, 'confirmMyRole'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.my-role.confirm');
    Route::get('/game-center/werewolf/rooms/{roomCode}/play', [WerewolfMemberController::class, 'play'])
        ->where('roomCode', '[0-9]{6}')
        ->name('werewolf.member.play');
    Route::get('/game-center/werewolf/rooms/{roomCode}/play/state', [WerewolfMemberController::class, 'playState'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.play-state');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/werewolf', [WerewolfMemberController::class, 'submitWerewolfTarget'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.werewolf');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/alpha-wolf', [WerewolfMemberController::class, 'submitAlphaDecision'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.alpha-wolf');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/cupid', [WerewolfMemberController::class, 'submitCupidPairing'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.cupid');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/doctor', [WerewolfMemberController::class, 'submitDoctorTarget'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.doctor');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/seer', [WerewolfMemberController::class, 'submitSeerTarget'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.seer');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/witch', [WerewolfMemberController::class, 'submitWitchAction'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.witch');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/sorcerer', [WerewolfMemberController::class, 'submitSorcererTarget'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.sorcerer');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/day-vote', [WerewolfMemberController::class, 'submitDayVote'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.day-vote');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/mayor-claim', [WerewolfMemberController::class, 'claimMayorIdentity'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.mayor-claim');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/hunter', [WerewolfMemberController::class, 'submitHunterRetaliation'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.hunter');
    Route::post('/game-center/werewolf/rooms/{roomCode}/actions/witch-day-poison', [WerewolfMemberController::class, 'submitWitchDayDeathPotion'])
        ->where('roomCode', '[0-9]{6}')
        ->middleware('throttle:werewolf-token')
        ->name('werewolf.member.actions.witch-day-poison');

    // Normal User Authentication (Denied While Admin Session Is Active)
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

// Shared Final Score Screen (Accessible from Both Game Center & Admin Games)
Route::get('/final', [GameController::class, 'finalScore'])->name('game.final');
Route::get('/game/image/{filename}', [GameController::class, 'getImage'])->name('game.image');

// Optimized Media Delivery (Compressed for Web Output, Full Size on New Tab / Download)
Route::get('/media/member/{id}/photo', [MediaController::class, 'memberPhoto'])->name('media.member.photo');
Route::get('/media/slide/{id}/photo', [MediaController::class, 'slidePhoto'])->name('media.slide.photo');
Route::get('/media/file/{id}', [MediaController::class, 'mediaFile'])->name('media.file');
Route::get('/media/file/{id}/download', [MediaController::class, 'download'])->name('media.download');

// Public Gameplay State Navigation
Route::prefix('game')->name('game.')->group(function () {
    Route::post('/guess-me/state', [GameController::class, 'updateGame1State'])->name('guess-me.state');
    Route::post('/growth-100/state', [GameController::class, 'updateGame2State'])->name('growth-100.state');
    Route::match(['get', 'post'], '/growth-100/reset-revealed', [GameController::class, 'resetGrowth100Revealed'])->name('growth-100.reset-revealed');
});

// Protected Game Management Endpoints (Requires Auth, Admin Role & Games Permission)
Route::middleware(['auth:admin', 'admin', 'admin.permission:games'])->prefix('game')->name('game.')->group(function () {
    Route::post('/update-score', [GameController::class, 'updateScore'])->name('update-score');
    Route::post('/assign-round-points', [GameController::class, 'assignRoundPoints'])->name('assign-round-points');
    Route::post('/teams/configure', [GameController::class, 'configureTeams'])->name('teams.configure');
    Route::post('/reset', [GameController::class, 'resetGame'])->name('reset');

    // Game 1 — Guess Me! Management (Admin Game Controller)
    Route::post('/guess-me/round', [AdminGameController::class, 'saveGuessMeRound'])->name('guess-me.save-round');
    Route::match(['put', 'patch'], '/guess-me/round/{id}', [AdminGameController::class, 'saveGuessMeRound'])->name('guess-me.update-round');
    Route::post('/guess-me/batch', [AdminGameController::class, 'saveGuessMeBatchRounds'])->name('guess-me.batch');
    Route::delete('/guess-me/round/{id}', [AdminGameController::class, 'deleteGuessMeRound'])->name('guess-me.delete-round');

    // Game 2 — BYC Growth 100 Management (Admin Game Controller)
    Route::post('/growth-100/round', [AdminGameController::class, 'saveGrowth100Round'])->name('growth-100.save-round');
    Route::match(['put', 'patch'], '/growth-100/round/{id}', [AdminGameController::class, 'saveGrowth100Round'])->name('growth-100.update-round');
    Route::post('/growth-100/batch', [AdminGameController::class, 'saveGrowth100BatchRounds'])->name('growth-100.batch');
    Route::delete('/growth-100/round/{id}', [AdminGameController::class, 'deleteGrowth100Round'])->name('growth-100.delete-round');

    // Answer-level Management
    Route::post('/growth-100/round/{roundId}/answers', [AdminGameController::class, 'addGrowth100Answer'])->name('growth-100.add-answer');
    Route::match(['put', 'patch', 'post'], '/growth-100/answers/{id}', [AdminGameController::class, 'updateGrowth100Answer'])->name('growth-100.update-answer');
    Route::delete('/growth-100/answers/{id}', [AdminGameController::class, 'deleteGrowth100Answer'])->name('growth-100.delete-answer');
});

// Normal User Logout
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Hidden Admin Login Entry (/admin-ganteng) — Sole Admin Entrance
Route::get('/admin-ganteng', [AdminAuthController::class, 'showLoginForm'])->name('admin.ganteng');
Route::post('/admin-ganteng', [AdminAuthController::class, 'login'])->name('admin.ganteng.submit');

// Protected Administrator Routes (Requires Auth & Admin Role)
Route::middleware(['auth:admin', 'admin'])->group(function () {
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/', fn() => redirect()->route('admin.dashboard'));
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        // Homepage Data & Slideshow Management
        Route::middleware('admin.permission:homepage')->group(function () {
            Route::get('/homepage', [HomepageController::class, 'index'])->name('homepage');
            Route::post('/homepage/slides/reorder', [HomepageController::class, 'reorderSlides'])->name('homepage.slides.reorder');
            Route::post('/homepage/slides', [HomepageController::class, 'storeSlide'])->name('homepage.slides.store');
            Route::match(['put', 'post'], '/homepage/slides/{id}', [HomepageController::class, 'updateSlide'])->whereNumber('id')->name('homepage.slides.update');
            Route::delete('/homepage/slides/{id}', [HomepageController::class, 'destroySlide'])->whereNumber('id')->name('homepage.slides.destroy');
        });

        // Member Management CRUD
        Route::middleware('admin.permission:members')->group(function () {
            Route::get('/members', [MemberController::class, 'index'])->name('members');
            Route::get('/members/create', [MemberController::class, 'create'])->name('members.create');
            Route::get('/members/{id}/edit', [MemberController::class, 'edit'])->whereNumber('id')->name('members.edit');
            Route::post('/members', [MemberController::class, 'store'])->name('members.store');
            Route::post('/members/batch-delete', [MemberController::class, 'batchDestroy'])->name('members.batch-delete');
            Route::match(['put', 'post'], '/members/{id}', [MemberController::class, 'update'])->whereNumber('id')->name('members.update');
            Route::delete('/members/{id}', [MemberController::class, 'destroy'])->whereNumber('id')->name('members.destroy');
        });

        // Activity Management CRUD
        Route::middleware('admin.permission:activities')->group(function () {
            Route::get('/activities', [AdminActivityController::class, 'index'])->name('activities');
            Route::post('/activities', [AdminActivityController::class, 'store'])->name('activities.store');
            Route::post('/activities/batch-delete', [AdminActivityController::class, 'batchDestroy'])->name('activities.batch-delete');
            Route::match(['put', 'post'], '/activities/{id}', [AdminActivityController::class, 'update'])->name('activities.update');
            Route::delete('/activities/{id}', [AdminActivityController::class, 'destroy'])->name('activities.destroy');
        });

        // Games Management (Scope 4)
        Route::middleware('admin.permission:games')->group(function () {
            Route::get('/games', [AdminGameController::class, 'index'])->name('games');
            Route::get('/games/guess-me', [AdminGameController::class, 'guessMeHost'])->name('games.guess-me.host');
            Route::get('/games/growth-100', [AdminGameController::class, 'growth100Host'])->name('games.growth-100.host');
            Route::post('/games/{id}/toggle-visibility', [AdminGameController::class, 'toggleGameVisibility'])->name('games.toggle-visibility');
            Route::post('/games/rounds/{id}/toggle-visibility', [AdminGameController::class, 'toggleRoundVisibility'])->name('games.rounds.toggle-visibility');

            Route::post('/games/guess-me/round', [AdminGameController::class, 'saveGuessMeRound'])->name('games.guess-me.save-round');
            Route::match(['put', 'patch', 'post'], '/games/guess-me/round/{id}', [AdminGameController::class, 'saveGuessMeRound'])->name('games.guess-me.update-round');
            Route::delete('/games/guess-me/round/{id}', [AdminGameController::class, 'deleteGuessMeRound'])->name('games.guess-me.delete-round');
            Route::post('/games/guess-me/reorder', [AdminGameController::class, 'reorderGuessMeRounds'])->name('games.guess-me.reorder');

            Route::post('/games/growth-100/round', [AdminGameController::class, 'saveGrowth100Round'])->name('games.growth-100.save-round');
            Route::match(['put', 'patch', 'post'], '/games/growth-100/round/{id}', [AdminGameController::class, 'saveGrowth100Round'])->name('games.growth-100.update-round');
            Route::delete('/games/growth-100/round/{id}', [AdminGameController::class, 'deleteGrowth100Round'])->name('games.growth-100.delete-round');
            Route::post('/games/growth-100/reorder', [AdminGameController::class, 'reorderGrowth100Rounds'])->name('games.growth-100.reorder');

            Route::post('/games/growth-100/round/{roundId}/answers', [AdminGameController::class, 'addGrowth100Answer'])->name('games.growth-100.add-answer');
            Route::match(['put', 'patch', 'post'], '/games/growth-100/answers/{id}', [AdminGameController::class, 'updateGrowth100Answer'])->name('games.growth-100.update-answer');
            Route::delete('/games/growth-100/answers/{id}', [AdminGameController::class, 'deleteGrowth100Answer'])->name('games.growth-100.delete-answer');
        });

        // Birthday Wishes Administration (Scope 5)
        Route::middleware('admin.permission:birthday_wishes')->group(function () {
            Route::get('/birthday-wishes', [BirthdayWishController::class, 'index'])->name('birthday-wishes');
            Route::post('/birthday-wishes/batch-delete', [BirthdayWishController::class, 'batchDestroy'])->name('birthday-wishes.batch-delete');
            Route::get('/birthday-wishes/{id}', [BirthdayWishController::class, 'show'])->name('birthday-wishes.show');
            Route::match(['put', 'patch', 'post'], '/birthday-wishes/{id}', [BirthdayWishController::class, 'update'])->name('birthday-wishes.update');
            Route::delete('/birthday-wishes/{id}', [BirthdayWishController::class, 'destroy'])->name('birthday-wishes.destroy');
        });

        // Cash Management Portal (Scope 5)
        Route::middleware('admin.permission:cash_management')->group(function () {
            Route::get('/cash-management', [CashManagementController::class, 'index'])->name('cash-management');
            Route::post('/cash-management', [CashManagementController::class, 'store'])->name('cash.store');
            Route::post('/cash-management/batch-delete', [CashManagementController::class, 'batchDestroy'])->name('cash.batch-delete');
            Route::get('/cash-management/transaction/{id}', [CashManagementController::class, 'show'])->name('cash.show');
            Route::match(['put', 'patch', 'post'], '/cash-management/{id}', [CashManagementController::class, 'update'])->name('cash.update');
            Route::delete('/cash-management/{id}', [CashManagementController::class, 'destroy'])->name('cash.destroy');
            Route::get('/cash-management/shortcut/{memberId}', [CashManagementController::class, 'shortcut'])->name('cash.shortcut');
        });

        // Role & Account Management (Scope 6)
        Route::middleware('admin.permission:roles')->group(function () {
            Route::get('/roles', [RoleController::class, 'index'])->name('roles');
            Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
            Route::post('/roles/batch-delete', [RoleController::class, 'batchDestroy'])->name('roles.batch-delete');
            Route::get('/roles/{id}', [RoleController::class, 'show'])->name('roles.show');
            Route::match(['put', 'patch', 'post'], '/roles/{id}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('/roles/{id}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });
    });

    // Cash Management Portal Redirect (Direct root URL redirects safely to admin portal)
    Route::get('/cash-management', fn() => redirect()->route('admin.cash-management'))->name('cash-management');

    // Werewolf Isolated Admin Moderator Module
    Route::middleware('admin.permission:games')->group(function () {
        Route::get('/admin/games/werewolf', [WerewolfAdminController::class, 'index'])->name('werewolf.admin.index');
        Route::get('/admin/games/werewolf/how-to-play', [WerewolfAdminController::class, 'howToPlay'])->name('werewolf.admin.how-to-play');
        Route::get('/admin/games/werewolf/roles', [WerewolfAdminController::class, 'roles'])->name('werewolf.admin.roles');
        Route::get('/admin/games/werewolf/rooms/create', [WerewolfAdminController::class, 'createRoom'])->name('werewolf.admin.rooms.create');
        Route::post('/admin/games/werewolf/rooms', [WerewolfAdminController::class, 'storeRoom'])->name('werewolf.admin.rooms.store');
        Route::get('/admin/games/werewolf/rooms/{room}/created', [WerewolfAdminController::class, 'roomCreated'])->name('werewolf.admin.rooms.created');
        Route::get('/admin/games/werewolf/rooms/{room}/lobby', [WerewolfAdminController::class, 'lobby'])->name('werewolf.admin.rooms.lobby');
        Route::delete('/admin/games/werewolf/rooms/{room}', [WerewolfAdminController::class, 'destroyLobby'])->name('werewolf.admin.rooms.destroy');
        Route::get('/admin/games/werewolf/rooms/{room}/lobby/status', [WerewolfAdminController::class, 'lobbyStatus'])->name('werewolf.admin.rooms.lobby-status');
        Route::post('/admin/games/werewolf/rooms/{room}/participants/{participant}/kick', [WerewolfAdminController::class, 'kickParticipant'])->name('werewolf.admin.rooms.kick');
        Route::post('/admin/games/werewolf/rooms/{room}/bots', [WerewolfAdminController::class, 'addBots'])->name('werewolf.admin.rooms.add-bots');
        Route::get('/admin/games/werewolf/rooms/{room}/start', fn (\App\Models\Werewolf\WerewolfRoom $room) => redirect()->route('werewolf.admin.rooms.lobby', $room));
        Route::post('/admin/games/werewolf/rooms/{room}/start', [WerewolfAdminController::class, 'startGame'])->name('werewolf.admin.rooms.start');
        Route::post('/admin/games/werewolf/rooms/{room}/pause', [WerewolfAdminController::class, 'pauseGame'])->name('werewolf.admin.rooms.pause');
        Route::post('/admin/games/werewolf/rooms/{room}/resume', [WerewolfAdminController::class, 'resumeGame'])->name('werewolf.admin.rooms.resume');
        Route::post('/admin/games/werewolf/rooms/{room}/skip', [WerewolfAdminController::class, 'skipPhase'])->name('werewolf.admin.rooms.skip');
        Route::post('/admin/games/werewolf/rooms/{room}/proceed-voting', [WerewolfAdminController::class, 'proceedToVoting'])->name('werewolf.admin.rooms.proceed-voting');
        Route::post('/admin/games/werewolf/rooms/{room}/rematch', [WerewolfAdminController::class, 'rematch'])->name('werewolf.admin.rooms.rematch');
    });

    // Undercover Isolated Admin Host Module
    Route::middleware('admin.permission:games')->group(function () {
        Route::get('/admin/games/undercover', [UndercoverAdminController::class, 'index'])->name('undercover.admin.index');
        Route::get('/admin/games/undercover/word-pairs', [UndercoverWordPairController::class, 'index'])->name('undercover.admin.word-pairs.index');
        Route::post('/admin/games/undercover/word-pairs', [UndercoverWordPairController::class, 'store'])->name('undercover.admin.word-pairs.store');
        Route::put('/admin/games/undercover/word-pairs/{wordPair}', [UndercoverWordPairController::class, 'update'])->name('undercover.admin.word-pairs.update');
        Route::patch('/admin/games/undercover/word-pairs/{wordPair}/toggle', [UndercoverWordPairController::class, 'toggleStatus'])->name('undercover.admin.word-pairs.toggle');
        Route::get('/admin/games/undercover/rooms/create', [UndercoverRoomController::class, 'create'])->name('undercover.admin.rooms.create');
        Route::post('/admin/games/undercover/rooms/preview-random-word', [UndercoverRoomController::class, 'previewRandomWordPair'])->name('undercover.admin.rooms.preview-random-word');
        Route::post('/admin/games/undercover/rooms', [UndercoverRoomController::class, 'store'])->name('undercover.admin.rooms.store');
        Route::get('/admin/games/undercover/rooms/{room}/created', [UndercoverRoomController::class, 'created'])->name('undercover.admin.rooms.created');
        Route::get('/admin/games/undercover/rooms/{room}/lobby', [UndercoverRoomController::class, 'lobby'])->name('undercover.admin.rooms.lobby');
        Route::get('/admin/games/undercover/rooms/{room}/lobby/status', [UndercoverRoomController::class, 'lobbyStatus'])->name('undercover.admin.rooms.lobby-status');
        Route::post('/admin/games/undercover/rooms/{room}/players/{player}/kick', [UndercoverRoomController::class, 'kickPlayer'])->name('undercover.admin.rooms.kick');
        Route::post('/admin/games/undercover/rooms/{room}/bots', [UndercoverRoomController::class, 'addBots'])->name('undercover.admin.rooms.add-bots');
        Route::get('/admin/games/undercover/rooms/{room}/start', fn (\App\Models\Undercover\UndercoverRoom $room) => redirect()->route('undercover.admin.rooms.lobby', $room));
        Route::post('/admin/games/undercover/rooms/{room}/start', [UndercoverRoomController::class, 'startGame'])->name('undercover.admin.rooms.start');
        Route::post('/admin/games/undercover/rooms/{room}/rounds/start', [UndercoverRoomController::class, 'startRound'])->name('undercover.admin.rooms.rounds.start');
        Route::post('/admin/games/undercover/rooms/{room}/rounds/complete-turn', [UndercoverRoomController::class, 'completeClueTurn'])->name('undercover.admin.rooms.rounds.complete-turn');
        Route::post('/admin/games/undercover/rooms/{room}/rounds/end-clue', [UndercoverRoomController::class, 'endCluePhase'])->name('undercover.admin.rooms.rounds.end-clue');
        Route::post('/admin/games/undercover/rooms/{room}/rounds/start-discussion', [UndercoverRoomController::class, 'startDiscussion'])->name('undercover.admin.rooms.rounds.start-discussion');
        Route::post('/admin/games/undercover/rooms/{room}/rounds/end-discussion', [UndercoverRoomController::class, 'endDiscussion'])->name('undercover.admin.rooms.rounds.end-discussion');
        Route::post('/admin/games/undercover/rooms/{room}/voting/start', [UndercoverRoomController::class, 'startVoting'])->name('undercover.admin.rooms.voting.start');
        Route::post('/admin/games/undercover/rooms/{room}/voting/close', [UndercoverRoomController::class, 'closeVoting'])->name('undercover.admin.rooms.voting.close');
        Route::post('/admin/games/undercover/rooms/{room}/eliminations/resolve', [UndercoverRoomController::class, 'resolveElimination'])->name('undercover.admin.rooms.eliminations.resolve');
        Route::post('/admin/games/undercover/rooms/{room}/victory/evaluate', [UndercoverRoomController::class, 'evaluateVictory'])->name('undercover.admin.rooms.victory.evaluate');
        Route::post('/admin/games/undercover/rooms/{room}/scoring/finalize', [UndercoverRoomController::class, 'finalizeScoring'])->name('undercover.admin.rooms.scoring.finalize');
        Route::post('/admin/games/undercover/rooms/{room}/rematch', [UndercoverRoomController::class, 'rematch'])->name('undercover.admin.rooms.rematch');
        Route::post('/admin/games/undercover/rooms/{room}/close', [UndercoverRoomController::class, 'closeRoom'])->name('undercover.admin.rooms.close');
    });
});
