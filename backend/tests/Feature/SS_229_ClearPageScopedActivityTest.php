<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-229 (Parent SS-205: Clear Page-Scoped Recent Activity - Admin Options Menu)
 * [Testing] Test clear only removes the page's own actions, Cashier is blocked, and invalid filter rejected
 */
class SS_229_ClearPageScopedActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss229_clear_is_strictly_page_scoped_and_blocks_cashier(): void
    {
        $admin = User::factory()->create([
            'name' => 'Clear Admin',
            'username' => 'clearadmin',
            'email' => 'clearadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $cashier = User::factory()->create([
            'name' => 'Clear Cashier',
            'username' => 'clearcashier',
            'email' => 'clearcashier@example.com',
            'password' => Hash::make('123456'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => 'supplier_created',
            'description' => 'Added supplier A',
        ]);
        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => 'category_created',
            'description' => 'Added category B',
        ]);

        // Cashier blocked -> 403
        $this->actingAs($cashier)->deleteJson('/api/activity/recent?actions=supplier_created')
            ->assertStatus(403);

        // Missing actions filter -> 422
        $this->actingAs($admin)->deleteJson('/api/activity/recent')
            ->assertStatus(422);

        // Clearing supplier actions leaves category actions untouched
        $this->actingAs($admin)->deleteJson('/api/activity/recent?actions=supplier_created')
            ->assertOk()
            ->assertJsonPath('deleted', 1);

        $this->assertDatabaseMissing('activity_logs', ['action' => 'supplier_created']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'category_created']);
    }
}
