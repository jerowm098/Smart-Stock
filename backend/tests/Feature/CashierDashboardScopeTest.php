<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CashierDashboardScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_only_sees_own_activity_and_transactions_while_admin_sees_both(): void
    {
        $admin = User::factory()->create([
            'name' => 'Store Admin',
            'username' => 'storeadmin',
            'email' => 'storeadmin@example.com',
            'password' => Hash::make('Admin123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $cashier = User::factory()->create([
            'name' => 'Cashier One',
            'username' => 'cashierone',
            'email' => 'cashierone@example.com',
            'password' => Hash::make('Cashier123!'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // Admin adds a product (creates admin product_created activity log)
        $addRes = $this->actingAs($admin)->postJson('/api/inventory/add', [
            'name' => 'Claw Hammer 16oz',
            'sku' => 'CLA-HAM-16OZ',
            'category' => 'Hand Tools',
            'price' => 250,
            'current_stock' => 20,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
        ])->assertCreated();

        $productId = (int) $addRes->json('product.id');

        // Admin completes an Admin POS sale
        $this->actingAs($admin)->postJson('/api/pos/checkout', [
            'cart_items' => [['product_id' => $productId, 'quantity' => 2]],
            'payment_amount' => 500,
        ])->assertOk();

        // Cashier completes a Cashier POS sale on the same shared product
        $this->actingAs($cashier)->postJson('/api/pos/checkout', [
            'cart_items' => [['product_id' => $productId, 'quantity' => 1]],
            'payment_amount' => 300,
        ])->assertOk();

        // Shared product stock reflects both sales (20 - 2 - 1 = 17)
        $this->assertSame(17, Product::findOrFail($productId)->current_stock);

        // 1. Cashier POS Recent Activity: sees ONLY their 1 sale, never Admin's sale
        $this->actingAs($cashier)->getJson('/api/cashier/activity/recent?actions=sale_completed')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.user_name', 'Cashier One')
            ->assertJsonPath('0.meta.channel', 'cashier');

        // 2. Cashier Transactions: sees ONLY their 1 Cashier POS sale, even if spoofing query params
        $this->actingAs($cashier)->getJson("/api/cashier/transactions?all=1&channel=admin&cashier_id={$admin->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cashier_id', $cashier->id)
            ->assertJsonPath('data.0.channel', 'cashier');

        // 3. Cashier CSV export succeeds and logs under cashier's activity
        $this->actingAs($cashier)->get('/api/cashier/transactions/export')
            ->assertOk();

        // 4. Cashier Audit Logs: sees ONLY cashier's own actions (sale_completed + transactions_exported), never Admin's product_created or Admin sale
        $logsRes = $this->actingAs($cashier)->getJson('/api/cashier/activity/logs')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $logUsers = collect($logsRes->json('logs'))->pluck('user_name')->unique()->values()->all();
        $this->assertSame(['Cashier One'], $logUsers);

        // 5. Admin still sees BOTH sales in Admin Transactions
        $this->actingAs($admin)->getJson('/api/dashboard/transactions?all=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // 6. Admin-only endpoints remain 403 for Cashier
        $this->actingAs($cashier)->getJson('/api/dashboard/transactions')->assertStatus(403);
        $this->actingAs($cashier)->getJson('/api/activity/recent')->assertStatus(403);
        $this->actingAs($cashier)->getJson('/api/activity/logs')->assertStatus(403);
    }
}
