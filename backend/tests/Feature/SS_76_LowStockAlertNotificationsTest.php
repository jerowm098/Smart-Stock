<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-76 (Parent SS-20: Low Stock Alert Notifications)
 * [Testing] Verify alert badge updates dynamically when stock counts change
 */
class SS_76_LowStockAlertNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss76_low_stock_alerts_update_dynamically_with_stock_changes(): void
    {
        $admin = User::factory()->create([
            'name' => 'Alert Admin',
            'username' => 'alertadmin',
            'email' => 'alertadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'user_id' => $admin->id,
            'name' => 'Common Wire Nails 2in',
            'sku' => 'COM-WIR-2IN',
            'category' => 'Fasteners',
            'price' => 85,
            'current_stock' => 30,
            'reorder_threshold' => 10,
            'receiving_unit' => 'kilogram',
            'is_active' => true,
        ]);

        // Healthy stock -> 0 low-stock alerts
        $this->actingAs($admin)->getJson('/api/inventory/alerts')
            ->assertOk()
            ->assertJsonCount(0);

        // Drop stock below threshold -> 1 alert appears
        $product->update(['current_stock' => 5]);

        $this->actingAs($admin)->getJson('/api/inventory/alerts')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.sku', 'COM-WIR-2IN');

        // Replenish above threshold -> alert clears
        $product->update(['current_stock' => 25]);

        $this->actingAs($admin)->getJson('/api/inventory/alerts')
            ->assertOk()
            ->assertJsonCount(0);
    }
}
