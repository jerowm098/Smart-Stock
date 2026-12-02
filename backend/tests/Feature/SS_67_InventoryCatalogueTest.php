<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-67 (Parent SS-17: View Stock Inventory Catalogue)
 * [Testing] Verify accurate column rendering and data alignment from API to UI
 */
class SS_67_InventoryCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss67_inventory_catalogue_returns_expected_product_fields(): void
    {
        $admin = User::factory()->create([
            'name' => 'Catalogue Admin',
            'username' => 'catadmin',
            'email' => 'catadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        Product::create([
            'user_id' => $admin->id,
            'name' => 'Claw Hammer 16oz',
            'sku' => 'CLA-HAM-16OZ',
            'category' => 'Hand Tools',
            'price' => 245.00,
            'current_stock' => 24,
            'reorder_threshold' => 10,
            'receiving_unit' => 'piece',
            'is_active' => true,
        ]);

        $res = $this->actingAs($admin)->getJson('/api/inventory/products');

        $res->assertOk()
            ->assertJsonCount(1)
            ->assertJsonStructure([
                '*' => [
                    'id',
                    'name',
                    'sku',
                    'category',
                    'price',
                    'current_stock',
                    'reorder_threshold',
                    'receiving_unit',
                    'is_active',
                ],
            ])
            ->assertJsonPath('0.name', 'Claw Hammer 16oz')
            ->assertJsonPath('0.sku', 'CLA-HAM-16OZ')
            ->assertJsonPath('0.current_stock', 24)
            ->assertJsonPath('0.reorder_threshold', 10);
    }
}
