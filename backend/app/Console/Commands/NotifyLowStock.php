<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\BrevoMailer;
use Illuminate\Console\Command;

class NotifyLowStock extends Command
{
    protected $signature = 'inventory:notify-low-stock';

    protected $description = 'Send a daily low-stock and out-of-stock digest email to valid Store Admins via Brevo';

    public function handle(): int
    {
        $products = Product::query()
            ->where('is_active', true)
            ->where('is_defect', false)
            ->whereColumn('current_stock', '<=', 'reorder_threshold')
            ->orderBy('current_stock')
            ->get(['name', 'sku', 'current_stock', 'reorder_threshold']);

        if ($products->isEmpty()) {
            $this->info('No low-stock or out-of-stock items found.');

            return self::SUCCESS;
        }

        $items = $products->map(fn (Product $p): array => [
            'name' => $p->name,
            'sku' => (string) ($p->sku ?? '—'),
            'current_stock' => (int) $p->current_stock,
            'reorder_threshold' => (int) $p->reorder_threshold,
            'severity' => (int) $p->current_stock <= 0 ? 'critical' : 'low',
        ])->all();

        $result = BrevoMailer::sendLowStockAlert($items, true);

        $this->info(sprintf(
            'Low-stock digest processed (%d items): sent=%d, skipped=%d%s',
            count($items),
            $result['sent_count'],
            $result['skipped_count'],
            $result['notice'] ? " ({$result['notice']})" : ''
        ));

        return self::SUCCESS;
    }
}
