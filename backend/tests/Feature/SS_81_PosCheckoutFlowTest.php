<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-81 (Parent SS-33: Process Sale - POS Checkout Flow)
 * [Testing] Verify cart calculation accuracy, checkout completion, and stock updates
 */
class SS_81_PosCheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss81_pos_checkout_calculates_totals_and_deducts_stock(): void
    {
        $cashier = User::factory()->create([
            'name' => 'Cashier One',
            'username' => 'cashierone',
            'email' => 'cashierone@example.com',
            'password' => Hash::make('123456'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        $product = Product::create([
            'user_id' => $cashier->id,
            'name' => 'Portland Cement 40kg',
            'sku' => 'POR-CEM-40KG',
            'category' => 'Building Materials',
            'price' => 260,
            'current_stock' => 20,
            'reorder_threshold' => 5,
            'receiving_unit' => 'sack',
            'is_active' => true,
            'is_listed' => true,
        ]);

        // Insufficient payment -> 402
        $this->actingAs($cashier)->postJson('/api/pos/checkout', [
            'cart_items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_amount' => 400,
        ])->assertStatus(402);

        // Valid checkout: 2 x 260 = 520, paid 600 -> change 80, stock 20 -> 18
        $this->actingAs($cashier)->postJson('/api/pos/checkout', [
            'cart_items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_amount' => 600,
        ])->assertOk()
            ->assertJsonPath('total_amount', 520)
            ->assertJsonPath('change_amount', 80)
            ->assertJsonPath('channel', 'cashier');

        $this->assertSame(18, $product->fresh()->current_stock);
    }
}
