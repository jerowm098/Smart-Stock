<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-211 (Parent SS-199: Self-Service Account Settings - Edit Own Profile & Password)
 * [Testing] Test own profile update, OTP-verified password change, duplicate username rejection, and role protection
 */
class SS_211_SelfServiceAccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss211_self_service_profile_password_update_and_role_protection(): void
    {
        $other = User::factory()->create([
            'name' => 'Other Staff',
            'username' => 'otherstaff',
            'email' => 'otherstaff@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $cashier = User::factory()->create([
            'name' => 'Self Cashier',
            'username' => 'selfcashier',
            'email' => 'selfcashier@example.com',
            'password' => Hash::make('OldPass123'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // Duplicate username rejected -> 422
        $this->actingAs($cashier)->putJson('/api/account', [
            'name' => 'Self Cashier',
            'username' => $other->username,
        ])->assertStatus(422)->assertJsonValidationErrors(['username']);

        // Valid self-update + attempted role/email escalation -> role and email remain unchanged
        $this->actingAs($cashier)->putJson('/api/account', [
            'name' => 'Updated Cashier',
            'username' => 'selfcashier2',
            'email' => 'hacker@example.com',
            'role' => 'admin',
        ])->assertOk()
            ->assertJsonPath('user.role', 'cashier')
            ->assertJsonPath('user.username', 'selfcashier2')
            ->assertJsonPath('user.email', 'selfcashier@example.com');

        // Send password change code requires exact current email
        $this->actingAs($cashier)->postJson('/api/account/password/send-code', [
            'email' => 'wrong@example.com',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $pwCodeResp = $this->actingAs($cashier)->postJson('/api/account/password/send-code', [
            'email' => 'selfcashier@example.com',
        ])->assertOk();
        $pwCode = (string) $pwCodeResp->json('demo_code');

        // Verify password change code
        $this->actingAs($cashier)->postJson('/api/account/password/verify-code', [
            'code' => $pwCode,
        ])->assertOk()->assertJsonPath('verified', true);

        // Weak password rejected -> 422
        $this->actingAs($cashier)->postJson('/api/account/password/change', [
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Complete password change with strong password (16+ chars, upper, lower, number, symbol)
        $this->actingAs($cashier)->postJson('/api/account/password/change', [
            'password' => 'NewSecretPass123!',
            'password_confirmation' => 'NewSecretPass123!',
        ])->assertOk();

        $fresh = $cashier->fresh();
        $this->assertSame('cashier', $fresh->role);
        $this->assertSame('selfcashier@example.com', $fresh->email);
        $this->assertTrue(Hash::check('NewSecretPass123!', $fresh->password));
    }
}
