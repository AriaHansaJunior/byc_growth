<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Werewolf\WerewolfGuideCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WerewolfGuidePagesTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestUser(string $role = User::ROLE_USER, array $permissions = []): User
    {
        $suffix = uniqid('', true);

        return User::create([
            'name' => 'Werewolf Test ' . $role,
            'username' => 'ww_test_' . str_replace('.', '_', $suffix),
            'email' => 'ww_' . $suffix . '@example.test',
            'password' => Hash::make('secret-password'),
            'role' => $role,
            'permissions' => $permissions,
        ]);
    }

    public function test_member_werewolf_landing_how_to_play_and_roles_are_accessible_to_guests(): void
    {
        $landing = $this->get('/game-center/werewolf');
        $landing->assertStatus(200);
        $landing->assertSee('How to Play');
        $landing->assertSee('Character Roles (11)');

        $howToPlay = $this->get('/game-center/werewolf/how-to-play');
        $howToPlay->assertStatus(200);
        $howToPlay->assertSee('How to Play Werewolf');
        $howToPlay->assertSee('How Private Screens Protect Secret Roles');
        $catalog = new WerewolfGuideCatalog();
        $steps = $catalog->getHowToPlaySteps();
        $this->assertCount(12, $steps);

        foreach ($steps as $step) {
            $howToPlay->assertSee($step['title']);
        }

        $roles = $this->get('/game-center/werewolf/roles');
        $roles->assertStatus(200);
        $roles->assertSee('Werewolf Character Roles');
        $roles->assertSee('Core Roles (4)');
        $roles->assertSee('Optional Roles (7)');
        $roles->assertSee('role="button"', false);
        $roles->assertSee('tabindex="0"', false);
        $roles->assertSee('aria-pressed="false"', false);

        foreach ($catalog->getRoles() as $role) {
            $roles->assertSee($role['name']);
        }

        // Verify key rule clarifications are present on the roles page
        $roles->assertSee('Good Faction');
        $roles->assertSee('Evil Faction');
        $roles->assertSee('Minion loses if the Werewolf faction wins.');
        $roles->assertSee('their vote counts as three');
    }

    public function test_admin_werewolf_guide_pages_require_admin_games_permission(): void
    {
        $this->get('/admin/games/werewolf/how-to-play')->assertRedirect('/admin-ganteng');
        $this->get('/admin/games/werewolf/roles')->assertRedirect('/admin-ganteng');

        $regularUser = $this->createTestUser(User::ROLE_USER, []);
        $this->actingAs($regularUser, 'web')
            ->get('/admin/games/werewolf/how-to-play')
            ->assertRedirect('/admin-ganteng');

        $adminWithoutGames = $this->createTestUser(User::ROLE_ADMIN, ['members']);
        $this->actingAs($adminWithoutGames, 'admin')
            ->get('/admin/games/werewolf/how-to-play')
            ->assertRedirect('/admin/dashboard');
        $this->actingAs($adminWithoutGames, 'admin')
            ->get('/admin/games/werewolf/roles')
            ->assertRedirect('/admin/dashboard');

        $gamesAdmin = $this->createTestUser(User::ROLE_ADMIN, ['games']);
        $this->actingAs($gamesAdmin, 'admin')
            ->get('/admin/games/werewolf')
            ->assertStatus(200)
            ->assertSee('How to Play')
            ->assertSee('Character Roles (11)');

        $this->actingAs($gamesAdmin, 'admin')
            ->get('/admin/games/werewolf/how-to-play')
            ->assertStatus(200)
            ->assertSee('How to Play Werewolf')
            ->assertSee('Back to Werewolf');

        $this->actingAs($gamesAdmin, 'admin')
            ->get('/admin/games/werewolf/roles')
            ->assertStatus(200)
            ->assertSee('Werewolf Character Roles')
            ->assertSee('Alpha Wolf')
            ->assertSee('Minion')
            ->assertSee('Sorcerer');
    }

    public function test_active_admin_session_is_denied_on_member_werewolf_guide_routes(): void
    {
        $gamesAdmin = $this->createTestUser(User::ROLE_ADMIN, ['games']);

        $this->actingAs($gamesAdmin, 'admin')
            ->get('/game-center/werewolf/how-to-play')
            ->assertStatus(403);

        $this->actingAs($gamesAdmin, 'admin')
            ->get('/game-center/werewolf/roles')
            ->assertStatus(403);
    }
}
