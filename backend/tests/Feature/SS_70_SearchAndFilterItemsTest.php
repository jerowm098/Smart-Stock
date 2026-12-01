<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-70 (Parent SS-18: Search and Filter Hardware Items)
 * [Testing] Test search behavior with partial product names, SKUs, and empty results
 */
class SS_70_SearchAndFilterItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss70_pos_and_inventory_search_supports_partial_name_sku_and_empty_results(): void
    {
        $admin = User::factory()->create([
            'name' => 'Search Admin',
            'username' => 'searchadmin',
            'email' => 'searchadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        Product::create([
            'user_id' => $admin->id,
            'name' => 'Cordless Drill 18V',
            'sku' => 'COR-DRI-18V',
            'category' => 'Power Tools',
            'price' => 1850,
            'current_stock' => 12,
            'reorder_threshold' => 4,
            'receiving_unit' => 'piece',
            'is_active' => true,
            'is_listed' => true,
        ]);

        Product::create([
            'user_id' => $admin->id,
            'name' => 'Latex Paint White 4L',
            'sku' => 'LAT-PAI-4L',
            'category' => 'Paints & Coatings',
            'price' => 680,
            'current_stock' => 8,
            'reorder_threshold' => 4,
            'receiving_unit' => 'liter',
            'is_active' => true,
            'is_listed' => true,
        ]);

        // Full catalogue returns both items for client-side filtering
        $this->actingAs($admin)->getJson('/api/inventory/products')
            ->assertOk()
            ->assertJsonCount(2);

        // POS catalog search by partial product name
        $this->actingAs($admin)->getJson('/api/pos/products?search=Drill')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.sku', 'COR-DRI-18V');

        // POS catalog search by partial SKU
        $this->actingAs($admin)->getJson('/api/pos/products?search=LAT-PAI')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Latex Paint White 4L');

        // Non-matching search -> empty array
        $this->actingAs($admin)->getJson('/api/pos/products?search=NonExistentItemXYZ')
            ->assertOk()
            ->assertJsonCount(0);
    }
}
