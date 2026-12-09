<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\BrevoMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrevoNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        config([
            'services.brevo.key' => 'xkeysib-test-fake-key',
            'services.brevo.from_email' => 'noreply@smartstock.ph',
            'services.brevo.from_name' => 'Smart-Stock',
            'app.frontend_url' => 'https://smart-stock.test',
        ]);
    }

    public function test_email_recipient_validation_rejects_invalid_and_placeholder_domains(): void
    {
        $this->assertFalse(BrevoMailer::validateRecipientEmail('')['valid']);
        $this->assertFalse(BrevoMailer::validateRecipientEmail('not-an-email')['valid']);
        $this->assertFalse(BrevoMailer::validateRecipientEmail('cashier@example.com')['valid']);
        $this->assertFalse(BrevoMailer::validateRecipientEmail('staff@smartstock.local')['valid']);
        $this->assertFalse(BrevoMailer::validateRecipientEmail('user@test.com')['valid']);

        $ok = BrevoMailer::validateRecipientEmail('juan.delacruz@gmail.com');
        $this->assertTrue($ok['valid']);
        $this->assertNull($ok['reason']);
    }

    public function test_account_status_email_validates_recipient_and_returns_notice_when_invalid(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<ok@brevo>'], 201)]);

        $admin = User::create([
            'name' => 'Admin Owner',
            'username' => 'adminowner',
            'email' => 'adminowner@gmail.com',
            'password' => Hash::make('SecretPass123!@#'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $invalidEmailUser = User::create([
            'name' => 'Invalid Mail Staff',
            'username' => 'invalidstaff',
            'email' => 'staff@example.com',
            'password' => Hash::make('SecretPass123!@#'),
            'role' => 'cashier',
            'is_active' => false,
            'password_setup_pending' => false,
        ]);

        $resInvalid = $this->actingAs($admin)->postJson("/api/users/{$invalidEmailUser->id}/activate");
        $resInvalid->assertOk()
            ->assertJsonPath('email_notified', false);
        $this->assertNotEmpty($resInvalid->json('email_notice'));
        Http::assertNothingSent();

        $validEmailUser = User::create([
            'name' => 'Valid Mail Staff',
            'username' => 'validstaff',
            'email' => 'validstaff@gmail.com',
            'password' => Hash::make('SecretPass123!@#'),
            'role' => 'cashier',
            'is_active' => false,
            'password_setup_pending' => false,
        ]);

        $resValid = $this->actingAs($admin)->postJson("/api/users/{$validEmailUser->id}/activate");
        $resValid->assertOk()
            ->assertJsonPath('email_notified', true)
            ->assertJsonPath('email_notice', null);

        Http::assertSentCount(1);

        // Second rapid reactivation hits the 60s anti-spam cooldown
        $resRepeat = $this->actingAs($admin)->postJson("/api/users/{$validEmailUser->id}/activate");
        $resRepeat->assertOk()
            ->assertJsonPath('email_notified', false);
        $this->assertStringContainsString('prevent spam', (string) $resRepeat->json('email_notice'));
        Http::assertSentCount(1);
    }

    public function test_password_reset_sends_security_confirmation_email(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<pw@brevo>'], 201)]);

        $rawToken = str_repeat('a', 64);
        $user = User::create([
            'name' => 'Reset User',
            'username' => 'resetuser',
            'email' => 'resetuser@gmail.com',
            'password' => Hash::make('OldStrongPass123!@#'),
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $user->forceFill([
            'reset_token' => hash('sha256', $rawToken),
            'reset_token_expires_at' => now()->addMinutes(30),
        ])->save();

        $res = $this->postJson('/api/auth/reset-password', [
            'token' => $rawToken,
            'password' => 'NewStrongPass123!@#',
            'password_confirmation' => 'NewStrongPass123!@#',
        ]);

        $res->assertOk()->assertJsonPath('email_notified', true);
        Http::assertSent(function ($request) use ($user): bool {
            $body = $request->data();
            return ($body['to'][0]['email'] ?? '') === $user->email
                && str_contains((string) ($body['subject'] ?? ''), 'password was changed');
        });
    }

    public function test_transaction_refund_sends_gcash_and_cash_email_notification(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<ref@brevo>'], 201)]);

        $admin = User::create([
            'name' => 'Store Admin',
            'username' => 'storeadmin1',
            'email' => 'storeadmin1@gmail.com',
            'password' => Hash::make('SecretPass123!@#'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Claw Hammer 16oz',
            'sku' => 'CLA-HAM-16oz',
            'category' => 'Hand Tools',
            'price' => 250,
            'current_stock' => 20,
            'reorder_threshold' => 5,
            'receiving_unit' => 'piece',
            'is_active' => true,
            'is_listed' => true,
            'is_defect' => false,
        ]);

        $sale = Sale::create([
            'user_id' => $admin->id,
            'channel' => 'admin',
            'payment_method' => 'gcash',
            'total_amount' => 500,
            'payment_amount' => 500,
            'change_amount' => 0,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 250,
            'line_total' => 500,
        ]);

        $res = $this->actingAs($admin)->postJson("/api/dashboard/transactions/{$sale->id}/refund", [
            'refund_method' => 'gcash',
            'refund_reason' => 'Customer changed mind',
        ]);

        $res->assertOk()->assertJsonPath('email_notified', true);
        Http::assertSent(function ($request): bool {
            $body = $request->data();
            return str_contains((string) ($body['subject'] ?? ''), 'Refund Notice')
                && str_contains((string) ($body['htmlContent'] ?? ''), 'GCash Reminder');
        });
    }

    public function test_low_stock_alert_deduplicates_and_daily_digest_command_runs(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<low@brevo>'], 201)]);

        $admin = User::create([
            'name' => 'Inventory Admin',
            'username' => 'invadmin',
            'email' => 'invadmin@gmail.com',
            'password' => Hash::make('SecretPass123!@#'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Latex Paint 4L',
            'sku' => 'LAT-PAI-4L',
            'category' => 'Paints',
            'price' => 680,
            'current_stock' => 6,
            'reorder_threshold' => 5,
            'receiving_unit' => 'gallon',
            'is_active' => true,
            'is_listed' => true,
            'is_defect' => false,
        ]);

        // Adjust stock down to 5 (hits low-stock threshold) -> sends 1 email
        $this->actingAs($admin)->postJson('/api/inventory/adjust', [
            'product_id' => $product->id,
            'reason' => 'correction',
            'delta' => -1,
        ])->assertOk();

        Http::assertSentCount(1);

        // Adjust stock down to 4 (still low-stock) -> throttled by 6h cooldown
        $this->actingAs($admin)->postJson('/api/inventory/adjust', [
            'product_id' => $product->id,
            'reason' => 'correction',
            'delta' => -1,
        ])->assertOk();

        Http::assertSentCount(1);

        // Daily digest Artisan command sends 1 digest email regardless of on-threshold cooldown
        $this->artisan('inventory:notify-low-stock')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_suspicious_failed_logins_trigger_single_alert_with_cooldown(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<sec@brevo>'], 201)]);

        User::create([
            'name' => 'Security Admin',
            'username' => 'secadmin',
            'email' => 'secadmin@gmail.com',
            'password' => Hash::make('ValidAdminPass123!@#'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 2; $i++) {
            $this->postJson('/api/auth/login', [
                'username' => 'secadmin',
                'password' => 'WrongPassword999!',
            ])->assertStatus(401);
        }

        Http::assertNothingSent();

        // 3rd consecutive failed attempt triggers the suspicious login alert
        $this->postJson('/api/auth/login', [
            'username' => 'secadmin',
            'password' => 'WrongPassword999!',
        ])->assertStatus(401);

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $body = $request->data();
            return str_contains((string) ($body['subject'] ?? ''), 'Repeated Failed Sign-In Attempts');
        });
    }
}
