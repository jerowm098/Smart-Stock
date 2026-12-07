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
            'password' => Hash::make('CurrentPassword123!'),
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
            'current_password' => 'CurrentPassword123!',
            'password' => 'SecureNewPass123!',
            'password_confirmation' => 'SecureNewPass123!',
        ])->assertStatus(422);

        // Request a fresh valid token -> reset succeeds
        $freshForgot = $this->postJson('/api/auth/forgot-password', [
            'email' => 'resetuser@example.com',
        ])->assertOk();
        $freshToken = (string) $freshForgot->json('reset_token');

        $this->postJson('/api/auth/reset-password', [
            'token' => $freshToken,
            'current_password' => 'WrongCurrentPass123!',
            'password' => 'SecureNewPass123!',
            'password_confirmation' => 'SecureNewPass123!',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->postJson('/api/auth/reset-password', [
            'token' => $freshToken,
            'current_password' => 'CurrentPassword123!',
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $tooLongPassword = str_repeat('Aa1!', 8);
        $this->postJson('/api/auth/reset-password', [
            'token' => $freshToken,
            'current_password' => 'CurrentPassword123!',
            'password' => $tooLongPassword,
            'password_confirmation' => $tooLongPassword,
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->postJson('/api/auth/reset-password', [
            'token' => $freshToken,
            'current_password' => 'CurrentPassword123!',
            'password' => 'CurrentPassword123!',
            'password_confirmation' => 'CurrentPassword123!',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->postJson('/api/auth/reset-password', [
            'token' => $freshToken,
            'current_password' => 'CurrentPassword123!',
            'password' => 'SecureNewPass123!',
            'password_confirmation' => 'SecureNewPass123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('SecureNewPass123!', $user->fresh()->password));
        $this->assertGuest();
    }
}
