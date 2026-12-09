<?php

namespace App\Services;

use App\Models\ActivityLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

/**
 * Configurable auto-delete (retention) policy for Audit Logs.
 *
 * Persisted in storage/app/private/audit-retention.json (mirroring
 * BackupScheduleService) so admins can configure either:
 *   - mode = 'days': auto-delete audit logs older than N days
 *   - mode = 'date': auto-delete audit logs created on/before a set date
 */
class AuditRetentionService
{
    public static function path(): string
    {
        return storage_path('app/private/audit-retention.json');
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'mode' => 'days', // 'days' | 'date'
            'retention_days' => 90,
            'delete_before_date' => null,
            'last_run_at' => null,
            'last_deleted_count' => 0,
        ];
    }

    public static function get(): array
    {
        $path = self::path();
        $defaults = self::defaults();

        if (! is_file($path)) {
            return $defaults;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        return self::normalize(array_merge($defaults, $decoded));
    }

    public static function save(array $input): array
    {
        $current = self::get();
        $next = self::normalize(array_merge($current, $input));

        $dir = dirname(self::path());
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(
            self::path(),
            json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        return $next;
    }

    public static function cutoff(?array $cfg = null, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        $cfg ??= self::get();
        $manilaNow = ($now ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila');

        if (($cfg['mode'] ?? 'days') === 'date') {
            $rawDate = trim((string) ($cfg['delete_before_date'] ?? ''));
            if ($rawDate === '') {
                return null;
            }
            try {
                return CarbonImmutable::createFromFormat('Y-m-d', $rawDate, 'Asia/Manila')
                    ->endOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        $days = max(1, min(3650, (int) ($cfg['retention_days'] ?? 90)));

        return $manilaNow->subDays($days)->startOfDay();
    }

    public static function pendingCount(?array $cfg = null): int
    {
        if (! Schema::hasTable('activity_logs')) {
            return 0;
        }

        $cfg ??= self::get();
        $cutoff = self::cutoff($cfg);
        if (! $cutoff) {
            return 0;
        }

        $operator = ($cfg['mode'] ?? 'days') === 'date' ? '<=' : '<';

        return ActivityLog::where('created_at', $operator, $cutoff->utc())->count();
    }

    public static function pruneNow(): array
    {
        if (! Schema::hasTable('activity_logs')) {
            return ['deleted' => 0, 'cutoff' => null];
        }

        $cfg = self::get();
        $cutoff = self::cutoff($cfg);
        if (! $cutoff) {
            return ['deleted' => 0, 'cutoff' => null];
        }

        $operator = ($cfg['mode'] ?? 'days') === 'date' ? '<=' : '<';
        $deleted = ActivityLog::where('created_at', $operator, $cutoff->utc())->delete();

        self::save([
            'last_run_at' => CarbonImmutable::now('Asia/Manila')->toIso8601String(),
            'last_deleted_count' => $deleted,
        ]);

        return [
            'deleted' => $deleted,
            'cutoff' => $cutoff->toIso8601String(),
        ];
    }

    public static function pruneIfDue(?CarbonImmutable $now = null): ?array
    {
        $cfg = self::get();
        if (! $cfg['enabled']) {
            return null;
        }

        $manilaNow = ($now ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila');

        if (! empty($cfg['last_run_at'])) {
            try {
                $last = CarbonImmutable::parse($cfg['last_run_at'])->setTimezone('Asia/Manila');
                if ($last->isSameDay($manilaNow)) {
                    return null;
                }
            } catch (\Throwable) {
                // Continue and run prune
            }
        }

        return self::pruneNow();
    }

    private static function normalize(array $raw): array
    {
        $mode = in_array($raw['mode'] ?? 'days', ['days', 'date'], true)
            ? $raw['mode']
            : 'days';

        $days = max(1, min(3650, (int) ($raw['retention_days'] ?? 90)));

        $date = trim((string) ($raw['delete_before_date'] ?? ''));
        if ($date !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = '';
        }

        return [
            'enabled' => (bool) ($raw['enabled'] ?? false),
            'mode' => $mode,
            'retention_days' => $days,
            'delete_before_date' => $date !== '' ? $date : null,
            'last_run_at' => $raw['last_run_at'] ?? null,
            'last_deleted_count' => max(0, (int) ($raw['last_deleted_count'] ?? 0)),
        ];
    }
}
