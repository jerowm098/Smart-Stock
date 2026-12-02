<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Jira SS-217 (Parent SS-201: Users Page - Account Activity Feed)
 * [Testing] Test each user action appears in the feed with correct details and no password data
 */
class SS_217_UsersActivityFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss217_user_actions_appear_in_feed_without_leaking_passwords(): void
    {
        $admin = User::factory()->create([
            'name' => 'Feed Admin',
            'username' => 'feedadmin',
            'email' => 'feedadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $secretCreate = 'UniqueSecretCreate99';
        $secretReset = 'UniqueSecretReset88';

        // Create
        $created = $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Audit Target',
            'username' => 'audittarget',
            'email' => 'audittarget@example.com',
            'role' => 'cashier',
            'password' => $secretCreate,
            'password_confirmation' => $secretCreate,
        ])->assertStatus(201);
        $userId = (int) $created->json('user.id');

        // Edit
        $this->actingAs($admin)->putJson("/api/users/{$userId}", [
            'name' => 'Audit Target Two',
            'username' => 'audittarget',
            'email' => 'audittarget@example.com',
            'role' => 'cashier',
        ])->assertOk();

        // Reset password
        $this->actingAs($admin)->postJson("/api/users/{$userId}/reset-password", [
            'password' => $secretReset,
            'password_confirmation' => $secretReset,
        ])->assertOk();

        // Deactivate & Reactivate
        $this->actingAs($admin)->postJson("/api/users/{$userId}/deactivate")->assertOk();
        $this->actingAs($admin)->postJson("/api/users/{$userId}/activate")->assertOk();

        $feed = $this->actingAs($admin)->getJson(
            '/api/activity/recent?limit=20&actions=user_created,user_updated,user_deactivated,user_reactivated,user_password_reset'
        );
        $feed->assertOk();

        $actions = collect($feed->json())->pluck('action')->all();
        $this->assertContains('user_created', $actions);
        $this->assertContains('user_updated', $actions);
        $this->assertContains('user_password_reset', $actions);
        $this->assertContains('user_deactivated', $actions);
        $this->assertContains('user_reactivated', $actions);

        // No raw password data anywhere in the feed payload
        $rawJson = (string) $feed->getContent();
        $this->assertStringNotContainsString($secretCreate, $rawJson);
        $this->assertStringNotContainsString($secretReset, $rawJson);
    }
}
