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

    public function test_refund_requires_reason_and_supports_cash_or_gcash_refund_mode(): void
    {
        $admin = User::factory()->create([
            'name' => 'Refund Admin',
            'username' => 'refundadmin',
            'email' => 'refundadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'user_id' => $admin->id,
            'name' => 'Cordless Drill 18V',
            'sku' => 'COR-DRI-18V',
            'category' => 'Power Tools',
            'price' => 1500,
            'current_stock' => 10,
            'reorder_threshold' => 4,
            'receiving_unit' => 'piece',
            'is_active' => true,
            'is_listed' => true,
        ]);

        $sale = \App\Models\Sale::create([
            'user_id' => $admin->id,
            'total_amount' => 3000,
            'payment_amount' => 3000,
            'change_amount' => 0,
            'channel' => 'admin',
            'payment_method' => 'gcash',
            'payment_reference' => 'GCASH-REF-1001',
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 1500,
            'line_total' => 3000,
        ]);
        $product->decrement('current_stock', 2);

        // Missing reason / refund_method -> 422
        $this->actingAs($admin)
            ->postJson("/api/dashboard/transactions/{$sale->id}/refund", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['refund_method', 'refund_reason']);

        // Defective refund: routes 2 units into COR-DRI-18V-DEF instead of active stock
        $this->actingAs($admin)
            ->postJson("/api/dashboard/transactions/{$sale->id}/refund", [
                'refund_method' => 'cash',
                'refund_reason' => 'Defective / damaged item',
            ])
            ->assertOk()
            ->assertJsonPath('payment_method', 'gcash')
            ->assertJsonPath('refund_method', 'cash')
            ->assertJsonPath('refund_reason', 'Defective / damaged item')
            ->assertJsonPath('routed_to_defect', true);

        $this->assertSame(8, (int) $product->fresh()->current_stock);
        $this->assertDatabaseHas('products', [
            'sku' => 'COR-DRI-18V-DEF',
            'current_stock' => 2,
            'is_defect' => true,
            'is_active' => false,
        ]);

        // Normal (non-defective) refund within 72h: returns items to active stock
        $goodSale = \App\Models\Sale::create([
            'user_id' => $admin->id,
            'total_amount' => 1500,
            'payment_amount' => 1500,
            'change_amount' => 0,
            'channel' => 'admin',
            'payment_method' => 'cash',
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $goodSale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 1500,
            'line_total' => 1500,
        ]);
        $product->decrement('current_stock', 1); // 8 -> 7

        $this->actingAs($admin)
            ->postJson("/api/dashboard/transactions/{$goodSale->id}/refund", [
                'refund_method' => 'cash',
                'refund_reason' => 'Wrong item / size',
            ])
            ->assertOk()
            ->assertJsonPath('routed_to_defect', false);

        $this->assertSame(8, (int) $product->fresh()->current_stock);

        // Expired sale (> 72 hours old): flagged is_refundable=false and blocked with 422
        $expiredSale = \App\Models\Sale::create([
            'user_id' => $admin->id,
            'total_amount' => 1500,
            'payment_amount' => 1500,
            'change_amount' => 0,
            'channel' => 'admin',
            'payment_method' => 'cash',
            'created_at' => now()->subHours(73),
            'updated_at' => now()->subHours(73),
        ]);
        \App\Models\SaleItem::create([
            'sale_id' => $expiredSale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 1500,
            'line_total' => 1500,
        ]);

        $this->actingAs($admin)
            ->postJson("/api/dashboard/transactions/{$expiredSale->id}/refund", [
                'refund_method' => 'cash',
                'refund_reason' => 'Customer changed mind',
            ])
            ->assertStatus(422);

        $listRes = $this->actingAs($admin)
            ->getJson('/api/dashboard/transactions?all=1')
            ->assertOk();

        $rows = collect($listRes->json('data'));
        $expiredRow = $rows->firstWhere('sale_id', $expiredSale->id);
        $this->assertNotNull($expiredRow);
        $this->assertFalse($expiredRow['is_refundable']);

        $refundedRow = $rows->firstWhere('sale_id', $sale->id);
        $this->assertTrue($refundedRow['is_refunded']);
        $this->assertSame('gcash', $refundedRow['payment_method']);
        $this->assertSame('cash', $refundedRow['refund_method']);
        $this->assertSame('Defective / damaged item', $refundedRow['refund_reason']);
    }
}
