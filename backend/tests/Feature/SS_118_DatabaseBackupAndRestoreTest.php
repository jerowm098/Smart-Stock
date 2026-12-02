<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-118 (Parent SS-39: Set Up Regular Database Backups)
 * [Testing] Test backup file generation and conduct trial database restoration
 */
class SS_118_DatabaseBackupAndRestoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss118_backup_generation_and_trial_database_restoration(): void
    {
        $admin = User::factory()->create([
            'name' => 'Backup Admin',
            'username' => 'backupadmin',
            'email' => 'backupadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        Product::create([
            'user_id' => $admin->id,
            'name' => 'Backup Test Hammer',
            'sku' => 'BAC-HAM-16OZ',
            'category' => 'Hand Tools',
            'price' => 250,
            'current_stock' => 14,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
            'is_active' => true,
        ]);

        // Generate a real backup via API
        $runRes = $this->actingAs($admin)->postJson('/api/backups/run', ['range' => 'all']);
        $runRes->assertOk();

        $backup = DB::table('backups')->orderByDesc('id')->first();
        $this->assertNotNull($backup);
        $this->assertNotEmpty($backup->content);

        // Delete product to simulate data loss
        Product::query()->delete();
        $this->assertSame(0, Product::count());

        // Trial restore using the generated JSON backup file
        $upload = UploadedFile::fake()->createWithContent($backup->filename, $backup->content);

        $restoreRes = $this->actingAs($admin)->post('/api/system/restore-backup', [
            'password' => '123456',
            'backup' => $upload,
        ], ['Accept' => 'application/json']);

        $restoreRes->assertOk();
        $this->assertDatabaseHas('products', [
            'sku' => 'BAC-HAM-16OZ',
            'current_stock' => 14,
        ]);

        // Clean up any disk backup created during the test
        $this->actingAs($admin)->deleteJson('/api/backups');
    }
}
