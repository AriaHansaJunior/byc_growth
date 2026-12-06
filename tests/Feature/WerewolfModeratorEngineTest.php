<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use App\Services\Werewolf\WerewolfModeratorService;
use App\Services\Werewolf\WerewolfNarrationCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfModeratorEngineTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(array $permissions = ['games']): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Admin S7',
            'username' => 'ww_s7_' . str_replace('.', '_', $suffix),
            'email' => 'ww_s7_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => User::ROLE_ADMIN,
            'permissions' => $permissions,
        ]);
    }

    private function setupActiveGame(string $code, array $roleDist, array $optional = []): array
    {
        $admin = $this->createAdmin(['games']);
        $capacity = array_sum($roleDist);

        $room = WerewolfRoom::create([
            'room_code' => $code,
            'player_capacity' => $capacity,
            'joined_players_count' => 0,
            'status' => WerewolfRoom::STATUS_WAITING,
            'role_distribution' => $roleDist,
            'enabled_optional_roles' => $optional,
            'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
            'current_phase' => 'lobby',
            'current_round' => 0,
            'state_version' => 1,
        ]);

        $tokens = [];
        for ($i = 1; $i <= $capacity; $i++) {
            $res = $this->postJson('/game-center/werewolf/join', [
                'room_code' => $code,
                'nickname' => "P{$i}",
            ])->assertStatus(200);
            $tokens["P{$i}"] = $res->json('device_token');
        }

        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/start")
            ->assertStatus(200);
        Auth::guard('admin')->logout();

        foreach ($tokens as $token) {
            $this->withHeaders(['X-Werewolf-Device-Token' => $token])
                ->postJson("/game-center/werewolf/rooms/{$code}/my-role/confirm")
                ->assertStatus(200);
        }

        return [
            'admin' => $admin,
            'room' => $room->fresh(),
            'tokens' => $tokens,
        ];
    }

    public function test_adaptive_narration_duration_respects_minimum_and_word_count(): void
    {
        $catalog = new WerewolfNarrationCatalog();

        $short = 'Close your eyes.';
        $long = implode(' ', array_fill(0, 40, 'forest'));

        $this->assertSame(5, $catalog->calculateReadingSeconds($short));
        $this->assertGreaterThan($catalog->calculateReadingSeconds($short), $catalog->calculateReadingSeconds($long));

        $room = new WerewolfRoom([
            'phase_durations' => ['role_turn' => 60, 'alpha_wolf' => 60, 'cupid' => 120, 'discussion' => 300],
            'current_round' => 1,
        ]);

        $nightIntro = $catalog->getPhaseTiming($room, 'night_intro');
        $this->assertGreaterThanOrEqual(5, $nightIntro['reading_seconds']);
        $this->assertSame(15, $nightIntro['preparation_seconds']);
        $this->assertSame($nightIntro['reading_seconds'] + 15, $nightIntro['total_seconds']);
    }

    public function test_safe_automatic_phases_advance_and_handler_dependent_phases_wait_without_handler(): void
    {
        $setup = $this->setupActiveGame('707070', [
            'werewolf' => 1,
            'villager' => 3,
            'seer' => 2,
            'doctor' => 1,
        ]);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $admin = $setup['admin'];
        $tokens = $setup['tokens'];

        $assignments = WerewolfRoleAssignment::where('room_id', $room->id)->with('participant')->get();
        $wolfNick = $assignments->firstWhere('original_role', 'werewolf')->participant->nickname;
        $villagerNick = $assignments->firstWhere('original_role', 'villager')->participant->nickname;

        // Public HTML has zero active-role prompts
        $this->get('/game-center/werewolf/rooms/707070/play')
            ->assertStatus(200)
            ->assertDontSee('Werewolves, awaken');

        // 1. Safe automatic phase: night_intro -> night_werewolf on deadline expiration
        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villagerNick]])
            ->getJson('/game-center/werewolf/rooms/707070/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', 'night_intro')
            ->assertJsonPath('room.current_round', 1);

        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);

        $wolfState = $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$wolfNick]])
            ->getJson('/game-center/werewolf/rooms/707070/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', 'night_werewolf')
            ->assertJsonPath('private_turn.is_active_for_me', true);

        $villagerState = $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villagerNick]])
            ->getJson('/game-center/werewolf/rooms/707070/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', 'night_werewolf')
            ->assertJsonPath('private_turn.is_active_for_me', false)
            ->assertJsonPath('private_turn.prompt', null);
        $this->assertSame($wolfState->json('narration.description'), $villagerState->json('narration.description'));

        // 2. Unimplemented handler-dependent phases must NOT advance when expired without a handler
        /** @var WerewolfModeratorService $moderator */
        $moderator = app(WerewolfModeratorService::class);

        foreach (WerewolfModeratorService::HANDLER_DEPENDENT_PHASES as $gatedPhase) {
            if ($moderator->hasPhaseHandler($gatedPhase)) {
                continue;
            }

            $room->fresh()->update([
                'current_phase' => $gatedPhase,
                'phase_started_at' => now()->subMinutes(5),
                'phase_deadline_at' => now()->subSecond(),
                'state_data' => [],
            ]);

            for ($poll = 0; $poll < 2; $poll++) {
                $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villagerNick]])
                    ->getJson('/game-center/werewolf/rooms/707070/play/state')
                    ->assertStatus(200)
                    ->assertJsonPath('room.current_phase', $gatedPhase)
                    ->assertJsonPath('room.remaining_seconds', 0)
                    ->assertJsonPath('room.awaiting_handler', true);
            }

            // Unsafe admin skip is also blocked for unimplemented handler-dependent phases
            $this->actingAs($admin, 'admin')
                ->postJson("/admin/games/werewolf/rooms/{$room->id}/skip")
                ->assertStatus(422);
            Auth::guard('admin')->logout();
        }

        // 3. Safe automatic phase: daybreak -> day_discussion
        $room->fresh()->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAYBREAK,
            'current_round' => 1,
            'phase_started_at' => now()->subMinutes(2),
            'phase_deadline_at' => now()->subSecond(),
            'state_data' => [],
        ]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villagerNick]])
            ->getJson('/game-center/werewolf/rooms/707070/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_DISCUSSION);

        // 4. Safe automatic phase: day_discussion -> day_voting on deadline expiration
        $room->fresh()->update(['phase_deadline_at' => now()->subSecond()]);

        $this->withHeaders(['X-Werewolf-Device-Token' => $tokens[$villagerNick]])
            ->getJson('/game-center/werewolf/rooms/707070/play/state')
            ->assertStatus(200)
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_VOTING);

        // 5. proceedToVoting() remains functional during day_discussion
        $room->fresh()->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_DISCUSSION,
            'phase_started_at' => now(),
            'phase_deadline_at' => now()->addMinutes(5),
        ]);

        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/proceed-voting")
            ->assertStatus(200)
            ->assertJsonPath('snapshot.moderator.current_phase', WerewolfModeratorService::PHASE_DAY_VOTING);
    }

    public function test_registered_handler_controls_advancement_and_round_increment(): void
    {
        $setup = $this->setupActiveGame('717171', [
            'werewolf' => 1,
            'villager' => 3,
            'seer' => 2,
            'doctor' => 1,
        ]);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $tokens = $setup['tokens'];
        $anyToken = array_values($tokens)[0];

        $room->update([
            'current_phase' => WerewolfModeratorService::PHASE_DAY_RESOLUTION,
            'current_round' => 1,
            'phase_started_at' => now()->subMinutes(2),
            'phase_deadline_at' => now()->subSecond(),
        ]);

        /** @var WerewolfModeratorService $moderator */
        $moderator = app(WerewolfModeratorService::class);
        $this->app->instance(WerewolfModeratorService::class, $moderator);

        // Handler returning false keeps phase waiting
        $moderator->registerPhaseHandler(WerewolfModeratorService::PHASE_DAY_RESOLUTION, fn () => false);
        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken])
            ->getJson('/game-center/werewolf/rooms/717171/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_DAY_RESOLUTION)
            ->assertJsonPath('room.awaiting_handler', true);

        // Handler returning true allows advancement to Round 2 night_intro
        $moderator->registerPhaseHandler(WerewolfModeratorService::PHASE_DAY_RESOLUTION, fn () => true);
        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken])
            ->getJson('/game-center/werewolf/rooms/717171/play/state')
            ->assertJsonPath('room.current_phase', WerewolfModeratorService::PHASE_NIGHT_INTRO)
            ->assertJsonPath('room.current_round', 2)
            ->assertJsonPath('room.awaiting_handler', false);
    }

    public function test_pause_resume_and_authorization_security(): void
    {
        $setup = $this->setupActiveGame('808080', [
            'werewolf' => 1,
            'villager' => 3,
            'seer' => 2,
            'doctor' => 1,
        ]);

        /** @var WerewolfRoom $room */
        $room = $setup['room'];
        $admin = $setup['admin'];
        $tokens = $setup['tokens'];
        $anyToken = array_values($tokens)[0];

        // Trigger initial night_intro timer
        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken])
            ->getJson('/game-center/werewolf/rooms/808080/play/state')
            ->assertStatus(200);

        // Guest cannot pause or skip
        $this->postJson("/admin/games/werewolf/rooms/{$room->id}/pause")->assertStatus(401);
        $this->postJson("/admin/games/werewolf/rooms/{$room->id}/skip")->assertStatus(401);

        // Admin without games permission blocked
        $otherAdmin = $this->createAdmin(['members']);
        $this->actingAs($otherAdmin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/pause")
            ->assertStatus(403);

        // Authorized admin pauses
        $pauseRes = $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/pause")
            ->assertStatus(200)
            ->assertJsonPath('snapshot.moderator.is_paused', true);

        $savedRemaining = $pauseRes->json('snapshot.moderator.remaining_seconds');
        $this->assertGreaterThan(0, $savedRemaining);

        // Even if deadline timestamp is in the past while paused, polling does NOT advance
        $room->fresh()->update(['phase_deadline_at' => now()->subMinutes(5)]);
        Auth::guard('admin')->logout();

        $this->withHeaders(['X-Werewolf-Device-Token' => $anyToken])
            ->getJson('/game-center/werewolf/rooms/808080/play/state')
            ->assertJsonPath('room.current_phase', 'night_intro')
            ->assertJsonPath('room.is_paused', true);

        // Resume restores remaining seconds
        $this->actingAs($admin, 'admin')
            ->postJson("/admin/games/werewolf/rooms/{$room->id}/resume")
            ->assertStatus(200)
            ->assertJsonPath('snapshot.moderator.is_paused', false);
    }
}
