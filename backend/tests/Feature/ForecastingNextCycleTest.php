<?php

namespace Tests\Feature;

use App\Models\OrderSuggestion;
use App\Models\Product;
use App\Models\StockIn;
use App\Models\User;
use App\Services\ForecastingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ForecastingNextCycleTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'name' => 'Forecast Admin',
            'username' => 'forecastadmin',
            'email' => 'forecastadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    private function product(User $admin, int $stock = 5, int $threshold = 10, string $sku = 'CLA-HAM-16OZ'): Product
    {
        return Product::create([
            'user_id' => $admin->id,
            'name' => 'Claw Hammer 16oz',
            'sku' => $sku,
            'category' => 'Hand Tools',
            'price' => 250,
            'current_stock' => $stock,
            'reorder_threshold' => $threshold,
            'receiving_unit' => 'piece',
            'is_active' => true,
        ]);
    }

    public function test_ordered_suggestion_is_preserved_until_positive_stock_in_arrives(): void
    {
        $admin = $this->admin();
        $product = $this->product($admin, stock: 0);
        $service = app(ForecastingService::class);

        $ordered = OrderSuggestion::create([
            'product_id' => $product->id,
            'status' => OrderSuggestion::STATUS_ORDERED,
            'avg_daily' => 0,
            'reorder_point' => 10,
            'suggested_qty' => 10,
            'current_stock' => 0,
            'window_days' => 30,
            'urgency' => 'critical',
            'reason' => 'Out of stock.',
            'generated_at' => now()->subHours(2),
            'actioned_at' => now()->subHour(),
            'actioned_by' => $admin->id,
        ]);

        // No Stock In yet -> must stay preserved (no duplicate active suggestion).
        $stats1 = $service->generate();
        $this->assertSame(0, $stats1['created']);
        $this->assertSame(1, $stats1['preserved']);
        $this->assertSame(1, OrderSuggestion::where('product_id', $product->id)->count());

        // Zero-quantity stock-in record (e.g. defect link) must NOT count as a delivery.
        $zeroStockIn = StockIn::create([
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'quantity_received' => 0,
            'unit_of_measure' => 'piece',
            'unit_conversion' => 1,
            'piece_delta' => 0,
            'stock_before' => 0,
            'stock_after' => 0,
            'note' => 'Defect link',
        ]);
        $zeroStockIn->forceFill(['created_at' => now()->subMinutes(20)])->save();

        $stats2 = $service->generate();
        $this->assertSame(0, $stats2['created']);
        $this->assertSame(1, $stats2['preserved']);

        // Real positive Stock In arrives after actioned_at, then stock runs out again.
        $delivery = StockIn::create([
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'quantity_received' => 20,
            'unit_of_measure' => 'piece',
            'unit_conversion' => 1,
            'piece_delta' => 20,
            'stock_before' => 0,
            'stock_after' => 20,
            'note' => 'Supplier delivery',
        ]);
        $delivery->forceFill(['created_at' => now()->subMinutes(5)])->save();

        $product->update(['current_stock' => 0]);

        $stats3 = $service->generate();
        $this->assertSame(1, $stats3['created']);
        $this->assertSame(2, OrderSuggestion::where('product_id', $product->id)->count());
        $this->assertSame(OrderSuggestion::STATUS_ORDERED, $ordered->fresh()->status);

        $latest = OrderSuggestion::where('product_id', $product->id)->latest('id')->first();
        $this->assertSame(OrderSuggestion::STATUS_ACTIVE, $latest->status);
        $this->assertSame('critical', $latest->urgency);

        // Re-running forecast updates the new active row in place (no duplicate active rows).
        $stats4 = $service->generate();
        $this->assertSame(0, $stats4['created']);
        $this->assertSame(1, $stats4['updated']);
        $this->assertSame(2, OrderSuggestion::where('product_id', $product->id)->count());
    }

    public function test_dismissed_rule_b_preserves_same_stock_and_re_alerts_when_stock_worsens_or_after_stock_in(): void
    {
        $admin = $this->admin();
        $product = $this->product($admin, stock: 5, sku: 'PAI-BRU-2IN');
        $service = app(ForecastingService::class);

        $dismissed = OrderSuggestion::create([
            'product_id' => $product->id,
            'status' => OrderSuggestion::STATUS_DISMISSED,
            'avg_daily' => 0,
            'reorder_point' => 10,
            'suggested_qty' => 5,
            'current_stock' => 5,
            'window_days' => 30,
            'urgency' => 'critical',
            'reason' => 'Low stock.',
            'generated_at' => now()->subHours(2),
            'actioned_at' => now()->subHour(),
            'actioned_by' => $admin->id,
        ]);

        // Same stock (5) -> preserved, no spam.
        $stats1 = $service->generate();
        $this->assertSame(0, $stats1['created']);
        $this->assertSame(1, $stats1['preserved']);

        // Rule B: stock worsens from 5 -> 0 (Out of Stock) without Stock In -> creates new active row.
        $product->update(['current_stock' => 0]);

        $stats2 = $service->generate();
        $this->assertSame(1, $stats2['created']);
        $this->assertSame(OrderSuggestion::STATUS_DISMISSED, $dismissed->fresh()->status);

        $second = OrderSuggestion::where('product_id', $product->id)->latest('id')->first();
        $this->assertSame(OrderSuggestion::STATUS_ACTIVE, $second->status);
        $this->assertSame(0, $second->current_stock);
        $this->assertSame('critical', $second->urgency);

        // Admin dismisses again while already at 0 -> stays preserved (no spam at 0).
        $second->update([
            'status' => OrderSuggestion::STATUS_DISMISSED,
            'actioned_at' => now()->subMinutes(30),
            'actioned_by' => $admin->id,
        ]);

        $stats3 = $service->generate();
        $this->assertSame(0, $stats3['created']);
        $this->assertSame(1, $stats3['preserved']);

        // New positive Stock In arrives after second dismissal, then stock depletes to 2 -> creates 3rd row.
        $delivery = StockIn::create([
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'quantity_received' => 15,
            'unit_of_measure' => 'piece',
            'unit_conversion' => 1,
            'piece_delta' => 15,
            'stock_before' => 0,
            'stock_after' => 15,
            'note' => 'Next cycle delivery',
        ]);
        $delivery->forceFill(['created_at' => now()->subMinutes(5)])->save();

        $product->update(['current_stock' => 2]);

        $stats4 = $service->generate();
        $this->assertSame(1, $stats4['created']);
        $this->assertSame(3, OrderSuggestion::where('product_id', $product->id)->count());

        $third = OrderSuggestion::where('product_id', $product->id)->latest('id')->first();
        $this->assertSame(OrderSuggestion::STATUS_ACTIVE, $third->status);
        $this->assertSame(2, $third->current_stock);
    }
}
