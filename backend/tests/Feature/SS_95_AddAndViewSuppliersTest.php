<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-95 (Parent SS-22: Add and View Supplier Records)
 * [Testing] Test adding new supplier profile and verifying database entry
 */
class SS_95_AddAndViewSuppliersTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss95_add_and_view_supplier_records(): void
    {
        $admin = User::factory()->create([
            'name' => 'Supplier Admin',
            'username' => 'supadmin',
            'email' => 'supadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->postJson('/api/suppliers', [
            'name' => 'BuildRight Supply Corp.',
            'contact_person' => 'Elena Cruz',
            'phone' => '0918-555-0102',
            'email' => 'orders@buildright.ph',
        ])->assertStatus(201);

        $this->assertDatabaseHas('suppliers', [
            'name' => 'BuildRight Supply Corp.',
            'contact_person' => 'Elena Cruz',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->getJson('/api/suppliers/active')
            ->assertOk()
            ->assertJsonFragment(['name' => 'BuildRight Supply Corp.']);
    }
}
