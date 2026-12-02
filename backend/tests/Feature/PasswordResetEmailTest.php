<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * SS-120 / D3 — Brevo delivery for password resets.
 *
 * Proves the raw reset token is NEVER sent back in the JSON response when
 * either Brevo path is configured, while the BRD's no-email fallback still
 * works for local demos. No real Brevo key is needed: both transports are
 * faked in the test.
 */
class PasswordResetEmailTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create([
            'name' => 'Brevo Tester',
            'username' => 'brevotester',
            'email' => 'brevotester@example.com',
            'password' => Hash::make('oldpass123'),
            'role' => 'cashier',
            'is_active' => true,
        ]);
    }

    public function test_brevo_api_configured_emails_the_link_and_never_returns_the_token(): void
    {
        config([
            'services.brevo.key' => 'test-api-key',
            'services.brevo.login' => null,
            'services.brevo.password' => null,
            'services.brevo.from_email' => 'noreply@example.com',
            'services.brevo.from_name' => 'Smart-Stock',
            'app.frontend_url' => 'http://localhost:5173',
        ]);
        Http::fake([
            'api.brevo.com/*' => Http::response(['messageId' => 'test-message-id'], 200),
        ]);
        Mail::fake();

        $user = $this->user();

        $response = $this->postJson('/api/auth/forgot-password', [
            'identifier' => $user->email,
        ]);

        $response->assertOk()
            ->assertJson(['email_sent' => true])
            ->assertJsonMissingPath('reset_token')
            ->assertJsonMissingPath('reset_url')
            ->assertJsonMissingPath('expires_at');

        Http::assertSent(function (Request $request) use ($user) {
            $data = $request->data();
            $payload = str_replace('\\/', '/', json_encode($data));

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && str_contains((string) $payload, $user->email)
                && str_contains((string) ($data['htmlContent'] ?? ''), 'http://localhost:5173/reset-password?token=')
                && str_contains((string) ($data['textContent'] ?? ''), 'http://localhost:5173/reset-password?token=')
                && $request->hasHeader('api-key', 'test-api-key');
        });
        Mail::assertNothingSent();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $user->fresh()->reset_token);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'password_reset_requested',
        ]);
    }

    public function test_brevo_api_failure_falls_back_to_smtp_when_configured(): void
    {
        config([
            'mail.default' => 'smtp',
            'services.brevo.key' => 'test-api-key',
            'services.brevo.login' => 'test-login@smtp-brevo.com',
            'services.brevo.password' => 'test-smtp-key',
            'services.brevo.from_email' => 'noreply@example.com',
            'services.brevo.from_name' => 'Smart-Stock',
            'app.frontend_url' => 'http://localhost:5173',
        ]);
        Http::fake([
            'api.brevo.com/*' => Http::response(['message' => 'Service unavailable'], 503),
        ]);
        Mail::fake();

        $user = $this->user();

        $response = $this->postJson('/api/auth/forgot-password', [
            'identifier' => $user->email,
        ]);

        $response->assertOk()
            ->assertJson(['email_sent' => true])
            ->assertJsonMissingPath('reset_token')
            ->assertJsonMissingPath('reset_url');

        Http::assertSentCount(1);
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user) {
            return $mail->hasTo($user->email)
                && str_contains($mail->textBody, 'http://localhost:5173/reset-password?token=');
        });
    }

    public function test_unknown_account_returns_not_found_and_sends_no_email(): void
    {
        config([
            'services.brevo.key' => 'test-api-key',
            'services.brevo.from_email' => 'noreply@example.com',
            'services.brevo.from_name' => 'Smart-Stock',
        ]);
        Http::fake();
        Mail::fake();

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => 'doesnotexist@example.com',
        ]);

        $response->assertNotFound()
            ->assertJson([
                'message' => 'No account found with that email address.',
            ])
            ->assertJsonMissingPath('email_sent')
            ->assertJsonMissingPath('reset_token')
            ->assertJsonMissingPath('reset_url');

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_username_input_is_rejected_with_validation_error(): void
    {
        config([
            'services.brevo.key' => 'test-api-key',
            'services.brevo.from_email' => 'noreply@example.com',
            'services.brevo.from_name' => 'Smart-Stock',
        ]);
        Http::fake();
        Mail::fake();

        $user = $this->user();

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => $user->username,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_inactive_account_is_rejected_and_sends_no_email(): void
    {
        config([
            'services.brevo.key' => 'test-api-key',
            'services.brevo.from_email' => 'noreply@example.com',
            'services.brevo.from_name' => 'Smart-Stock',
        ]);
        Http::fake();
        Mail::fake();

        $inactive = User::factory()->create([
            'name' => 'Inactive User',
            'username' => 'inactiveuser',
            'email' => 'inactive@example.com',
            'password' => Hash::make('oldpass123'),
            'role' => 'cashier',
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/auth/forgot-password', [
            'identifier' => $inactive->email,
        ]);

        $response->assertForbidden()
            ->assertJson([
                'message' => 'This account is inactive. Please contact an administrator.',
            ])
            ->assertJsonMissingPath('email_sent')
            ->assertJsonMissingPath('reset_token');

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_brevo_smtp_fallback_emails_the_link_and_never_returns_the_token(): void
    {
        config([
            'mail.default' => 'smtp',
            'services.brevo.key' => null,
            'services.brevo.login' => 'test-login@smtp-brevo.com',
            'services.brevo.password' => 'test-smtp-key',
            'services.brevo.from_email' => 'noreply@example.com',
            'services.brevo.from_name' => 'Smart-Stock',
        ]);
        Http::fake();
        Mail::fake();

        $user = $this->user();

        $response = $this->postJson('/api/auth/forgot-password', [
            'identifier' => $user->email,
        ]);

        $response->assertOk()
            ->assertJson(['email_sent' => true])
            ->assertJsonMissingPath('reset_token')
            ->assertJsonMissingPath('reset_url')
            ->assertJsonMissingPath('expires_at');

        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user) {
            return $mail->hasTo($user->email)
                && str_contains($mail->htmlBody, '/reset-password?token=')
                && str_contains($mail->htmlBody, 'Brevo Tester');
        });
        Http::assertNothingSent();
    }

    public function test_no_brevo_credentials_keeps_the_local_demo_fallback(): void
    {
        config([
            'mail.default' => 'array',
            'services.brevo.key' => null,
            'services.brevo.login' => null,
            'services.brevo.password' => null,
        ]);
        Http::fake();
        Mail::fake();

        $user = $this->user();

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => $user->email,
        ]);

        $response->assertOk()
            ->assertJson(['demo_mode' => true])
            ->assertJsonStructure(['reset_token', 'reset_url', 'expires_at']);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_creating_user_sends_welcome_email_via_brevo_with_default_password(): void
    {
        config([
            'services.brevo.key' => 'test-api-key',
            'services.brevo.login' => null,
            'services.brevo.password' => null,
            'services.brevo.from_email' => 'noreply@example.com',
            'services.brevo.from_name' => 'Smart-Stock',
            'app.frontend_url' => 'http://localhost:5173',
        ]);
        Http::fake([
            'api.brevo.com/*' => Http::response(['messageId' => 'welcome-msg-id'], 200),
        ]);
        Mail::fake();

        $admin = User::factory()->create([
            'name' => 'Store Admin',
            'username' => 'storeadmin',
            'email' => 'storeadmin@example.com',
            'password' => Hash::make('Admin123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Maria Santos',
            'username' => 'msantos',
            'email' => 'msantos@gmail.com',
            'role' => 'cashier',
            'password' => 'Secret99!',
            'password_confirmation' => 'Secret99!',
        ]);

        $response->assertCreated()
            ->assertJson([
                'message' => 'Account created and welcome email sent.',
                'email_sent' => true,
            ]);

        Http::assertSent(function (Request $request) {
            $data = $request->data();
            $html = (string) ($data['htmlContent'] ?? '');
            $text = (string) ($data['textContent'] ?? '');

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && ($data['to'][0]['email'] ?? null) === 'msantos@gmail.com'
                && str_contains($html, 'msantos')
                && str_contains($html, 'http://localhost:5173/login')
                && str_contains($text, 'http://localhost:5173/login')
                && str_contains($html, 'Secret99!')
                && str_contains($text, 'Secret99!');
        });
        Mail::assertNothingSent();
    }
}
