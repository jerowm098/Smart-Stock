<?php

namespace Tests\Feature;

use App\Models\OrderSuggestion;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiDemandForecastTest extends TestCase
{
    use RefreshDatabase;

    private function seedSalesAcrossWindow(User $admin, Product $product, int $earlierQty, int $recentQty): void
    {
        // Earlier half sales (days 25..18 ago)
        for ($d = 24; $d >= 18; $d--) {
            $sale = Sale::create([
                'user_id' => $admin->id,
                'channel' => 'admin',
                'payment_method' => 'cash',
                'total_amount' => $earlierQty * (float) $product->price,
                'payment_amount' => $earlierQty * (float) $product->price,
                'change_amount' => 0,
            ]);
            Sale::whereKey($sale->id)->update(['created_at' => now()->subDays($d)]);
            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'quantity' => $earlierQty,
                'unit_price' => $product->price,
                'line_total' => $earlierQty * (float) $product->price,
            ]);
        }

        // Recent half sales (days 7..1 ago)
        for ($d = 7; $d >= 1; $d--) {
            $sale = Sale::create([
                'user_id' => $admin->id,
                'channel' => 'admin',
                'payment_method' => 'cash',
                'total_amount' => $recentQty * (float) $product->price,
                'payment_amount' => $recentQty * (float) $product->price,
                'change_amount' => 0,
            ]);
            Sale::whereKey($sale->id)->update(['created_at' => now()->subDays($d)]);
            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'quantity' => $recentQty,
                'unit_price' => $product->price,
                'line_total' => $recentQty * (float) $product->price,
            ]);
        }
    }

    public function test_ai_forecast_uses_gemini_clamps_multiplier_and_flags_rising_demand(): void
    {
        config([
            'services.gemini.key' => 'fake-gemini-key',
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'services.gemini.models' => 'gemini-3.5-flash-lite',
        ]);

        $admin = User::create([
            'name' => 'Forecast Admin',
            'username' => 'fadmin',
            'email' => 'fadmin@gmail.com',
            'password' => Hash::make('SecretPass123!@#'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Portland Cement 40kg',
            'sku' => 'POR-CEM-40kg',
            'category' => 'Building Materials',
            'price' => 260,
            'current_stock' => 25,
            'reorder_threshold' => 10,
            'receiving_unit' => 'sack',
            'is_active' => true,
            'is_listed' => true,
            'is_defect' => false,
        ]);

        $this->seedSalesAcrossWindow($admin, $product, 1, 3);

        // AI returns an extreme 5.0 multiplier; backend must safely clamp it to 1.80
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'items' => [[
                                'id' => $product->id,
                                'trend' => 'rising',
                                'demand_multiplier' => 5.0,
                                'reason' => 'Recent weekly cement sales tripled ahead of summer construction.',
                            ]],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/dashboard/order-suggestions/run', [
            'mode' => 'ai',
            'cover_days' => 30,
            'window_days' => 30,
            'safety_days' => 7,
            'category' => 'Building Materials',
            'season' => 'summer_construction',
            'context_note' => 'Peak residential building month',
        ]);

        $res->assertOk()
            ->assertJsonPath('stats.mode', 'ai')
            ->assertJsonPath('stats.provider', 'Gemini')
            ->assertJsonPath('stats.ai_applied', true)
            ->assertJsonPath('stats.rising_count', 1);

        $suggestion = OrderSuggestion::where('product_id', $product->id)->first();
        $this->assertNotNull($suggestion);
        $this->assertStringContainsString('AI Forecast (Next 30d', (string) $suggestion->reason);
        $this->assertStringContainsString('Rising demand (+80%)', (string) $suggestion->reason);
        // 28 sold / 30 days = 0.9333/day * 1.80 clamped = 1.68/day -> 30d = 50.4 - 25 stock = 26
        $this->assertEquals(26, (int) $suggestion->suggested_qty);
    }

    public function test_ai_forecast_falls_back_gracefully_when_ai_providers_are_unavailable(): void
    {
        config([
            'services.gemini.key' => '',
            'services.ollama.key' => '',
        ]);

        $admin = User::create([
            'name' => 'Fallback Admin',
            'username' => 'fbadmin',
            'email' => 'fbadmin@gmail.com',
            'password' => Hash::make('SecretPass123!@#'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Roof Sealant 1L',
            'sku' => 'ROO-SEA-1L',
            'category' => 'Paints',
            'price' => 320,
            'current_stock' => 12,
            'reorder_threshold' => 5,
            'receiving_unit' => 'can',
            'is_active' => true,
            'is_listed' => true,
            'is_defect' => false,
        ]);

        $this->seedSalesAcrossWindow($admin, $product, 1, 4);

        $res = $this->actingAs($admin)->postJson('/api/dashboard/order-suggestions/run', [
            'mode' => 'ai',
            'cover_days' => 30,
            'window_days' => 30,
            'safety_days' => 7,
            'season' => 'rainy',
        ]);

        $res->assertOk()
            ->assertJsonPath('stats.mode', 'ai')
            ->assertJsonPath('stats.provider', 'Local Trend Fallback')
            ->assertJsonPath('stats.ai_applied', false)
            ->assertJsonPath('stats.rising_count', 1);

        $suggestion = OrderSuggestion::where('product_id', $product->id)->first();
        $this->assertNotNull($suggestion);
        $this->assertGreaterThan(0, (int) $suggestion->suggested_qty);
    }
}
