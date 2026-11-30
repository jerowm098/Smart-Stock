<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * SS-120 / D3 — Password-reset link delivered through Brevo SMTP.
 *
 * The raw token lives only in the emailed link. The database keeps a SHA-256
 * hash, 30-minute expiry, and the token is cleared after a successful reset.
 */
class PasswordResetMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public string $recipientName;
    public string $resetUrl;
    public int $minutes;
    public string $htmlBody;
    public string $textBody;
    public string $fromEmail;
    public string $fromName;

    public function __construct(
        string $toName,
        string $resetUrl,
        int $minutes,
        string $fromEmail,
        string $fromName
    ) {
        $this->recipientName = $toName;
        $this->resetUrl = $resetUrl;
        $this->minutes = $minutes;
        $this->fromEmail = $fromEmail;
        $this->fromName = $fromName;

        $safeName = e($toName);
        $safeUrl = e($resetUrl);
        $safeMinutes = (int) $minutes;

        $this->htmlBody = '<div style="font-family:Arial,sans-serif;max-width:600px">'
            . '<h2>Smart-Stock password reset</h2>'
            . "<p>Hello {$safeName},</p>"
            . '<p>A password reset was requested for your account. This link expires in '
            . $safeMinutes . ' minutes:</p>'
            . '<p><a href="' . $safeUrl . '" style="background:#1F3864;color:#fff;padding:10px 16px;'
            . 'text-decoration:none;border-radius:4px;display:inline-block">Reset my password</a></p>'
            . '<p style="font-size:12px;color:#555;word-break:break-all">Or copy and paste this link into your browser:<br>'
            . $safeUrl . '</p>'
            . '<p>If you did not request this, you can ignore this email.</p>'
            . '</div>';

        $this->textBody = "Smart-Stock password reset\n\n"
            . "Hello {$toName},\n\n"
            . "A password reset was requested for your account. This link expires in {$safeMinutes} minutes:\n"
            . "{$resetUrl}\n\n"
            . "If you did not request this, you can ignore this email.\n";
    }

    public function build(): self
    {
        return $this
            ->from($this->fromEmail, $this->fromName)
            ->subject('Smart-Stock password reset link')
            ->html($this->htmlBody)
            ->withSymfonyMessage(function ($message): void {
                $message->text($this->textBody);
            });
    }
}
