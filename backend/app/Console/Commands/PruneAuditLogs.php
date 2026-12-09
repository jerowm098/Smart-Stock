<?php

namespace App\Console\Commands;

use App\Services\AuditRetentionService;
use Illuminate\Console\Command;

class PruneAuditLogs extends Command
{
    protected $signature = 'audit:prune {--force : Run even if auto-delete is disabled}';

    protected $description = 'Auto-delete audit logs older than the configured retention date or days';

    public function handle(): int
    {
        $cfg = AuditRetentionService::get();
        if (! $cfg['enabled'] && ! $this->option('force')) {
            $this->info('Audit log auto-delete is disabled.');
            return self::SUCCESS;
        }

        $result = AuditRetentionService::pruneNow();
        $this->info("Pruned {$result['deleted']} audit log(s).");

        return self::SUCCESS;
    }
}
