<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-223 (Parent SS-203: Suppliers Page - Activity Feed)
 * [Testing] Test adding/removing a supplier creates the correct feed entries
 */
class SS_223_SuppliersActivityFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss223_adding_and_removing_supplier_creates_activity_feed_entries(): void
    {
        $admin = User::factory()->create([
            'name' => 'Sup Feed Admin',
            'username' => 'supfeedadmin',
            'email' => 'supfeedadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $created = $this->actingAs($admin)->postJson('/api/suppliers', [
            'name' => 'VoltEdge Electrical Supplies',
            'contact_person' => 'Carlos Villanueva',
            'phone' => '0921-555-0105',
            'email' => 'sales@voltedge.ph',
        ])->assertStatus(201);

        $supplierId = (int) $created->json('supplier.id');

        $this->actingAs($admin)->deleteJson("/api/suppliers/{$supplierId}")
            ->assertOk();

        $feed = $this->actingAs($admin)->getJson(
            '/api/activity/recent?limit=12&actions=supplier_created,supplier_updated,supplier_removed'
        )->assertOk();

        $actions = collect($feed->json())->pluck('action')->all();
        $this->assertContains('supplier_created', $actions);
        $this->assertContains('supplier_removed', $actions);
    }
}
