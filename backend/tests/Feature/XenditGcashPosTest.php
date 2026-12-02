<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class XenditGcashPosTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): User
    {
        return User::factory()->create([
            'name' => 'POS Cashier',
            'username' => 'poscashier',
            'email' => 'poscashier@example.com',
            'password' => Hash::make('Cashier1!'),
            'role' => 'cashier',
            'is_active' => true,
        ]);
    }

    private function product(int $stock = 10, float $price = 250.0): Product
    {
        return Product::create([
            'name' => 'Claw Hammer 16oz',
            'sku' => 'CLA-HAM-16oz',
            'category' => 'Hand Tools',
            'price' => $price,
            'current_stock' => $stock,
            'reorder_threshold' => 3,
            'receiving_unit' => 'piece',
            'is_active' => true,
            'is_listed' => true,
            'is_defect' => false,
        ]);
    }

    public function test_initiate_and_complete_gcash_sandbox_checkout_deducts_stock_once(): void
    {
        config(['services.xendit.secret_key' => 'xnd_development_test_key_123']);

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_test_gcash_001',
                'external_id' => 'SS-GC-TEST',
                'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_test_gcash_001',
                'status' => 'PENDING',
                'expiry_date' => now()->addMinutes(15)->toIso8601String(),
            ], 200),
            'https://api.xendit.co/v2/invoices/inv_test_gcash_001' => Http::sequence()
                ->push(['id' => 'inv_test_gcash_001', 'status' => 'PENDING', 'amount' => 500], 200)
                ->push(['id' => 'inv_test_gcash_001', 'status' => 'PAID', 'paid_amount' => 500, 'payment_channel' => 'GCASH'], 200),
        ]);

        $user = $this->cashier();
        $product = $this->product(10, 250.0);

        // 1. Initiate GCash invoice
        $init = $this->actingAs($user)->postJson('/api/pos/gcash/initiate', [
            'cart_items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ]);

        $init->assertOk()
            ->assertJson([
                'invoice_id' => 'inv_test_gcash_001',
                'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_test_gcash_001',
                'total_amount' => 500,
                'sandbox' => true,
            ]);

        Http::assertSent(function (Request $request) {
            $data = $request->data();

            return $request->url() === 'https://api.xendit.co/v2/invoices'
                && ($data['currency'] ?? null) === 'PHP'
                && ($data['payment_methods'] ?? null) === ['GCASH']
                && (float) ($data['amount'] ?? 0) === 500.0;
        });

        // 2. First poll -> PENDING (stock untouched)
        $pending = $this->actingAs($user)->getJson('/api/pos/gcash/inv_test_gcash_001/status');
        $pending->assertOk()->assertJson(['status' => 'PENDING', 'completed' => false]);
        $this->assertSame(10, $product->fresh()->current_stock);

        // 3. Second poll -> PAID (sale created, stock deducted to 8)
        $paid = $this->actingAs($user)->getJson('/api/pos/gcash/inv_test_gcash_001/status');
        $paid->assertOk()->assertJson([
            'status' => 'PAID',
            'completed' => true,
            'payment_method' => 'gcash',
            'payment_reference' => 'inv_test_gcash_001',
            'total_amount' => 500,
            'change_amount' => 0,
        ]);

        $this->assertSame(8, $product->fresh()->current_stock);
        $this->assertDatabaseHas('sales', [
            'user_id' => $user->id,
            'payment_method' => 'gcash',
            'payment_reference' => 'inv_test_gcash_001',
            'total_amount' => 500,
        ]);

        // 4. Third poll -> idempotent (does NOT deduct stock again)
        $repeat = $this->actingAs($user)->getJson('/api/pos/gcash/inv_test_gcash_001/status');
        $repeat->assertOk()->assertJson(['status' => 'PAID', 'completed' => true]);
        $this->assertSame(8, $product->fresh()->current_stock);
    }

    public function test_initiate_returns_503_when_xendit_not_configured(): void
    {
        config(['services.xendit.secret_key' => null]);

        $user = $this->cashier();
        $product = $this->product();

        $res = $this->actingAs($user)->postJson('/api/pos/gcash/initiate', [
            'cart_items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $res->assertStatus(503);
    }
}
