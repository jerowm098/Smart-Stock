<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\ForecastingService;
use App\Services\SkuGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class SystemResetController extends Controller
{
    private const VALID_PAGES = [
        'products',
        'categories',
        'suppliers',
        'transactions',
        'order_suggestions',
        'users',
        'backups',
        'audit_logs',
    ];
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

    /**
     * Import the bundled hardware store dataset (269 products, 13 categories,
     * 323 sales transactions / 681 line items) after verifying the admin's password.
     * Protected default admin and cashier accounts always stay intact.
     */
    public function importDataset(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
            'sources' => ['sometimes', 'array', 'min:1'],
            'sources.*' => ['string', Rule::in(['catalog', 'transactions'])],
        ]);

        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The password you entered is incorrect.',
                'errors' => ['password' => ['The password you entered is incorrect.']],
            ], 422);
        }

        $sources = array_values(array_unique($validated['sources'] ?? ['catalog', 'transactions']));
        $importCatalog = in_array('catalog', $sources, true);
        $importTransactions = in_array('transactions', $sources, true);

        $path = database_path('data/store_dataset.json');
        if (! is_file($path)) {
            return response()->json([
                'message' => 'The store dataset file is not available on the server.',
            ], 404);
        }

        $dataset = json_decode((string) file_get_contents($path), true);
        if (! is_array($dataset) || empty($dataset['products'])) {
            return response()->json([
                'message' => 'The store dataset file is invalid.',
            ], 422);
        }

        $now = now();
        $cashierUserId = DB::table('users')
            ->where('role', 'cashier')
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->value('id') ?? $user->id;

        $counts = [
            'categories' => 0,
            'suppliers' => 0,
            'products' => 0,
            'transactions' => 0,
            'line_items' => 0,
        ];

        $existingProductIdsByIndex = [];
        if (! $importCatalog && $importTransactions) {
            $hasDatasetCodeCol = Schema::hasColumn('products', 'dataset_code');
            $byCode = [];
            $byName = [];
            $existingProducts = DB::table('products')
                ->select($hasDatasetCodeCol ? ['id', 'name', 'dataset_code'] : ['id', 'name'])
                ->get();

            foreach ($existingProducts as $ep) {
                if ($hasDatasetCodeCol && ! empty($ep->dataset_code)) {
                    $byCode[strtolower(trim((string) $ep->dataset_code))] = (int) $ep->id;
                }
                $byName[strtolower(trim((string) $ep->name))] = (int) $ep->id;
            }

            foreach ($dataset['products'] as $idx => $p) {
                $codeKey = strtolower(trim((string) ($p['sku'] ?? '')));
                $nameKey = strtolower(trim((string) ($p['name'] ?? '')));
                if ($codeKey !== '' && isset($byCode[$codeKey])) {
                    $existingProductIdsByIndex[$idx] = $byCode[$codeKey];
                } elseif ($nameKey !== '' && isset($byName[$nameKey])) {
                    $existingProductIdsByIndex[$idx] = $byName[$nameKey];
                }
            }

            if (empty($existingProductIdsByIndex)) {
                return response()->json([
                    'message' => 'Please import Latest_Included_Not_Moving_Priced.xlsx first (or select both files) so transactions can link to products.',
                ], 422);
            }
        }

        try {
            DB::transaction(function () use ($dataset, $user, $cashierUserId, $now, $importCatalog, $importTransactions, $existingProductIdsByIndex, &$counts) {
                $tablesToClear = $importCatalog
                    ? [
                        'sale_items',
                        'sales',
                        'stock_ins',
                        'stock_adjustments',
                        'order_suggestions',
                        'alerts',
                        'products',
                        'categories',
                        'suppliers',
                    ]
                    : [
                        'sale_items',
                        'sales',
                        'order_suggestions',
                    ];

                // Clear selected operational/catalog records cleanly while preserving users/backups.
                foreach ($tablesToClear as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }

                $productIdsByIndex = $existingProductIdsByIndex;

                if ($importCatalog) {
                    // 1. Insert default hardware supplier
                    $supData = $dataset['supplier'] ?? [
                        'name' => 'SPRJ Hardware & Paint Supply',
                        'contact_person' => 'Store Supply Desk',
                        'phone' => '0917-555-0199',
                        'email' => 'supply@sprjhardware.ph',
                    ];
                    $supplierId = DB::table('suppliers')->insertGetId([
                        'name' => $supData['name'],
                        'contact_person' => $supData['contact_person'] ?? null,
                        'phone' => $supData['phone'] ?? null,
                        'email' => $supData['email'] ?? null,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $counts['suppliers'] = 1;

                    // 2. Insert categories
                    $categoryIds = [];
                    foreach ($dataset['categories'] ?? [] as $catName) {
                        $cleanCat = trim((string) $catName);
                        if ($cleanCat === '') {
                            continue;
                        }
                        $categoryIds[$cleanCat] = DB::table('categories')->insertGetId([
                            'name' => $cleanCat,
                            'description' => "Hardware store {$cleanCat} items.",
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $counts['categories']++;
                    }

                    // 3. Insert products + initial stock-in rows
                    $productIdsByIndex = [];
                    $stockInRows = [];
                    $hasIsListed = Schema::hasColumn('products', 'is_listed');
                    $hasIsDefect = Schema::hasColumn('products', 'is_defect');
                    $hasCategoryId = Schema::hasColumn('products', 'category_id');
                    $hasDatasetCode = Schema::hasColumn('products', 'dataset_code');
                    $usedSkus = [];

                    foreach ($dataset['products'] as $idx => $p) {
                        $catName = (string) ($p['category'] ?? 'Hardware Supplies');
                        $prodName = (string) $p['name'];
                        $sourceCode = trim((string) ($p['sku'] ?? ''));

                        $baseSku = SkuGenerator::next($prodName);
                        $generatedSku = substr($baseSku, 0, 50);
                        $suffixNum = 2;
                        while (isset($usedSkus[strtolower($generatedSku)])) {
                            $suffixStr = '-' . $suffixNum++;
                            $generatedSku = substr($baseSku, 0, 50 - strlen($suffixStr)) . $suffixStr;
                        }
                        $usedSkus[strtolower($generatedSku)] = true;

                        $row = [
                            'name' => $prodName,
                            'sku' => $generatedSku,
                            'category' => $catName,
                            'price' => (float) ($p['price'] ?? 0),
                            'current_stock' => (int) ($p['current_stock'] ?? 0),
                            'reorder_threshold' => (int) ($p['reorder_threshold'] ?? 5),
                            'receiving_unit' => (string) ($p['receiving_unit'] ?? 'piece'),
                            'is_active' => true,
                            'user_id' => $user->id,
                            'created_at' => $now->copy()->subDays(35),
                            'updated_at' => $now,
                        ];
                        if ($hasDatasetCode && $sourceCode !== '') {
                            $row['dataset_code'] = substr($sourceCode, 0, 50);
                        }
                        if ($hasIsListed) {
                            $row['is_listed'] = true;
                        }
                        if ($hasIsDefect) {
                            $row['is_defect'] = false;
                        }
                        if ($hasCategoryId) {
                            $row['category_id'] = $categoryIds[$catName] ?? null;
                        }

                        $prodId = DB::table('products')->insertGetId($row);
                        $productIdsByIndex[$idx] = $prodId;
                        $counts['products']++;

                        if ((int) ($p['current_stock'] ?? 0) > 0) {
                            $receivedAt = $now->copy()->subDays(34);
                            $stockInRows[] = [
                                'product_id' => $prodId,
                                'supplier_id' => $supplierId,
                                'user_id' => $user->id,
                                'quantity_received' => (int) $p['current_stock'],
                                'unit_of_measure' => (string) ($p['receiving_unit'] ?? 'piece'),
                                'note' => 'Initial hardware store inventory import',
                                'created_at' => $receivedAt,
                                'updated_at' => $receivedAt,
                            ];
                        }
                    }

                    foreach (array_chunk($stockInRows, 100) as $chunk) {
                        DB::table('stock_ins')->insert($chunk);
                    }
                }

                if ($importTransactions) {
                    // 4. Insert sales transactions + sale items (shifted to end today)
                    $hasPaymentMethod = Schema::hasColumn('sales', 'payment_method');
                    $hasChannel = Schema::hasColumn('sales', 'channel');
                    $saleItemRows = [];

                    foreach ($dataset['transactions'] ?? [] as $tIdx => $txn) {
                        $dayOffset = (int) ($txn['day_offset'] ?? 0);
                        $hour = 9 + ($tIdx % 9);
                        $minute = ($tIdx * 7) % 60;
                        $ts = $now->copy()->addDays($dayOffset)->setTime($hour, $minute, 0);
                        if ($ts->greaterThan($now)) {
                            $ts = $now->copy()->subMinutes(($tIdx % 55) + 1);
                        }

                        $total = (float) ($txn['total_amount'] ?? 0);
                        $saleRow = [
                            'user_id' => $cashierUserId,
                            'total_amount' => $total,
                            'payment_amount' => $total,
                            'change_amount' => 0,
                            'created_at' => $ts,
                            'updated_at' => $ts,
                        ];
                        if ($hasChannel) {
                            $saleRow['channel'] = 'cashier';
                        }
                        if ($hasPaymentMethod) {
                            $saleRow['payment_method'] = 'cash';
                        }

                        $saleId = DB::table('sales')->insertGetId($saleRow);
                        $counts['transactions']++;

                        foreach ($txn['items'] ?? [] as $it) {
                            $pIdx = (int) ($it['product_index'] ?? -1);
                            if (! isset($productIdsByIndex[$pIdx])) {
                                continue;
                            }
                            $saleItemRows[] = [
                                'sale_id' => $saleId,
                                'product_id' => $productIdsByIndex[$pIdx],
                                'quantity' => max(1, (int) ($it['quantity'] ?? 1)),
                                'unit_price' => (float) ($it['unit_price'] ?? 0),
                                'line_total' => (float) ($it['subtotal'] ?? 0),
                                'created_at' => $ts,
                                'updated_at' => $ts,
                            ];
                            $counts['line_items']++;
                        }
                    }

                    foreach (array_chunk($saleItemRows, 200) as $chunk) {
                        DB::table('sale_items')->insert($chunk);
                    }
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Could not import the store dataset. No changes were made.',
            ], 422);
        }

        $suggestionsGenerated = 0;
        try {
            $forecastStats = app(ForecastingService::class)->generate();
            $suggestionsGenerated = (int) (($forecastStats['created'] ?? 0) + ($forecastStats['updated'] ?? 0));
        } catch (\Throwable $e) {
            report($e);
        }

        $counts['order_suggestions'] = $suggestionsGenerated;

        return response()->json([
            'message' => "Dataset imported successfully ({$counts['products']} products, {$counts['transactions']} transactions, and {$suggestionsGenerated} order suggestions).",
            'imported' => $counts,
        ], 201);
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
     * Seed sample data across the selected admin pages (Dev Mode overall seeder).
     */
    public function seedAll(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'pages' => ['required', 'array', 'min:1'],
            'pages.*' => ['string', Rule::in(self::VALID_PAGES)],
        ]);

        $selected = array_values(array_unique($validated['pages']));
        $seeded = [];
        $warnings = [];

        // Run in dependency-safe order so categories/suppliers/products exist
        // before transactions, order suggestions, backups, and audit logs.
        $order = [
            'categories',
            'suppliers',
            'products',
            'users',
            'transactions',
            'order_suggestions',
            'backups',
            'audit_logs',
        ];

        foreach ($order as $page) {
            if (! in_array($page, $selected, true)) {
                continue;
            }

            if ($page === 'audit_logs') {
                $seeded['audit_logs'] = $this->seedSampleAuditLogs($user->id);
                continue;
            }

            $response = match ($page) {
                'categories' => app(CategoryController::class)->seed(new Request()),
                'suppliers' => app(SupplierController::class)->seed(new Request()),
                'products' => app(InventoryController::class)->seed(new Request()),
                'users' => app(UserController::class)->seed(new Request()),
                'transactions' => app(DashboardController::class)->seedTransactions(new Request()),
                'order_suggestions' => app(TransactionSuggestionController::class)->seed(new Request()),
                'backups' => app(BackupController::class)->seed(new Request()),
            };

            $payload = $response->getData(true);
            if ($response->getStatusCode() >= 400) {
                $warnings[$page] = $payload['message'] ?? "Could not seed {$page}.";
            } else {
                $seeded[$page] = (int) ($payload['created'] ?? 0);
            }
        }

        if ($seeded === [] && $warnings !== []) {
            return response()->json([
                'message' => implode(' ', array_values($warnings)),
                'warnings' => $warnings,
            ], 422);
        }

        $countPages = count($seeded);
        $message = $countPages === count(self::VALID_PAGES)
            ? 'Sample data added across all selected pages.'
            : "Sample data added for {$countPages} selected " . ($countPages === 1 ? 'page' : 'pages') . '.';

        if ($warnings !== []) {
            $message .= ' Note: ' . implode(' ', array_values($warnings));
        }

        return response()->json([
            'message' => $message,
            'seeded' => $seeded,
            'warnings' => $warnings,
        ], 201);
    }

    private function seedSampleAuditLogs(int $userId): int
    {
        if (! Schema::hasTable('activity_logs')) {
            return 0;
        }

        $now = now();
        $samples = [
            [
                'action' => 'product_created',
                'subject_type' => 'product',
                'subject_name' => 'Claw Hammer 16oz',
                'description' => 'Added new product Claw Hammer 16oz',
                'meta' => ['sku' => 'CLA-HAM-16oz', 'category' => 'Hand Tools', 'stock' => 24],
                'minutes_ago' => 95,
            ],
            [
                'action' => 'stock_received',
                'subject_type' => 'product',
                'subject_name' => 'Portland Cement 40kg',
                'description' => 'Received 45 sack of Portland Cement 40kg',
                'meta' => ['quantity' => 45, 'unit' => 'sack', 'stock_before' => 0, 'stock_after' => 45],
                'minutes_ago' => 78,
            ],
            [
                'action' => 'category_created',
                'subject_type' => 'category',
                'subject_name' => 'Power Tools',
                'description' => 'Added category Power Tools',
                'meta' => ['name' => 'Power Tools'],
                'minutes_ago' => 62,
            ],
            [
                'action' => 'supplier_created',
                'subject_type' => 'supplier',
                'subject_name' => 'Metro Hardware Trading',
                'description' => 'Added supplier Metro Hardware Trading',
                'meta' => ['name' => 'Metro Hardware Trading'],
                'minutes_ago' => 49,
            ],
            [
                'action' => 'stock_adjusted',
                'subject_type' => 'product',
                'subject_name' => 'Latex Paint White 4L',
                'description' => 'Adjusted stock for Latex Paint White 4L (-2)',
                'meta' => ['delta' => -2, 'reason' => 'correction', 'reason_label' => 'Count correction', 'stock_before' => 6, 'stock_after' => 4],
                'minutes_ago' => 33,
            ],
            [
                'action' => 'user_created',
                'subject_type' => 'user',
                'subject_name' => 'Maria Santos',
                'description' => 'Created cashier account for Maria Santos',
                'meta' => ['role' => 'cashier'],
                'minutes_ago' => 19,
            ],
            [
                'action' => 'backup_created',
                'subject_type' => 'backup',
                'subject_name' => 'smart-stock-backup-sample',
                'description' => 'Created database backup snapshot',
                'meta' => ['storage' => 'database'],
                'minutes_ago' => 8,
            ],
        ];

        $created = 0;
        foreach ($samples as $sample) {
            $ts = $now->copy()->subMinutes($sample['minutes_ago']);
            $log = ActivityLog::create([
                'user_id' => $userId,
                'action' => $sample['action'],
                'subject_type' => $sample['subject_type'],
                'subject_name' => $sample['subject_name'],
                'description' => $sample['description'],
                'meta' => $sample['meta'],
            ]);
            ActivityLog::where('id', $log->id)->update([
                'created_at' => $ts,
                'updated_at' => $ts,
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * Clear all or selected operational, catalog, audit, backup, and other-user data
     * across the system after verifying the signed-in admin's password.
     * The currently signed-in admin and default cashier accounts are always preserved.
     */
    public function clearAll(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
            'pages' => ['nullable', 'array', 'min:1'],
            'pages.*' => ['string', Rule::in(self::VALID_PAGES)],
        ]);

        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The password you entered is incorrect.',
                'errors' => [
                    'password' => ['The password you entered is incorrect.'],
                ],
            ], 422);
        }

        $selected = isset($validated['pages'])
            ? array_values(array_unique($validated['pages']))
            : self::VALID_PAGES;
        $has = fn (string $page): bool => in_array($page, $selected, true);

        $cleared = [];

        DB::transaction(function () use ($has, $user, &$cleared) {
            if ($has('transactions')) {
                if (Schema::hasTable('sale_items')) {
                    $cleared['sale_items'] = DB::table('sale_items')->delete();
                }
                if (Schema::hasTable('sales')) {
                    $cleared['sales'] = DB::table('sales')->delete();
                }
            }

            if ($has('order_suggestions') && Schema::hasTable('order_suggestions')) {
                $cleared['order_suggestions'] = DB::table('order_suggestions')->delete();
            }

            if ($has('products')) {
                // Remove dependent rows before deleting products so FK constraints stay satisfied.
                if (! $has('transactions') && Schema::hasTable('sale_items')) {
                    $cleared['sale_items'] = DB::table('sale_items')->delete();
                }
                if (! $has('order_suggestions') && Schema::hasTable('order_suggestions')) {
                    $cleared['order_suggestions'] = DB::table('order_suggestions')->delete();
                }
                foreach (['stock_ins', 'stock_adjustments', 'alerts', 'products'] as $table) {
                    if (Schema::hasTable($table)) {
                        $cleared[$table] = DB::table($table)->delete();
                    }
                }
            }

            if ($has('categories') && Schema::hasTable('categories')) {
                if (! $has('products') && Schema::hasTable('products') && Schema::hasColumn('products', 'category_id')) {
                    DB::table('products')->whereNotNull('category_id')->update(['category_id' => null]);
                }
                $cleared['categories'] = DB::table('categories')->delete();
            }

            if ($has('suppliers') && Schema::hasTable('suppliers')) {
                if (! $has('products') && Schema::hasTable('stock_ins') && Schema::hasColumn('stock_ins', 'supplier_id')) {
                    DB::table('stock_ins')->whereNotNull('supplier_id')->update(['supplier_id' => null]);
                }
                if (! $has('order_suggestions') && Schema::hasTable('order_suggestions') && Schema::hasColumn('order_suggestions', 'supplier_id')) {
                    DB::table('order_suggestions')->whereNotNull('supplier_id')->update(['supplier_id' => null]);
                }
                $cleared['suppliers'] = DB::table('suppliers')->delete();
            }

            if ($has('audit_logs') && Schema::hasTable('activity_logs')) {
                $cleared['activity_logs'] = DB::table('activity_logs')->delete();
            }

            if ($has('backups') && Schema::hasTable('backups')) {
                $cleared['backups'] = DB::table('backups')->delete();
            }

            if ($has('users') && Schema::hasTable('users')) {
                $query = DB::table('users')
                    ->where('id', '!=', $user->id)
                    ->where('is_default', false);

                // Preserve any user still referenced by remaining sales (ON DELETE RESTRICT).
                if (! $has('transactions') && Schema::hasTable('sales')) {
                    $protectedSaleUserIds = DB::table('sales')
                        ->whereNotNull('user_id')
                        ->distinct()
                        ->pluck('user_id')
                        ->all();
                    if ($protectedSaleUserIds !== []) {
                        $query->whereNotIn('id', $protectedSaleUserIds);
                    }
                }

                $cleared['users'] = $query->delete();
            }
        });

        // Clean up backup files on disk only when backups were selected
        // (BackupController stores local copies in storage/app/private/backups;
        // also sweep legacy storage/app/backups if present).
        $deletedBackupFiles = 0;
        if ($has('backups')) {
            foreach ([storage_path('app/private/backups'), storage_path('app/backups')] as $backupDir) {
                if (is_dir($backupDir)) {
                    foreach (glob($backupDir . DIRECTORY_SEPARATOR . 'smart-stock-backup-*') ?: [] as $path) {
                        if (@unlink($path)) {
                            $deletedBackupFiles++;
                        }
                    }
                }
            }
        }

        $totalCleared = array_sum($cleared) + $deletedBackupFiles;
        $isAll = count($selected) === count(self::VALID_PAGES);

        if ($totalCleared === 0) {
            return response()->json([
                'message' => $isAll
                    ? 'There is no data to clear. All selected pages are already empty.'
                    : 'There is no data to clear on the selected pages.',
                'cleared' => $cleared,
                'total_cleared' => 0,
                'nothing_to_clear' => true,
            ]);
        }

        return response()->json([
            'message' => $isAll
                ? 'All system data has been cleared. Your default admin and cashier accounts were kept intact.'
                : 'Selected system data has been cleared. Your default admin and cashier accounts were kept intact.',
            'cleared' => $cleared,
            'total_cleared' => $totalCleared,
            'nothing_to_clear' => false,
        ]);
    }
}
