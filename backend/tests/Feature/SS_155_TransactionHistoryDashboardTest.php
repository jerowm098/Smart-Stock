<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-155 (Parent SS-147: View Transaction History Dashboard)
 * [Testing] Verify Staff accounts cannot access the dashboard and filters are accurate
 */
class SS_155_TransactionHistoryDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss155_staff_blocked_and_admin_transaction_filters_are_accurate(): void
    {
        $admin = User::factory()->create([
            'name' => 'Txn Admin',
            'username' => 'txnadmin',
            'email' => 'txnadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $cashier = User::factory()->create([
            'name' => 'Txn Cashier',
            'username' => 'txncashier',
            'email' => 'txncashier@example.com',
            'password' => Hash::make('123456'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // Staff/Cashier cannot access Admin transaction history -> 403
        $this->actingAs($cashier)->getJson('/api/dashboard/transactions')
            ->assertStatus(403);

        $product = Product::create([
            'user_id' => $admin->id,
            'name' => 'Claw Hammer 16oz',
            'sku' => 'CLA-HAM-16OZ',
            'category' => 'Hand Tools',
            'price' => 250,
            'current_stock' => 20,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
            'is_active' => true,
            'is_listed' => true,
        ]);

        // Create one Cashier POS sale and one Admin POS sale
        $this->actingAs($cashier)->postJson('/api/pos/checkout', [
            'cart_items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_amount' => 250,
        ])->assertOk();

        $this->actingAs($admin)->postJson('/api/pos/checkout', [
            'cart_items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_amount' => 500,
        ])->assertOk();

        // Filter by channel=admin returns 1 row
        $this->actingAs($admin)->getJson('/api/dashboard/transactions?channel=admin')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.channel', 'admin');

        // Filter by cashier_id returns 1 row
        $this->actingAs($admin)->getJson("/api/dashboard/transactions?cashier_id={$cashier->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.channel', 'cashier');
    }
}
