<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Performance NFR Evidence:
 * - Login (`POST /api/auth/login`) completes in < 1,000 ms
 * - POS Transaction (`POST /api/pos/checkout`) completes in < 1,000 ms
 * - Inventory Catalogue (`GET /api/inventory/products`) with 1,000+ items completes in < 3,000 ms
 * - POS Catalog (`GET /api/pos/products`) with 1,000+ items completes in < 3,000 ms
 */
class PerformanceNfrTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'name' => 'Perf Admin',
            'username' => 'perfadmin',
            'email' => 'perfadmin@example.com',
            'password' => Hash::make('PerfAdmin123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    private function cashier(): User
    {
        return User::factory()->create([
            'name' => 'Perf Cashier',
            'username' => 'perfcashier',
            'email' => 'perfcashier@example.com',
            'password' => Hash::make('PerfCashier123!'),
            'role' => 'cashier',
            'is_active' => true,
        ]);
    }

    public function test_login_completes_under_one_second(): void
    {
        $this->cashier();

        $start = microtime(true);
        $response = $this->postJson('/api/auth/login', [
            'username' => 'perfcashier',
            'password' => 'PerfCashier123!',
        ]);
        $elapsedMs = (microtime(true) - $start) * 1000;

        $response->assertOk();
        $this->assertLessThan(
            1000,
            $elapsedMs,
            sprintf('Login took %.1f ms (expected < 1000 ms).', $elapsedMs)
        );
    }

    public function test_pos_checkout_transaction_completes_under_one_second(): void
    {
        $cashier = $this->cashier();

        $productA = Product::create([
            'user_id' => $cashier->id,
            'name' => 'Portland Cement 40kg',
            'sku' => 'POR-CEM-40KG',
            'category' => 'Building Materials',
            'price' => 260,
            'current_stock' => 100,
            'reorder_threshold' => 10,
            'receiving_unit' => 'sack',
            'is_active' => true,
            'is_listed' => true,
        ]);

        $productB = Product::create([
            'user_id' => $cashier->id,
            'name' => 'Common Wire Nails 3in',
            'sku' => 'COM-WIR-3IN',
            'category' => 'Fasteners',
            'price' => 85,
            'current_stock' => 200,
            'reorder_threshold' => 20,
            'receiving_unit' => 'kilogram',
            'is_active' => true,
            'is_listed' => true,
        ]);

        $start = microtime(true);
        $response = $this->actingAs($cashier)->postJson('/api/pos/checkout', [
            'cart_items' => [
                ['product_id' => $productA->id, 'quantity' => 2],
                ['product_id' => $productB->id, 'quantity' => 3],
            ],
            'payment_amount' => 1000,
        ]);
        $elapsedMs = (microtime(true) - $start) * 1000;

        $response->assertOk()
            ->assertJsonPath('total_amount', 775)
            ->assertJsonPath('change_amount', 225);

        $this->assertLessThan(
            1000,
            $elapsedMs,
            sprintf('POS checkout took %.1f ms (expected < 1000 ms).', $elapsedMs)
        );
    }

    public function test_inventory_and_pos_catalog_with_over_1000_items_complete_under_three_seconds(): void
    {
        $admin = $this->admin();
        $cashier = $this->cashier();

        // Bulk-insert 1,050 realistic hardware items
        $now = now();
        $categories = ['Hand Tools', 'Fasteners', 'Plumbing', 'Electrical', 'Paints', 'Building Materials'];
        $rows = [];
        for ($i = 1; $i <= 1050; $i++) {
            $rows[] = [
                'user_id' => $admin->id,
                'name' => sprintf('Hardware Item %04d', $i),
                'sku' => sprintf('HRD-ITM-%04d', $i),
                'category' => $categories[$i % count($categories)],
                'price' => 50 + ($i % 500),
                'current_stock' => 10 + ($i % 90),
                'reorder_threshold' => 5,
                'receiving_unit' => 'piece',
                'pieces_per_receiving_unit' => 1,
                'is_active' => true,
                'is_listed' => true,
                'is_defect' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('products')->insert($chunk);
        }

        $this->assertSame(1050, Product::count());

        // 1. Admin Inventory Catalogue (< 3,000 ms for 1,050 items)
        $invStart = microtime(true);
        $invRes = $this->actingAs($admin)->getJson('/api/inventory/products');
        $invMs = (microtime(true) - $invStart) * 1000;

        $invRes->assertOk();
        $this->assertCount(1050, $invRes->json());
        $this->assertLessThan(
            3000,
            $invMs,
            sprintf('Admin inventory catalogue (1,050 items) took %.1f ms (expected < 3000 ms).', $invMs)
        );

        // 2. Cashier POS Catalog (< 3,000 ms for 1,050 items)
        $posStart = microtime(true);
        $posRes = $this->actingAs($cashier)->getJson('/api/pos/products');
        $posMs = (microtime(true) - $posStart) * 1000;

        $posRes->assertOk();
        $this->assertCount(1050, $posRes->json());
        $this->assertLessThan(
            3000,
            $posMs,
            sprintf('POS catalog (1,050 items) took %.1f ms (expected < 3000 ms).', $posMs)
        );
    }
}
