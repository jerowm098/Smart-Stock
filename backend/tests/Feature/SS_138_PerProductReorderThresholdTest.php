<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-138 (Parent SS-122: Configure Per-Product Low-Stock Reorder Threshold)
 * [Testing] Test threshold set/edit and verify low-stock alert uses it
 */
class SS_138_PerProductReorderThresholdTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss138_low_stock_alert_respects_custom_per_product_reorder_threshold(): void
    {
        $admin = User::factory()->create([
            'name' => 'Threshold Admin',
            'username' => 'threshadmin',
            'email' => 'threshadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'user_id' => $admin->id,
            'name' => 'Silicone Sealant 300ml',
            'sku' => 'SIL-SEA-300ML',
            'category' => 'Adhesives & Sealants',
            'price' => 160,
            'current_stock' => 12,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
            'is_active' => true,
        ]);

        // Stock 12 > threshold 5 -> no alert
        $this->actingAs($admin)->getJson('/api/inventory/alerts')
            ->assertOk()
            ->assertJsonCount(0);

        // Raise threshold to 15 via edit -> stock 12 <= 15 triggers alert
        $this->actingAs($admin)->putJson("/api/inventory/{$product->id}", [
            'name' => $product->name,
            'sku' => $product->sku,
            'category' => $product->category,
            'price' => $product->price,
            'reorder_threshold' => 15,
            'receiving_unit' => $product->receiving_unit,
        ])->assertOk();

        $this->actingAs($admin)->getJson('/api/inventory/alerts')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.reorder_threshold', 15);
    }
}
