<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Operational oversight email sent when a Cash or GCash sale is refunded.
 */
class TransactionRefundMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public string $mailSubject;
    public string $htmlBody;
    public string $textBody;
    public string $fromEmail;
    public string $fromName;

    /**
     * @param  array<int, array{name:string, quantity:int, unit_price:float, line_total:float}>  $items
     */
    public function __construct(
        string $toName,
        string $receiptNo,
        string $paymentMethod,
        float $totalAmount,
        string $refundedBy,
        string $cashierName,
        ?string $reason,
        array $items,
        string $transactionsUrl,
        string $fromEmail,
        string $fromName
    ) {
        $this->fromEmail = $fromEmail;
        $this->fromName = $fromName;
        $methodLabel = strtolower($paymentMethod) === 'gcash' ? 'GCash' : 'Cash';
        $this->mailSubject = "Smart-Stock Refund Notice: {$receiptNo} ({$methodLabel})";

        $safeName = e($toName);
        $safeReceipt = e($receiptNo);
        $safeUrl = e($transactionsUrl);
        $formattedTotal = 'PHP ' . number_format($totalAmount, 2);
        $sentAt = now()->format('M d, Y g:i A');

        $itemsHtml = '';
        $itemsText = '';
        foreach ($items as $item) {
            $itemsHtml .= '<li>' . e($item['name']) . ' &times; ' . (int) $item['quantity']
                . ' @ PHP ' . number_format((float) $item['unit_price'], 2)
                . ' = <strong>PHP ' . number_format((float) $item['line_total'], 2) . '</strong></li>';
            $itemsText .= sprintf(
                "- %s x %d @ PHP %.2f = PHP %.2f\n",
                $item['name'],
                (int) $item['quantity'],
                (float) $item['unit_price'],
                (float) $item['line_total']
            );
        }

        $gcashNoticeHtml = strtolower($paymentMethod) === 'gcash'
            ? '<p style="background:#eff6ff;color:#1e40af;padding:10px 12px;border-radius:6px;font-size:13px">'
                . '<strong>GCash Reminder:</strong> Smart-Stock has restored inventory stock and marked this sale refunded, but the GCash/Xendit payment must still be refunded manually in your GCash or Xendit dashboard.'
                . '</p>'
            : '';
        $gcashNoticeText = strtolower($paymentMethod) === 'gcash'
            ? "\nGCash Reminder: Inventory has been restored in Smart-Stock, but the GCash/Xendit payment must still be refunded manually in your GCash or Xendit dashboard.\n"
            : '';

        $reasonHtml = filled($reason) ? '<li><strong>Reason / Note:</strong> ' . e((string) $reason) . '</li>' : '';
        $reasonText = filled($reason) ? "- Reason / Note: {$reason}\n" : '';

        $this->htmlBody = '<div style="font-family:Arial,sans-serif;max-width:600px">'
            . '<h2>Transaction Refund Notification</h2>'
            . "<p>Hello {$safeName},</p>"
            . "<p>Sale receipt <strong>{$safeReceipt}</strong> has been refunded and its items have been returned to inventory.</p>"
            . '<ul>'
            . "<li><strong>Receipt:</strong> {$safeReceipt}</li>"
            . "<li><strong>Payment Method:</strong> {$methodLabel}</li>"
            . "<li><strong>Refunded Total:</strong> {$formattedTotal}</li>"
            . '<li><strong>Original Cashier:</strong> ' . e($cashierName) . '</li>'
            . '<li><strong>Refunded By:</strong> ' . e($refundedBy) . '</li>'
            . $reasonHtml
            . '<li><strong>Time:</strong> ' . e($sentAt) . '</li>'
            . '</ul>'
            . '<p><strong>Returned Items:</strong></p>'
            . "<ul>{$itemsHtml}</ul>"
            . $gcashNoticeHtml
            . '<p><a href="' . $safeUrl . '" style="background:#1F3864;color:#fff;padding:10px 16px;text-decoration:none;border-radius:4px;display:inline-block">View Transactions</a></p>'
            . '<p style="font-size:11px;color:#94a3b8;margin-top:16px">Smart-Stock refund notice &middot; ' . e($sentAt) . '</p>'
            . '</div>';

        $this->textBody = "Transaction Refund Notification\n\n"
            . "Hello {$toName},\n\n"
            . "Sale receipt {$receiptNo} has been refunded and its items have been returned to inventory.\n"
            . "- Receipt: {$receiptNo}\n"
            . "- Payment Method: {$methodLabel}\n"
            . "- Refunded Total: {$formattedTotal}\n"
            . "- Original Cashier: {$cashierName}\n"
            . "- Refunded By: {$refundedBy}\n"
            . $reasonText
            . "- Time: {$sentAt}\n\n"
            . "Returned Items:\n{$itemsText}"
            . $gcashNoticeText . "\n"
            . "View Transactions: {$transactionsUrl}\n";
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
