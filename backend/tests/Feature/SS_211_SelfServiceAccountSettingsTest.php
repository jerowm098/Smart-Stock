<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-211 (Parent SS-199: Self-Service Account Settings - Edit Own Profile & Password)
 * [Testing] Test own profile/password update, duplicate username/email rejection, and that role cannot be changed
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

        // Duplicate username/email rejected -> 422
        $this->actingAs($cashier)->putJson('/api/account', [
            'name' => 'Self Cashier',
            'username' => $other->username,
            'email' => $other->email,
        ])->assertStatus(422)->assertJsonValidationErrors(['username', 'email']);

        // Valid self-update with password + attempted role escalation -> role remains cashier
        $this->actingAs($cashier)->putJson('/api/account', [
            'name' => 'Updated Cashier',
            'username' => 'selfcashier2',
            'email' => 'selfcashier2@example.com',
            'role' => 'admin',
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertOk()
            ->assertJsonPath('user.role', 'cashier')
            ->assertJsonPath('user.username', 'selfcashier2');

        $fresh = $cashier->fresh();
        $this->assertSame('cashier', $fresh->role);
        $this->assertTrue(Hash::check('NewSecret123', $fresh->password));
    }
}
