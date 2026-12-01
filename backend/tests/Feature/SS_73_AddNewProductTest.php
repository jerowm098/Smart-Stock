<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-73 (Parent SS-19: Add New Product / Item to Inventory)
 * [Testing] Test adding valid products and verify error handling for missing inputs
 */
class SS_73_AddNewProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss73_add_valid_product_and_reject_missing_required_inputs(): void
    {
        $admin = User::factory()->create([
            'name' => 'Product Admin',
            'username' => 'prodadmin',
            'email' => 'prodadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Missing required fields -> 422
        $this->actingAs($admin)->postJson('/api/inventory/add', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'price']);

        // Valid product creation -> 201
        $this->actingAs($admin)->postJson('/api/inventory/add', [
            'name' => 'Steel Measuring Tape 5m',
            'sku' => 'STE-MEA-5M',
            'category' => 'Hand Tools',
            'price' => 185,
            'current_stock' => 15,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
        ])->assertStatus(201)
            ->assertJsonPath('product.name', 'Steel Measuring Tape 5m')
            ->assertJsonPath('product.sku', 'STE-MEA-5M');

        $this->assertDatabaseHas('products', ['sku' => 'STE-MEA-5M', 'current_stock' => 15]);
    }
}
