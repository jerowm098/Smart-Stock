<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Xendit Test Mode / Sandbox integration for Smart-Stock POS GCash QR checkout.
 *
 * Uses Xendit's v2 Invoices REST API with Basic Auth (XENDIT_SECRET_KEY) and
 * restricts payment_methods to ["GCASH"] in PHP. Scanning the returned
 * invoice_url as a QR code opens Xendit's official GCash Test Payment screen
 * where no real money is deducted.
 */
class XenditGcashService
{
    private const BASE_URL = 'https://api.xendit.co/v2/invoices';

    public static function isConfigured(): bool
    {
        return filled(config('services.xendit.secret_key'));
    }

    public static function isSandbox(): bool
    {
        $key = (string) config('services.xendit.secret_key', '');

        return str_starts_with($key, 'xnd_development_');
    }

    /**
     * Create a GCash-only Xendit Invoice for the POS cart.
     *
     * @param  array<int, array{name: string, quantity: int, price: float}>  $items
     * @return array{id: string, external_id: string, invoice_url: string, status: string, expiry_date: ?string}
     */
    public static function createInvoice(
        string $externalId,
        float $amount,
        array $items,
        string $description,
        ?string $successRedirectUrl = null,
        ?string $failureRedirectUrl = null
    ): array {
        $secretKey = (string) config('services.xendit.secret_key');
        if ($secretKey === '') {
            throw new RuntimeException('Xendit GCash is not configured. Please set XENDIT_SECRET_KEY.');
        }

        $payload = [
            'external_id' => $externalId,
            'amount' => round($amount, 2),
            'currency' => 'PHP',
            'description' => $description,
            'invoice_duration' => 900, // 15 minutes
            'payment_methods' => ['GCASH'],
            'items' => array_map(fn (array $item) => [
                'name' => mb_substr((string) $item['name'], 0, 200),
                'quantity' => (int) $item['quantity'],
                'price' => round((float) $item['price'], 2),
            ], $items),
        ];

        if (filled($successRedirectUrl)) {
            $payload['success_redirect_url'] = $successRedirectUrl;
        }
        if (filled($failureRedirectUrl)) {
            $payload['failure_redirect_url'] = $failureRedirectUrl;
        }

        $response = Http::withBasicAuth($secretKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post(self::BASE_URL, $payload);

        if (! $response->successful()) {
            Log::warning('Xendit createInvoice failed: ' . $response->status() . ' ' . $response->body());
            throw new RuntimeException(
                'Unable to create GCash payment session (' . $response->status() . '). Please try again.'
            );
        }

        $data = $response->json();

        return [
            'id' => (string) ($data['id'] ?? ''),
            'external_id' => (string) ($data['external_id'] ?? $externalId),
            'invoice_url' => (string) ($data['invoice_url'] ?? ''),
            'status' => strtoupper((string) ($data['status'] ?? 'PENDING')),
            'expiry_date' => $data['expiry_date'] ?? null,
        ];
    }

    /**
     * Fetch the live status of a Xendit Invoice.
     *
     * @return array{id: string, external_id: string, status: string, paid_amount: float, payment_channel: ?string}
     */
    public static function getInvoice(string $invoiceId): array
    {
        $secretKey = (string) config('services.xendit.secret_key');
        if ($secretKey === '') {
            throw new RuntimeException('Xendit GCash is not configured.');
        }

        $response = Http::withBasicAuth($secretKey, '')
            ->acceptJson()
            ->timeout(15)
            ->get(self::BASE_URL . '/' . urlencode($invoiceId));

        if (! $response->successful()) {
            Log::warning('Xendit getInvoice failed: ' . $response->status() . ' ' . $response->body());
            throw new RuntimeException('Unable to check GCash payment status right now.');
        }

        $data = $response->json();

        return [
            'id' => (string) ($data['id'] ?? $invoiceId),
            'external_id' => (string) ($data['external_id'] ?? ''),
            'status' => strtoupper((string) ($data['status'] ?? 'PENDING')),
            'paid_amount' => (float) ($data['paid_amount'] ?? $data['amount'] ?? 0),
            'payment_channel' => $data['payment_channel'] ?? 'GCASH',
        ];
    }
}
