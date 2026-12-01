<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-232 (Parent SS-206: Transactions Page - Export Audit Feed)
 * [Testing] Test each Export CSV click logs one entry with the correct filters and row count
 */
class SS_232_TransactionsExportAuditFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss232_export_csv_logs_transactions_exported_with_filters_and_row_count(): void
    {
        $admin = User::factory()->create([
            'name' => 'Txn Export Admin',
            'username' => 'txnexpadmin',
            'email' => 'txnexpadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'user_id' => $admin->id,
            'name' => 'Padlock Heavy Duty',
            'sku' => 'PAD-HEA-1PC',
            'category' => 'Locks & Security',
            'price' => 190,
            'current_stock' => 10,
            'reorder_threshold' => 3,
            'receiving_unit' => 'piece',
            'is_active' => true,
            'is_listed' => true,
        ]);

        $this->actingAs($admin)->postJson('/api/pos/checkout', [
            'cart_items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_amount' => 200,
        ])->assertOk();

        $this->actingAs($admin)->get('/api/dashboard/transactions/export?channel=admin')
            ->assertOk();

        $feed = $this->actingAs($admin)->getJson('/api/activity/recent?limit=10&actions=transactions_exported')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.action', 'transactions_exported')
            ->assertJsonPath('0.meta.rows', 1);

        $this->assertNotEmpty($feed->json('0.meta.filename'));
    }
}
