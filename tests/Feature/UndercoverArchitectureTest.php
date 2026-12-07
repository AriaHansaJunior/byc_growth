<?php

namespace Tests\Feature;

use App\Http\Controllers\GameCenter\Undercover\UndercoverAdminController;
use App\Http\Controllers\GameCenter\Undercover\UndercoverMemberController;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use Tests\TestCase;

class UndercoverArchitectureTest extends TestCase
{
    public function test_member_undercover_route_resolves_for_guests_with_brand_identity_and_no_host_data(): void
    {
        $response = $this->get(route('undercover.member.index'));

        $response->assertStatus(200);
        $response->assertSee('BYC GROWTH');
        $response->assertSee('UNDERCOVER');
        $response->assertSee('A Social Deduction Game by BYC GROWTH');
        $response->assertSee('assets/images/byc-logo.png', false);
        $response->assertSee('assets/images/undercover/brand/mystery-emblem.svg', false);

        // Must never expose Host-only controls
        $response->assertDontSee('Non-Player Host Portal');
        $response->assertDontSee('Create Room &amp; Setup', false);
        $response->assertDontSee('Manage Word Pairs (Coming Soon)');
    }

    public function test_member_undercover_roles_page_resolves(): void
    {
        $response = $this->get(route('undercover.member.roles'));

        $response->assertStatus(200);
        $response->assertSee('Civilian');
        $response->assertSee('Undercover');
        $response->assertSee('Mr. White');
        $response->assertSee('Joy Fool');
        $response->assertSee('Lovers');
    }

    public function test_admin_undercover_route_rejects_unauthenticated_and_non_admin_users(): void
    {
        $guestResponse = $this->get(route('undercover.admin.index'));
        $guestResponse->assertRedirect(route('admin.ganteng'));

        $member = new User([
            'name' => 'Test Member',
            'username' => 'member_test',
            'role' => User::ROLE_USER,
        ]);

        $memberResponse = $this->actingAs($member, 'web')->get(route('undercover.admin.index'));
        $memberResponse->assertRedirect(route('admin.ganteng'));
    }

    public function test_admin_undercover_route_enforces_games_permission(): void
    {
        $adminWithoutGames = new User([
            'name' => 'Limited Admin',
            'username' => 'limited_admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => ['homepage'],
        ]);

        $forbiddenResponse = $this->actingAs($adminWithoutGames, 'admin')
            ->get(route('undercover.admin.index'));
        $forbiddenResponse->assertRedirect(route('admin.dashboard'));
        $forbiddenResponse->assertSessionHas('error');

        $forbiddenJsonResponse = $this->actingAs($adminWithoutGames, 'admin')
            ->getJson(route('undercover.admin.index'));
        $forbiddenJsonResponse->assertStatus(403);

        $adminWithGames = new User([
            'name' => 'Games Host Admin',
            'username' => 'games_admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => ['games'],
        ]);

        $allowedResponse = $this->actingAs($adminWithGames, 'admin')
            ->get(route('undercover.admin.index'));
        $allowedResponse->assertStatus(200);
        $allowedResponse->assertSee('BYC GROWTH');
        $allowedResponse->assertSee('UNDERCOVER');
        $allowedResponse->assertSee('BYC GROWTH PRESENTS');
        $allowedResponse->assertSee('Non-Player Host Portal');
    }

    public function test_route_names_and_middleware_boundaries_are_isolated(): void
    {
        $memberRoute = Route::getRoutes()->getByName('undercover.member.index');
        $adminRoute = Route::getRoutes()->getByName('undercover.admin.index');

        $this->assertNotNull($memberRoute);
        $this->assertNotNull($adminRoute);
        $this->assertSame('game-center/undercover', $memberRoute->uri());
        $this->assertSame('admin/games/undercover', $adminRoute->uri());
        $this->assertContains('deny.admin', $memberRoute->gatherMiddleware());
        $this->assertContains('admin.permission:games', $adminRoute->gatherMiddleware());
    }

    public function test_undercover_css_and_svg_assets_exist_and_controllers_do_not_require_werewolf(): void
    {
        $requiredFiles = [
            resource_path('css/byc-growth/undercover/variables.css'),
            resource_path('css/byc-growth/undercover/typography.css'),
            resource_path('css/byc-growth/undercover/components.css'),
            resource_path('css/byc-growth/undercover/cards.css'),
            resource_path('css/byc-growth/undercover/responsive.css'),
            public_path('assets/images/byc-logo.png'),
            public_path('assets/images/undercover/brand/undercover-logo.svg'),
            public_path('assets/images/undercover/brand/mystery-emblem.svg'),
            public_path('assets/images/undercover/roles/civilian.svg'),
            public_path('assets/images/undercover/roles/undercover.svg'),
            public_path('assets/images/undercover/roles/mr-white.svg'),
        ];

        foreach ($requiredFiles as $file) {
            $this->assertFileExists($file);
        }

        foreach ([UndercoverMemberController::class, UndercoverAdminController::class] as $controller) {
            $reflection = new ReflectionClass($controller);
            $source = file_get_contents($reflection->getFileName());
            $this->assertStringNotContainsString('Werewolf', $source);
        }
    }

    public function test_game_center_and_admin_games_listings_include_undercover_alongside_existing_games(): void
    {
        $gameCenterView = file_get_contents(resource_path('views/user/game-center.blade.php'));
        $adminGamesView = file_get_contents(resource_path('views/admin/games.blade.php'));

        $this->assertStringContainsString("route('undercover.member.index')", $gameCenterView);
        $this->assertStringContainsString("route('werewolf.member.index')", $gameCenterView);
        $this->assertStringContainsString("route('undercover.admin.index')", $adminGamesView);
        $this->assertStringContainsString("route('werewolf.admin.index')", $adminGamesView);
        $this->assertNotNull(Route::getRoutes()->getByName('game.center'));
        $this->assertNotNull(Route::getRoutes()->getByName('game.guess-me'));
        $this->assertNotNull(Route::getRoutes()->getByName('game.growth-100'));
    }
}
