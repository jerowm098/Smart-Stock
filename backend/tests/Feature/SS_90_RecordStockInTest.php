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
}
