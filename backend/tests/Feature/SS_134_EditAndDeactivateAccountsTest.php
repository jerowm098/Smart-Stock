<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-134 (Parent SS-121: Edit / Deactivate Staff and Admin Accounts)
 * [Testing] Test editing account details and deactivation blocking login
 */
class SS_134_EditAndDeactivateAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss134_edit_account_and_deactivation_blocks_login(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin Boss',
            'username' => 'adminboss',
            'email' => 'adminboss@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $staff = User::factory()->create([
            'name' => 'Staff One',
            'username' => 'staffone',
            'email' => 'staffone@example.com',
            'password' => Hash::make('Staff123'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // Edit staff details
        $this->actingAs($admin)->putJson("/api/users/{$staff->id}", [
            'name' => 'Staff Updated',
            'username' => 'staffupdated',
            'email' => 'staffupdated@example.com',
            'role' => 'cashier',
        ])->assertOk();

        $this->assertSame('Staff Updated', $staff->fresh()->name);
        $this->assertSame('staffone@example.com', $staff->fresh()->email);

        // Deactivate account
        $this->actingAs($admin)->postJson("/api/users/{$staff->id}/deactivate")
            ->assertOk();

        $this->assertNull($staff->fresh());

        // Deactivated user cannot sign in
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/auth/login', [
            'username' => 'staffupdated',
            'password' => 'Staff123',
        ])->assertStatus(401);
    }
}
