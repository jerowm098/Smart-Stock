<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-90 (Parent SS-40: Record Stock-In / Receiving of New Supplies)
 * [Testing] Test adding new stock count and verify updated inventory total
 */
class SS_90_RecordStockInTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss90_recording_stock_in_increments_inventory_and_logs_receipt(): void
    {
        $admin = User::factory()->create([
            'name' => 'Stock Admin',
            'username' => 'stockadmin',
            'email' => 'stockadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'name' => 'Metro Hardware Trading',
            'is_active' => true,
        ]);

        $product = Product::create([
            'user_id' => $admin->id,
            'name' => 'PVC Pipe 3m',
            'sku' => 'PVC-PIP-3M',
            'category' => 'Plumbing',
            'price' => 95,
            'current_stock' => 10,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->postJson('/api/inventory/stock-in', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'quantity_received' => 15,
            'unit_of_measure' => 'piece',
            'note' => 'Morning delivery',
        ])->assertStatus(201);

        $this->assertSame(25, $product->fresh()->current_stock);
        $this->assertDatabaseHas('stock_ins', [
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'quantity_received' => 15,
            'stock_before' => 10,
            'stock_after' => 25,
        ]);
    }

    public function test_receiving_stock_sorts_defect_products_into_defect_items_row(): void
    {
        $admin = User::factory()->create([
            'name' => 'Defect Sort Admin',
            'username' => 'defectadmin',
            'email' => 'defectadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'name' => 'SPRJ Hardware & Paint Supply',
            'is_active' => true,
        ]);

        $res = $this->actingAs($admin)->postJson('/api/inventory/stock-in', [
            'new_product_name' => 'Cordless Drill 18V',
            'custom_sku' => 'COR-DRI-18V',
            'custom_category' => 'Power Tools',
            'supplier_id' => $supplier->id,
            'unit_of_measure' => 'volt',
            'quantity_received' => 10,
            'defect_quantity' => 3,
            'reorder_threshold' => 4,
            'note' => 'Batch inspected',
        ])->assertStatus(201);

        $res->assertJsonPath('stock_in.good_quantity', 7)
            ->assertJsonPath('stock_in.defect_quantity', 3);

        $activeProduct = Product::where('sku', 'COR-DRI-18V')->firstOrFail();
        $this->assertSame(7, (int) $activeProduct->current_stock);
        $this->assertFalse((bool) $activeProduct->is_defect);
        $this->assertTrue((bool) $activeProduct->is_active);

        $defectProduct = Product::where('sku', 'COR-DRI-18V-DEF')->firstOrFail();
        $this->assertSame(3, (int) $defectProduct->current_stock);
        $this->assertTrue((bool) $defectProduct->is_defect);
        $this->assertFalse((bool) $defectProduct->is_active);
    }

    public function test_receiving_stock_rejects_non_hardware_and_excess_defects(): void
    {
        $admin = User::factory()->create([
            'name' => 'Guard Admin',
            'username' => 'guardadmin',
            'email' => 'guardadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->postJson('/api/inventory/stock-in', [
            'new_product_name' => 'Milk Tea',
            'quantity_received' => 5,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['new_product_name']);

        $this->actingAs($admin)->postJson('/api/inventory/stock-in', [
            'new_product_name' => 'Claw Hammer 16oz',
            'quantity_received' => 4,
            'defect_quantity' => 6,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['defect_quantity']);

        config()->set('services.gemini.key', '');
        config()->set('services.ollama.key', '');

        $this->actingAs($admin)->postJson('/api/inventory/suggest', [
            'name' => 'Fried Chicken',
        ])->assertOk()
            ->assertJsonPath('suggestion.is_hardware', false);

        $this->actingAs($admin)->postJson('/api/inventory/suggest', [
            'name' => 'Cordless Drill',
        ])->assertOk()
            ->assertJsonPath('suggestion.is_hardware', true)
            ->assertJsonPath('suggestion.receiving_unit', 'volt')
            ->assertJsonPath('suggestion.spec_value', '18');
    }

    public function test_receive_new_stock_restocks_existing_product_when_matched(): void
    {
        $admin = User::factory()->create([
            'name' => 'Restock Admin',
            'username' => 'restockadmin',
            'email' => 'restockadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $existing = Product::create([
            'user_id' => $admin->id,
            'name' => 'Masking Tape 1in',
            'sku' => 'IP-001',
            'category' => 'Abrasives & Tapes',
            'price' => 50,
            'current_stock' => 20,
            'reorder_threshold' => 10,
            'receiving_unit' => 'inch',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->postJson('/api/inventory/stock-in', [
            'new_product_name' => 'masking tape 1in',
            'restock_if_exists' => true,
            'custom_sku' => 'IP-001',
            'quantity_received' => 10,
            'defect_quantity' => 2,
        ])->assertStatus(201);

        $this->assertSame(28, (int) $existing->fresh()->current_stock);
        $this->assertDatabaseHas('products', [
            'sku' => 'IP-001-DEF',
            'current_stock' => 2,
            'is_defect' => true,
        ]);
    }
}
