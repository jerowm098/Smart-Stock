<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Welcome / account-created email delivered through Brevo when an Admin
 * creates a new user account from the Users page.
 *
 * For security, the raw password is never included in the email.
 */
class AccountCreatedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public string $recipientName;
    public string $username;
    public string $roleLabel;
    public string $loginUrl;
    public string $htmlBody;
    public string $textBody;
    public string $fromEmail;
    public string $fromName;

    public function __construct(
        string $toName,
        string $username,
        string $role,
        string $loginUrl,
        string $fromEmail,
        string $fromName
    ) {
        $this->recipientName = $toName;
        $this->username = $username;
        $this->roleLabel = ucfirst($role);
        $this->loginUrl = $loginUrl;
        $this->fromEmail = $fromEmail;
        $this->fromName = $fromName;

        $safeName = e($toName);
        $safeUsername = e($username);
        $safeRole = e($this->roleLabel);
        $safeUrl = e($loginUrl);

        $this->htmlBody = '<div style="font-family:Arial,sans-serif;max-width:600px">'
            . '<h2>Welcome to Smart-Stock</h2>'
            . "<p>Hello {$safeName},</p>"
            . '<p>An administrator has created a Smart-Stock account for you:</p>'
            . '<ul>'
            . "<li><strong>Username:</strong> {$safeUsername}</li>"
            . "<li><strong>Role:</strong> {$safeRole}</li>"
            . '</ul>'
            . '<p>You can sign in using the link below (ask your administrator for your initial password, or use Forgot Password if needed):</p>'
            . '<p><a href="' . $safeUrl . '" style="background:#1F3864;color:#fff;padding:10px 16px;'
            . 'text-decoration:none;border-radius:4px;display:inline-block">Sign in to Smart-Stock</a></p>'
            . '<p style="font-size:12px;color:#555;word-break:break-all">Or copy and paste this link into your browser:<br>'
            . $safeUrl . '</p>'
            . '</div>';

        $this->textBody = "Welcome to Smart-Stock\n\n"
            . "Hello {$toName},\n\n"
            . "An administrator has created a Smart-Stock account for you:\n"
            . "- Username: {$username}\n"
            . "- Role: {$this->roleLabel}\n\n"
            . "Sign in here: {$loginUrl}\n"
            . "(Ask your administrator for your initial password, or use Forgot Password if needed.)\n";
    }

    public function build(): self
    {
        return $this
            ->from($this->fromEmail, $this->fromName)
            ->subject('Your Smart-Stock account is ready')
            ->html($this->htmlBody)
            ->withSymfonyMessage(function ($message): void {
                $message->text($this->textBody);
            });
    }
}
