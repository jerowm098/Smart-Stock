<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-129 (Parent SS-120: Forgot Password / Password Reset Flow)
 * [Testing] Test password reset flow: valid request, expired token, successful update
 */
class SS_129_ForgotAndResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss129_valid_request_expired_token_and_successful_password_update(): void
    {
        $user = User::factory()->create([
            'name' => 'Reset User',
            'username' => 'resetuser',
            'email' => 'resetuser@example.com',
            'password' => Hash::make('OldPass123'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // Request reset (demo mode in phpunit.xml returns token cleanly without hitting Brevo)
        $forgot = $this->postJson('/api/auth/forgot-password', [
            'email' => 'resetuser@example.com',
        ]);
        $forgot->assertOk();
        $token = (string) $forgot->json('reset_token');
        $this->assertNotEmpty($token);

        // Expired token rejected -> 422
        $user->forceFill(['reset_token_expires_at' => now()->subMinute()])->save();
        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'password' => 'NewPass456',
            'password_confirmation' => 'NewPass456',
        ])->assertStatus(422);

        // Request a fresh valid token -> reset succeeds
        $freshForgot = $this->postJson('/api/auth/forgot-password', [
            'email' => 'resetuser@example.com',
        ])->assertOk();
        $freshToken = (string) $freshForgot->json('reset_token');

        $this->postJson('/api/auth/reset-password', [
            'token' => $freshToken,
            'password' => 'NewPass456',
            'password_confirmation' => 'NewPass456',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPass456', $user->fresh()->password));
    }
}
