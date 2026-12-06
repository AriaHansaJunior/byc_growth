<?php

namespace App\Providers;

use App\Models\BirthdayLetter;
use App\Models\Member;
use App\Services\IdSequenceService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Events\RouteMatched;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfPackService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(WerewolfModeratorService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register S8 Werewolf Night Team & Alpha Wolf handlers with the S7 Moderator Phase Gate
        $moderator = $this->app->make(WerewolfModeratorService::class);
        $moderator->registerPhaseHandler(
            WerewolfModeratorService::PHASE_NIGHT_WEREWOLF,
            fn ($room, $trigger) => $this->app->make(WerewolfPackService::class)->handleWerewolfPhaseGate($room, $trigger)
        );
        $moderator->registerPhaseHandler(
            WerewolfModeratorService::PHASE_NIGHT_ALPHA_WOLF,
            fn ($room, $trigger) => $this->app->make(WerewolfPackService::class)->handleAlphaPhaseGate($room, $trigger)
        );
        // Auto-invalidate compiled Blade views when build assets or master layouts change on hosting
        try {
            $versionFiles = [
                public_path('build/assets/app.css'),
                public_path('build/assets/app.js'),
                resource_path('views/layouts/app.blade.php'),
                resource_path('views/layouts/admin.blade.php'),
            ];
            $sigParts = [];
            foreach ($versionFiles as $vf) {
                $sigParts[] = is_file($vf) ? filemtime($vf) . ':' . filesize($vf) : '0';
            }
            $currentSig = md5(implode('|', $sigParts));
            $sigFile = storage_path('framework/views/.asset_sig');
            $storedSig = is_file($sigFile) ? trim((string) @file_get_contents($sigFile)) : '';

            if ($storedSig !== $currentSig) {
                $viewsDir = storage_path('framework/views');
                if (is_dir($viewsDir)) {
                    foreach (glob($viewsDir . '/*.php') ?: [] as $compiledView) {
                        @unlink($compiledView);
                    }
                    @file_put_contents($sigFile, $currentSig);
                }
            }
        } catch (\Throwable $e) {
            // Ignore filesystem restrictions if any
        }

        Event::listen(RouteMatched::class, function (RouteMatched $event) {
            if (!$event->request->isMethodSafe()) {
                IdSequenceService::resequenceAll();
            }
        });

        Event::listen(RequestHandled::class, function (RequestHandled $event) {
            if (!$event->request->isMethodSafe()) {
                IdSequenceService::resequenceAll();
            }
        });

        View::composer(['layouts.app', 'layouts.admin', 'welcome', 'user.*', 'components.*'], function ($view) {
            try {
                if (Schema::hasTable('members')) {
                    $birthdayMembers = Member::with(['photo', 'memberPhoto'])
                        ->where('is_active', true)
                        ->birthdayToday()
                        ->orderBy('full_name', 'asc')
                        ->get();
                    $view->with('birthdayMembers', $birthdayMembers);
                } else {
                    $view->with('birthdayMembers', collect());
                }

                if (Auth::check() && Schema::hasTable('birthday_letters')) {
                    $currentYear = (int) Carbon::now('Asia/Jakarta')->year;
                    $userLetters = BirthdayLetter::where('user_id', Auth::id())
                        ->where('birthday_year', $currentYear)
                        ->get()
                        ->keyBy('member_id');
                    $view->with('userBirthdayLetters', $userLetters);
                } else {
                    $view->with('userBirthdayLetters', collect());
                }
            } catch (\Throwable $e) {
                $view->with('birthdayMembers', collect());
                $view->with('userBirthdayLetters', collect());
            }
        });
    }
}
