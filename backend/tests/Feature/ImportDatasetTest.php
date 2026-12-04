<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OrderSuggestion;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ImportDatasetTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_import_store_dataset_and_accounts_are_preserved(): void
    {
        $admin = User::factory()->create([
            'name' => 'Store Admin',
            'username' => 'storeadmin',
            'email' => 'storeadmin@example.com',
            'password' => Hash::make('Admin123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $defaultCashier = User::factory()->create([
            'name' => 'Default Cashier',
            'username' => 'defaultcashier',
            'email' => 'defaultcashier@example.com',
            'password' => Hash::make('Cashier123!'),
            'role' => 'cashier',
            'is_active' => true,
            'is_default' => true,
        ]);

        // Cashier cannot access endpoint
        $this->actingAs($defaultCashier)
            ->postJson('/api/system/import-dataset', ['password' => 'Cashier123!'])
            ->assertStatus(403);

        // Wrong admin password rejected
        $this->actingAs($admin)
            ->postJson('/api/system/import-dataset', ['password' => 'WrongPass'])
            ->assertStatus(422);

        // Valid admin import succeeds
        $response = $this->actingAs($admin)
            ->postJson('/api/system/import-dataset', ['password' => 'Admin123!'])
            ->assertStatus(201);

        $response
            ->assertJsonPath('imported.products', 269)
            ->assertJsonPath('imported.categories', 13)
            ->assertJsonPath('imported.suppliers', 1)
            ->assertJsonPath('imported.transactions', 323)
            ->assertJsonPath('imported.line_items', 681);

        $this->assertSame(269, Product::count());
        $this->assertSame(13, Category::count());
        $this->assertSame(1, Supplier::count());
        $this->assertSame(323, Sale::count());
        $this->assertSame(681, SaleItem::count());
        $this->assertGreaterThan(0, OrderSuggestion::count());
        $this->assertSame(OrderSuggestion::count(), (int) $response->json('imported.order_suggestions'));

        // Native Smart-Stock SKU is generated and source dataset code is stored separately
        $sample = Product::where('dataset_code', 'IP-093')->first();
        $this->assertNotNull($sample);
        $this->assertNotSame('IP-093', $sample->sku);
        $this->assertStringContainsString('4L', $sample->sku);

        // Fractional sizes (e.g. 1 1/2in) generate clean native SKUs
        $fractionSample = Product::where('dataset_code', 'IP-002')->first();
        $this->assertNotNull($fractionSample);
        $this->assertSame('Masking Tape 1 1/2in', $fractionSample->name);
        $this->assertSame('inch', $fractionSample->receiving_unit);
        $this->assertStringContainsString('1-1/2in', $fractionSample->sku);

        // Previously unsplit items now carry explicit size + unit suffixes (no blank Product size in Edit Stock)
        $sandpaper = Product::where('dataset_code', 'IP-006')->first();
        $this->assertNotNull($sandpaper);
        $this->assertSame('Sandpaper (Liha) #120 1sht', $sandpaper->name);
        $this->assertSame('sheet', $sandpaper->receiving_unit);

        $elecTape = Product::where('dataset_code', 'NM-085')->first();
        $this->assertNotNull($elecTape);
        $this->assertSame('Electrical Tape Small (19mm) 4m', $elecTape->name);
        $this->assertSame('meter', $elecTape->receiving_unit);

        // Every imported product ends with a splittable <size><unitSuffix>
        $unitSuffixes = 'pc|in|mm|cm|m|ft|kg|g|oz|L|mL|gal|V|W|AWG|bx|sck|bag|pk|set|rl|bdl|can|btl|tb|sht';
        $unsplit = Product::all()->filter(function (Product $p) use ($unitSuffixes) {
            return ! preg_match('/\s+\d+(?:\s+\d+\/\d+|\/\d+)?\s*(?:' . $unitSuffixes . ')$/i', $p->name);
        });
        $this->assertCount(0, $unsplit, 'All imported products must have a splittable product size & unit suffix.');

        // Protected accounts remain intact
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('users', ['id' => $defaultCashier->id, 'is_default' => true]);

        // Re-importing replaces cleanly with no duplicates
        $this->actingAs($admin)
            ->postJson('/api/system/import-dataset', ['password' => 'Admin123!'])
            ->assertStatus(201);

        $this->assertSame(269, Product::count());
        $this->assertSame(323, Sale::count());
        $this->assertSame(681, SaleItem::count());
        $this->assertGreaterThan(0, OrderSuggestion::count());
        $this->assertSame(OrderSuggestion::count(), (int) $response->json('imported.order_suggestions'));

        // Selective import: catalog only
        $this->actingAs($admin)
            ->postJson('/api/system/import-dataset', [
                'password' => 'Admin123!',
                'sources' => ['catalog'],
            ])
            ->assertStatus(201)
            ->assertJsonPath('imported.products', 269)
            ->assertJsonPath('imported.transactions', 0);

        $this->assertSame(269, Product::count());
        $this->assertSame(0, Sale::count());

        // Selective import: transactions only (links to existing imported catalog)
        $this->actingAs($admin)
            ->postJson('/api/system/import-dataset', [
                'password' => 'Admin123!',
                'sources' => ['transactions'],
            ])
            ->assertStatus(201)
            ->assertJsonPath('imported.products', 0)
            ->assertJsonPath('imported.transactions', 323);

        $this->assertSame(269, Product::count());
        $this->assertSame(323, Sale::count());
        $this->assertSame(681, SaleItem::count());
    }
}
