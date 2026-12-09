<?php

namespace App\Services;

use App\Mail\AccountCreatedMail;
use App\Mail\AccountVerificationCodeMail;
use App\Mail\PasswordResetMail;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * SS-120 / D3 — Brevo transactional email for password resets.
 *
 * Two delivery paths, both using credentials from the git-ignored key folder:
 *
 *  1. PRIMARY — Brevo REST "SMTP API": POST https://api.brevo.com/v3/smtp/email
 *     with BREVO_API_KEY (xkeysib-...). No outbound SMTP port needed on Render.
 *  2. FALLBACK — Brevo SMTP relay: smtp-relay.brevo.com:587 TLS with
 *     MAIL_USERNAME (xxxxx@smtp-brevo.com) + MAIL_PASSWORD (xsmtpsib-...).
 *
 * If neither is configured, isConfigured() is false and the app keeps the
 * documented BRD fallback (token shown in the JSON response for local demos).
 *
 * The token is included ONLY in the emailed link. It is never logged, never
 * returned in an API response, and is stored hashed in the database.
 */
class BrevoMailer
{
    private const API_ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    public static function isConfigured(): bool
    {
        return filled(config('services.brevo.key')) || self::smtpConfigured();
    }

    public static function deliveryMode(): string
    {
        if (filled(config('services.brevo.key'))) {
            return 'Brevo API (xkeysib)';
        }

        if (self::smtpConfigured()) {
            return 'Brevo SMTP relay (xsmtpsib)';
        }

        return 'Local demo (no Brevo credentials)';
    }

    private static function smtpConfigured(): bool
    {
        return config('mail.default') === 'smtp'
            && filled(config('services.brevo.login'))
            && filled(config('services.brevo.password'));
    }

    /**
     * Send a password-reset link. Returns true on success; failures are
     * reported to the log and returned as false so the caller can respond
     * without leaking the token.
     */
    public static function sendPasswordReset(
        string $toEmail,
        string $toName,
        string $resetUrl,
        int $minutes
    ): bool {
        if (! self::isConfigured()) {
            return false;
        }

        $mail = new PasswordResetMail(
            $toName,
            $resetUrl,
            $minutes,
            (string) config('services.brevo.from_email'),
            (string) config('services.brevo.from_name')
        );

        return self::deliver(
            $toEmail,
            $toName,
            'Smart-Stock password reset link',
            $mail->fromEmail,
            $mail->fromName,
            $mail->htmlBody,
            $mail->textBody,
            $mail,
            'password-reset'
        );
    }

    /**
     * Send a welcome email when an administrator creates a new user account,
     * including the auto-generated default password so the user can sign in
     * and change it anytime.
     */
    public static function sendAccountCreated(
        string $toEmail,
        string $toName,
        string $username,
        string $role,
        string $loginUrl,
        ?string $defaultPassword = null
    ): bool {
        if (! self::isConfigured()) {
            return false;
        }

        $mail = new AccountCreatedMail(
            $toName,
            $username,
            $role,
            $loginUrl,
            (string) config('services.brevo.from_email'),
            (string) config('services.brevo.from_name'),
            $defaultPassword
        );

        return self::deliver(
            $toEmail,
            $toName,
            'Your Smart-Stock account is ready',
            $mail->fromEmail,
            $mail->fromName,
            $mail->htmlBody,
            $mail->textBody,
            $mail,
            'account-created'
        );
    }

    /**
     * Send a 6-digit verification code for self-service email or password changes.
     */
    public static function sendVerificationCode(
        string $toEmail,
        string $toName,
        string $code,
        string $purpose,
        int $minutes = 10
    ): bool {
        if (! self::isConfigured()) {
            return false;
        }

        $mail = new AccountVerificationCodeMail(
            $toName,
            $code,
            $purpose,
            $minutes,
            (string) config('services.brevo.from_email'),
            (string) config('services.brevo.from_name')
        );

        return self::deliver(
            $toEmail,
            $toName,
            $mail->mailSubject,
            $mail->fromEmail,
            $mail->fromName,
            $mail->htmlBody,
            $mail->textBody,
            $mail,
            $purpose === 'email_change' ? 'email-change-code' : 'password-change-code'
        );
    }

    private static function deliver(
        string $toEmail,
        string $toName,
        string $subject,
        string $fromEmail,
        string $fromName,
        string $htmlBody,
        string $textBody,
        Mailable $mail,
        string $context
    ): bool {
        if (filled(config('services.brevo.key'))) {
            try {
                if (self::sendViaApi($toEmail, $toName, $subject, $fromEmail, $fromName, $htmlBody, $textBody, $context)) {
                    return true;
                }
            } catch (\Throwable $e) {
                Log::warning("Brevo API {$context} email failed: " . $e->getMessage());
            }

            if (! self::smtpConfigured()) {
                return false;
            }

            Log::info("Brevo API failed; falling back to Brevo SMTP relay for {$context} email.");
        }

        if (! self::smtpConfigured()) {
            return false;
        }

        try {
            Mail::to($toEmail)->send($mail);

            return true;
        } catch (\Throwable $e) {
            Log::warning("Brevo SMTP {$context} email failed: " . $e->getMessage());

            return false;
        }
    }

    private static function sendViaApi(
        string $toEmail,
        string $toName,
        string $subject,
        string $fromEmail,
        string $fromName,
        string $htmlBody,
        string $textBody,
        string $context
    ): bool {
        $response = Http::withHeaders([
            // Brevo expects the header name `api-key` (with a hyphen).
            // `apikey` returns 401 "authentication not found in headers".
            'api-key' => (string) config('services.brevo.key'),
            'accept' => 'application/json',
            'content-type' => 'application/json',
        ])->timeout(15)->post(self::API_ENDPOINT, [
            'sender' => ['name' => $fromName, 'email' => $fromEmail],
            'to' => [['name' => $toName, 'email' => $toEmail]],
            'subject' => $subject,
            'htmlContent' => $htmlBody,
            'textContent' => $textBody,
        ]);

        if ($response->successful()) {
            return true;
        }

        Log::warning("Brevo API {$context} email failed: " . $response->status() . ' ' . $response->body());

        return false;
    }
}
