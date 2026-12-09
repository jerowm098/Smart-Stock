<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Transactional 6-digit verification code email for self-service account
 * email changes and password changes.
 */
class AccountVerificationCodeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public string $recipientName;
    public string $code;
    public string $purpose;
    public int $minutes;
    public string $htmlBody;
    public string $textBody;
    public string $fromEmail;
    public string $fromName;
    public string $mailSubject;

    public function __construct(
        string $toName,
        string $code,
        string $purpose,
        int $minutes,
        string $fromEmail,
        string $fromName
    ) {
        $this->recipientName = $toName;
        $this->code = $code;
        $this->purpose = $purpose;
        $this->minutes = $minutes;
        $this->fromEmail = $fromEmail;
        $this->fromName = $fromName;

        $actionLabel = $purpose === 'email_change'
            ? 'verify your new email address'
            : 'change your account password';

        $this->mailSubject = $purpose === 'email_change'
            ? 'Smart-Stock email change verification code'
            : 'Smart-Stock password change verification code';

        $safeName = e($toName);
        $safeCode = e($code);
        $safeMinutes = (int) $minutes;

        $this->htmlBody = '<div style="font-family:Arial,sans-serif;max-width:600px">'
            . '<h2>Smart-Stock verification code</h2>'
            . "<p>Hello {$safeName},</p>"
            . "<p>Use the verification code below to {$actionLabel}. This code expires in {$safeMinutes} minutes:</p>"
            . '<p style="font-size:28px;font-weight:700;letter-spacing:6px;background:#f1f5f9;color:#1F3864;'
            . 'padding:14px 20px;border-radius:8px;display:inline-block;margin:8px 0">' . $safeCode . '</p>'
            . '<p>If you did not request this, you can safely ignore this email.</p>'
            . '</div>';

        $this->textBody = "Smart-Stock verification code\n\n"
            . "Hello {$toName},\n\n"
            . "Use this verification code to {$actionLabel} (expires in {$safeMinutes} minutes):\n"
            . "{$code}\n\n"
            . "If you did not request this, you can safely ignore this email.\n";
    }

    public function build(): self
    {
        return $this
            ->from($this->fromEmail, $this->fromName)
            ->subject($this->mailSubject)
            ->html($this->htmlBody)
            ->withSymfonyMessage(function ($message): void {
                $message->text($this->textBody);
            });
    }
}
