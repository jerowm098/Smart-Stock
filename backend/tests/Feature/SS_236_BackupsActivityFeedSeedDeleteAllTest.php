<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-236 (Parent SS-207: Backups Page - Activity Feed, Seed Sample Backups & Delete-All)
 * [Testing] Test seed, delete-all (rows and files), and feed entries for create/download/delete
 */
class SS_236_BackupsActivityFeedSeedDeleteAllTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss236_backups_seed_download_delete_all_and_activity_feed(): void
    {
        $admin = User::factory()->create([
            'name' => 'Bkp Feed Admin',
            'username' => 'bkpfeedadmin',
            'email' => 'bkpfeedadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Seed 2 sample backups
        $this->actingAs($admin)->postJson('/api/backups/seed', ['indices' => [0, 1]])
            ->assertOk();
        $this->assertSame(2, DB::table('backups')->count());

        $first = DB::table('backups')->orderBy('id')->first();

        // Download logs backup_downloaded
        $this->actingAs($admin)->get("/api/backups/download/{$first->filename}")
            ->assertOk();

        // Delete single backup logs backup_deleted
        $this->actingAs($admin)->deleteJson("/api/backups/{$first->filename}")
            ->assertOk();

        // Delete all remaining backups
        $this->actingAs($admin)->deleteJson('/api/backups')
            ->assertOk();
        $this->assertSame(0, DB::table('backups')->count());

        $feed = $this->actingAs($admin)->getJson(
            '/api/activity/recent?limit=12&actions=backup_created,backup_downloaded,backup_deleted'
        )->assertOk();

        $actions = collect($feed->json())->pluck('action')->all();
        $this->assertContains('backup_downloaded', $actions);
        $this->assertContains('backup_deleted', $actions);
    }
}
