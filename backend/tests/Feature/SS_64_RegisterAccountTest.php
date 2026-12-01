<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-64 (Parent SS-16: Register Hardware Admin / Cashier Account)
 * [Testing] Test registration flow and verify duplicate username/email prevention
 */
class SS_64_RegisterAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss64_admin_registers_account_and_duplicate_username_email_are_blocked(): void
    {
        $admin = User::factory()->create([
            'name' => 'Store Admin',
            'username' => 'storeadmin',
            'email' => 'storeadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Maria Santos',
            'username' => 'msantos',
            'email' => 'msantos@example.com',
            'role' => 'cashier',
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
        ])->assertStatus(201)
            ->assertJsonPath('user.username', 'msantos')
            ->assertJsonPath('user.role', 'cashier');

        $this->assertDatabaseHas('users', ['username' => 'msantos', 'email' => 'msantos@example.com']);

        // Duplicate username -> 422
        $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Maria Two',
            'username' => 'msantos',
            'email' => 'msantos2@example.com',
            'role' => 'cashier',
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
        ])->assertStatus(422)->assertJsonValidationErrors(['username']);

        // Duplicate email -> 422
        $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Maria Three',
            'username' => 'msantos3',
            'email' => 'msantos@example.com',
            'role' => 'cashier',
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }
}
