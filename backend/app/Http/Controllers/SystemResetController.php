<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SystemResetController extends Controller
{
    /**
     * Verify the signed-in admin's password before Dev Mode is switched ON
     * in Settings (Dev Mode reveals the "Add sample data" kebab options).
     */
    public function verifyDevMode(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The password you entered is incorrect.',
                'errors' => [
                    'password' => ['The password you entered is incorrect.'],
                ],
            ], 422);
        }

        return response()->json(['message' => 'Dev mode enabled.']);
    }

    /**
     * Restore the system from an uploaded backup file (the JSON downloaded from
     * the Backups page). Admin password confirmed. The signed-in admin account
     * is always preserved; all other restorable data is replaced by the backup.
     */
    public function restoreBackup(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
            'backup' => ['required', 'file', 'max:51200'],
        ]);

        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The password you entered is incorrect.',
                'errors' => ['password' => ['The password you entered is incorrect.']],
            ], 422);
        }

        $dump = json_decode((string) file_get_contents($request->file('backup')->getRealPath()), true);
        if (! is_array($dump) || ! isset($dump['tables']) || ! is_array($dump['tables'])
            || ! array_key_exists('products', $dump['tables'])) {
            return response()->json([
                'message' => 'This is not a valid Smart-Stock backup file.',
                'errors' => ['backup' => ['This is not a valid Smart-Stock backup file.']],
            ], 422);
        }

        $deleteOrder = [
            'sale_items', 'sales', 'stock_ins', 'stock_adjustments',
            'order_suggestions', 'alerts', 'products', 'suppliers',
        ];
        $insertOrder = [
            'suppliers', 'products', 'sales', 'sale_items',
            'stock_ins', 'stock_adjustments', 'alerts',
        ];

        $restored = [];

        try {
            DB::transaction(function () use ($dump, $user, $deleteOrder, $insertOrder, &$restored) {
                foreach ($deleteOrder as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }
                DB::table('users')
                    ->where('id', '!=', $user->id)
                    ->where('is_default', false)
                    ->delete();

                $preservedUsers = DB::table('users')->get(['id', 'username', 'email']);
                $preservedIds = $preservedUsers->pluck('id')->map(fn ($v) => (int) $v)->all();
                $preservedUsernames = $preservedUsers->pluck('username')->map(fn ($v) => strtolower((string) $v))->all();
                $preservedEmails = $preservedUsers->pluck('email')->map(fn ($v) => strtolower((string) $v))->all();

                $tables = $dump['tables'];
                $categoryIds = Schema::hasTable('categories')
                    ? DB::table('categories')->pluck('id')->all()
                    : [];

                // Users first (except the signed-in admin, default accounts, and any clashing identity).
                $userRows = array_values(array_filter(
                    $tables['users'] ?? [],
                    fn ($row) => is_array($row)
                        && ! in_array((int) ($row['id'] ?? 0), $preservedIds, true)
                        && ! in_array(strtolower((string) ($row['username'] ?? '')), $preservedUsernames, true)
                        && ! in_array(strtolower((string) ($row['email'] ?? '')), $preservedEmails, true)
                ));
                $restored['users'] = $this->insertRows('users', $userRows);

                foreach ($insertOrder as $table) {
                    if (! Schema::hasTable($table)) {
                        continue;
                    }
                    $rows = $tables[$table] ?? [];
                    if ($table === 'products') {
                        foreach ($rows as &$row) {
                            if (isset($row['category_id']) && ! in_array($row['category_id'], $categoryIds)) {
                                $row['category_id'] = null;
                            }
                        }
                        unset($row);
                    }
                    $restored[$table] = $this->insertRows($table, $rows);
                }

                if (DB::connection()->getDriverName() === 'pgsql') {
                    foreach (array_merge(['users'], $insertOrder) as $table) {
                        if (Schema::hasTable($table) && Schema::hasColumn($table, 'id')) {
                            DB::statement(
                                "SELECT setval(pg_get_serial_sequence('{$table}', 'id'), "
                                . "COALESCE((SELECT MAX(id) FROM {$table}), 1), "
                                . "(SELECT MAX(id) FROM {$table}) IS NOT NULL)"
                            );
                        }
                    }
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'The backup could not be restored. No changes were made.',
                'errors' => ['backup' => ['The backup could not be restored. No changes were made.']],
            ], 422);
        }

        return response()->json([
            'message' => 'Backup restored successfully. Your admin account was kept intact.',
            'restored' => $restored,
        ]);
    }

    private function insertRows(string $table, array $rows): int
    {
        $columns = Schema::getColumnListing($table);
        $count = 0;

        foreach (array_chunk($rows, 200) as $chunk) {
            foreach ($chunk as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $clean = [];
                foreach ($row as $key => $value) {
                    if (in_array($key, $columns, true)) {
                        $clean[$key] = is_array($value) ? json_encode($value) : $value;
                    }
                }
                if ($clean !== []) {
                    DB::table($table)->insert($clean);
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Clear all operational, catalog, audit, backup, and other-user data
     * across the system after verifying the signed-in admin's password.
     * The currently signed-in admin account is always preserved.
     */
    public function clearAll(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The password you entered is incorrect.',
                'errors' => [
                    'password' => ['The password you entered is incorrect.'],
                ],
            ], 422);
        }

        $tablesInDeleteOrder = [
            'sale_items',
            'sales',
            'stock_ins',
            'stock_adjustments',
            'order_suggestions',
            'alerts',
            'products',
            'categories',
            'suppliers',
            'activity_logs',
            'backups',
        ];

        $cleared = [];

        DB::transaction(function () use ($tablesInDeleteOrder, $user, &$cleared) {
            foreach ($tablesInDeleteOrder as $table) {
                if (Schema::hasTable($table)) {
                    $cleared[$table] = DB::table($table)->delete();
                }
            }

            if (Schema::hasTable('users')) {
                $cleared['users'] = DB::table('users')
                    ->where('id', '!=', $user->id)
                    ->where('is_default', false)
                    ->delete();
            }
        });

        // Clean up backup files on disk as well
        $backupDir = storage_path('app/backups');
        if (is_dir($backupDir)) {
            foreach (glob($backupDir . DIRECTORY_SEPARATOR . 'smart-stock-backup-*') ?: [] as $path) {
                @unlink($path);
            }
        }

        return response()->json([
            'message' => 'All system data has been cleared. Your default admin and cashier accounts were kept intact.',
            'cleared' => $cleared,
        ]);
    }
}
