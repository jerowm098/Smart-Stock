<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-142 (Parent SS-123: Manage Hardware Categories - Add/Edit/Delete)
 * [Testing] Test add/rename/delete category and blocked deletion when in use
 */
class SS_142_ManageHardwareCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss142_category_crud_and_blocked_deletion_when_in_use(): void
    {
        $admin = User::factory()->create([
            'name' => 'Category Admin',
            'username' => 'catcrudadmin',
            'email' => 'catcrudadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Add category
        $created = $this->actingAs($admin)->postJson('/api/categories', [
            'name' => 'Fasteners',
            'description' => 'Nails, screws, bolts.',
        ])->assertStatus(201);
        $catId = (int) $created->json('category.id');

        // Rename category
        $this->actingAs($admin)->putJson("/api/categories/{$catId}", [
            'name' => 'Hardware Fasteners',
            'description' => 'Nails, screws, bolts, washers.',
        ])->assertOk();

        // Attach a product -> deletion blocked with 422
        $product = Product::create([
            'user_id' => $admin->id,
            'category_id' => $catId,
            'name' => 'Wood Screw 2in',
            'sku' => 'WOO-SCR-2IN',
            'category' => 'Hardware Fasteners',
            'price' => 45,
            'current_stock' => 20,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->deleteJson("/api/categories/{$catId}")
            ->assertStatus(422);

        // Detach/delete product -> category deletion succeeds
        $product->delete();
        $this->actingAs($admin)->deleteJson("/api/categories/{$catId}")
            ->assertOk();
    }
}
