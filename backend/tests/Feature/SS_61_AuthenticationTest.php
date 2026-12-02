<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-61 (Parent SS-13: User Authentication - Sign in and sign out)
 * [Testing] Conduct QA testing for valid login, invalid password, and logout session clearing
 */
class SS_61_AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss61_valid_login_invalid_password_and_logout_session_clearing(): void
    {
        $user = User::factory()->create([
            'name' => 'Admin Tester',
            'username' => 'admintest',
            'email' => 'admintest@example.com',
            'password' => Hash::make('Secret123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Invalid password -> 401
        $this->postJson('/api/auth/login', [
            'username' => 'admintest',
            'password' => 'WrongPassword',
        ])->assertStatus(401);

        // Valid login -> 200 + authenticated user
        $this->postJson('/api/auth/login', [
            'username' => 'admintest',
            'password' => 'Secret123',
        ])->assertOk()
            ->assertJsonPath('user.username', $user->username);

        $this->assertAuthenticatedAs($user);

        // Logout clears session -> guest afterwards
        $this->postJson('/api/auth/logout')->assertOk();
        $this->assertGuest();

        // Protected route rejected after logout
        $this->getJson('/api/inventory/products')->assertStatus(401);
    }
}
