<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-112 (Parent SS-25: Export Inventory Reports to PDF / Excel)
 * [Testing] Conduct export testing and verify file formatting and data accuracy
 */
class SS_112_ExportInventoryReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss112_inventory_export_payload_and_transaction_csv_format(): void
    {
        $admin = User::factory()->create([
            'name' => 'Export Admin',
            'username' => 'exportadmin',
            'email' => 'exportadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        Product::create([
            'user_id' => $admin->id,
            'name' => 'THHN Wire 12 AWG',
            'sku' => 'THH-WIR-12AWG',
            'category' => 'Electrical',
            'price' => 38,
            'current_stock' => 80,
            'reorder_threshold' => 25,
            'receiving_unit' => 'meter',
            'is_active' => true,
        ]);

        // Inventory API provides complete structured rows consumed by PDF/Excel exporters
        $this->actingAs($admin)->getJson('/api/inventory/products')
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'THHN Wire 12 AWG',
                'sku' => 'THH-WIR-12AWG',
                'category' => 'Electrical',
                'current_stock' => 80,
                'reorder_threshold' => 25,
            ]);

        // CSV export endpoint returns text/csv with descriptive filename header
        $csvRes = $this->actingAs($admin)->get('/api/dashboard/transactions/export');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $this->assertStringContainsString('.csv', (string) $csvRes->headers->get('Content-Disposition'));
    }
}
