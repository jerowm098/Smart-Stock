<?php

namespace App\Services;

use App\Models\OrderSuggestion;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * BRD (Demand Forecasting & Order Suggestions) — hybrid forecasting engine.
 *
 * Supports two modes:
 *  1. Standard Velocity Formula (default when called with no options, e.g. nightly job):
 *       Daily Velocity           = Total Units Sold / window_days
 *       Reorder Point (Threshold)= Daily Velocity * safety_days
 *       Suggested Order Quantity = (Daily Velocity * cover_days) - Current Stock
 *       If Current Stock <= Reorder Point -> Add to Suggestions List
 *
 *  2. AI Demand & Trend Forecast (mode='ai', triggered from the Run Forecast setup modal):
 *       Computes real half-over-half sales velocity trends from PostgreSQL/MySQL,
 *       consults Google Gemini (primary) or Ollama Cloud (fallback) with the chosen
 *       forecast horizon (e.g. next 30 days / 1 month) and seasonal context, and
 *       applies clamped demand multipliers (0.85x..1.80x) to flag higher-demand
 *       products proactively with human-readable AI insights.
 *       Falls back deterministically if AI providers are offline.
 */
class ForecastingService
{
    /** BRD default: velocity and target supply are both measured over 30 days. */
    public const WINDOW_DAYS = 30;

    /** BRD default: reorder point is 7 days of demand. */
    public const SAFETY_DAYS = 7;

    /** BRD default: suggested order restores the item to a 30-day supply. */
    public const COVER_DAYS = 30;

    /**
     * BRD fallback: items with fewer than 7 days of sales history skip the
     * forecast and fall back to this static threshold.
     */
    public const STATIC_FALLBACK_THRESHOLD = 10;

    /** An item needs at least this many days of recorded sales to be forecast. */
    public const MIN_HISTORY_DAYS = 7;

    private const SEASON_LABELS = [
        'normal' => 'Normal season',
        'rainy' => 'Rainy / Typhoon season',
        'summer_construction' => 'Summer / Construction peak',
        'holiday_rush' => 'Holiday / Project rush',
    ];

    /**
     * Compute suggestions and persist them.
     *
     * Rows the Admin already actioned (ordered / dismissed) are preserved so
     * their decisions survive re-computation, per the BRD's
     * "Suggestion Record Lifecycle" state model. Only `active` rows are refreshed.
     *
     * @param  array{
     *     mode?: string,
     *     window_days?: int,
     *     cover_days?: int,
     *     safety_days?: int,
     *     category?: ?string,
     *     season?: string,
     *     context_note?: ?string
     * }  $options
     * @return array<string, mixed>
     */
    public function generate(array $options = []): array
    {
        $mode = ($options['mode'] ?? 'velocity') === 'ai' ? 'ai' : 'velocity';
        $windowDays = max(7, min(90, (int) ($options['window_days'] ?? self::WINDOW_DAYS)));
        $coverDays = max(7, min(90, (int) ($options['cover_days'] ?? self::COVER_DAYS)));
        $safetyDays = max(1, min(30, (int) ($options['safety_days'] ?? self::SAFETY_DAYS)));
        $category = isset($options['category']) && trim((string) $options['category']) !== ''
            ? trim((string) $options['category'])
            : null;
        $seasonInput = (string) ($options['season'] ?? 'normal');
        $season = array_key_exists($seasonInput, self::SEASON_LABELS)
            ? $seasonInput
            : 'normal';
        $contextNote = isset($options['context_note']) && trim((string) $options['context_note']) !== ''
            ? trim((string) $options['context_note'])
            : null;

        $stats = [
            'created' => 0,
            'updated' => 0,
            'preserved' => 0,
            'skipped_fallback' => 0,
            'rising_count' => 0,
            'mode' => $mode,
            'window_days' => $windowDays,
            'cover_days' => $coverDays,
            'safety_days' => $safetyDays,
            'category' => $category,
            'season' => $season,
            'provider' => $mode === 'ai' ? 'Local Trend Fallback' : 'Velocity Formula',
            'model_used' => null,
            'ai_applied' => false,
        ];

        $now = now();
        $windowStart = $now->copy()->subDays($windowDays - 1)->startOfDay();
        $halfDays = max(1, (int) floor($windowDays / 2));
        $midpoint = $now->copy()->subDays($halfDays - 1)->startOfDay();

        // Units sold per product inside the demand window.
        $soldMap = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.created_at', '>=', $windowStart)
            ->whereNull('sales.refunded_at')
            ->groupBy('sale_items.product_id')
            ->select('sale_items.product_id', DB::raw('SUM(sale_items.quantity) as total_qty'))
            ->pluck('total_qty', 'product_id');

        // Recent half vs earlier half units sold to detect real sales momentum.
        $recentHalfMap = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.created_at', '>=', $midpoint)
            ->whereNull('sales.refunded_at')
            ->groupBy('sale_items.product_id')
            ->select('sale_items.product_id', DB::raw('SUM(sale_items.quantity) as total_qty'))
            ->pluck('total_qty', 'product_id');

        // How many distinct days each product actually sold on, so we can apply
        // the BRD's "<7 days of history" bypass rule.
        $historyDaysMap = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.created_at', '>=', $windowStart)
            ->whereNull('sales.refunded_at')
            ->where('sales.created_at', '>=', $now->copy()->subDays(self::MIN_HISTORY_DAYS - 1)->startOfDay())
            ->groupBy('sale_items.product_id')
            ->select('sale_items.product_id', DB::raw('COUNT(DISTINCT DATE(sales.created_at)) as days'))
            ->pluck('days', 'product_id');

        // Latest positive stock-in per product, used to detect a new restock cycle
        // after an Admin marked a previous suggestion as ordered or dismissed.
        $latestStockInMap = DB::table('stock_ins')
            ->where('quantity_received', '>', 0)
            ->whereNotNull('product_id')
            ->groupBy('product_id')
            ->select('product_id', DB::raw('MAX(created_at) as latest_at'))
            ->pluck('latest_at', 'product_id');

        $productsQuery = Product::where('is_active', true)->orderBy('name');
        if ($category !== null) {
            $productsQuery->whereRaw('LOWER(TRIM(category)) = ?', [strtolower($category)]);
        }
        $products = $productsQuery->get();
        $stats['active_products'] = $products->count();

        // When AI mode is requested, ask Gemini (or Ollama fallback) to analyze
        // sales momentum and seasonal demand for the upcoming horizon.
        $aiInsights = [];
        if ($mode === 'ai' && $products->isNotEmpty()) {
            $aiResult = $this->requestAiTrendForecast(
                $products,
                $soldMap,
                $recentHalfMap,
                $windowDays,
                $coverDays,
                $season,
                $contextNote
            );
            $aiInsights = $aiResult['items'];
            $stats['provider'] = $aiResult['provider'];
            $stats['model_used'] = $aiResult['model_used'];
            $stats['ai_applied'] = $aiResult['ai_applied'];
        }

        foreach ($products as $product) {
            $sold        = (int) ($soldMap[$product->id] ?? 0);
            $recentHalf  = (int) ($recentHalfMap[$product->id] ?? 0);
            $earlierHalf = max(0, $sold - $recentHalf);
            $historyDays = (int) ($historyDaysMap[$product->id] ?? 0);
            $current     = (int) $product->current_stock;
            $threshold   = (int) $product->reorder_threshold;

            $aiItem = $aiInsights[$product->id] ?? null;
            $trendLabel = null;
            $demandMultiplier = 1.0;
            $aiReason = null;

            if ($mode === 'ai') {
                if ($aiItem !== null) {
                    $trendLabel = $aiItem['trend'];
                    $demandMultiplier = $aiItem['demand_multiplier'];
                    $aiReason = $aiItem['reason'];
                } elseif ($sold > 0) {
                    // Deterministic local momentum fallback when AI provider is offline.
                    [$trendLabel, $demandMultiplier] = $this->computeLocalMomentum($earlierHalf, $recentHalf, $season);
                }
            }

            // --- BRD Reliability: bypass forecasting on thin history (unless AI explicitly flags rising demand) ---
            $usesFallback = $historyDays < self::MIN_HISTORY_DAYS;
            if ($usesFallback && ! ($mode === 'ai' && $sold > 0 && $trendLabel === 'rising')) {
                $fallbackThreshold = max(self::STATIC_FALLBACK_THRESHOLD, $threshold);
                $reorderPoint      = $fallbackThreshold;
                $suggestedQty      = max(0, $fallbackThreshold - $current);
                $avgDaily          = $sold > 0 ? ($sold / $windowDays) : 0.0;
                $stats['skipped_fallback']++;
            } else {
                $usesFallback = false;
                $baseDaily    = $sold / $windowDays;
                $avgDaily     = $baseDaily * $demandMultiplier;
                $reorderPoint = $avgDaily * $safetyDays;
                $suggestedQty = max(0, ($avgDaily * $coverDays) - $current);
            }

            // Flag if stock is at/below reorder point OR (in AI mode) if a rising high-demand
            // product will run short over the upcoming forecast horizon.
            $isRisingShortfall = $mode === 'ai'
                && $trendLabel === 'rising'
                && $suggestedQty >= 1
                && $avgDaily > 0;
            $isFlagged = ($current <= $reorderPoint) || $isRisingShortfall;

            if ($isFlagged && $trendLabel === 'rising') {
                $stats['rising_count']++;
            }

            $existing = OrderSuggestion::where('product_id', $product->id)
                ->latest('id')
                ->first();

            // Preserve Admin decisions during the same cycle, but allow a brand-new
            // active row on the next cycle (ordered after a new Stock In; dismissed
            // after a new Stock In OR when stock drops further under Rule B).
            if ($existing && $existing->status !== OrderSuggestion::STATUS_ACTIVE) {
                $cutoff = $existing->actioned_at ?? $existing->updated_at ?? $existing->created_at;
                $latestStockInRaw = $latestStockInMap[$product->id] ?? null;
                $hasNewStockIn = $latestStockInRaw !== null
                    && ($cutoff === null || Carbon::parse($latestStockInRaw)->gt($cutoff));

                $shouldStartNewCycle = false;

                if ($isFlagged) {
                    if ($existing->status === OrderSuggestion::STATUS_ORDERED) {
                        $shouldStartNewCycle = $hasNewStockIn;
                    } elseif ($existing->status === OrderSuggestion::STATUS_DISMISSED) {
                        $stockWorsened = $current < (int) $existing->current_stock;
                        $shouldStartNewCycle = $hasNewStockIn || $stockWorsened;
                    }
                }

                if (! $shouldStartNewCycle) {
                    $stats['preserved']++;
                    continue;
                }

                $existing = null;
            }

            if (! $isFlagged) {
                if ($existing) {
                    $existing->delete();
                }
                continue;
            }

            $daysLeft = $avgDaily > 0 ? round($current / $avgDaily, 1) : null;

            $urgency = 'low';
            if ($current <= 0) {
                $urgency = 'critical';
            } elseif ($usesFallback) {
                $urgency = $current <= $threshold ? 'critical' : 'low';
            } elseif ($daysLeft !== null && $daysLeft <= 3) {
                $urgency = 'critical';
            } elseif ($isFlagged) {
                $urgency = 'low';
            }

            $reason = $this->buildReason(
                $usesFallback,
                $historyDays,
                $sold,
                $current,
                $avgDaily,
                $reorderPoint,
                $daysLeft,
                $windowDays,
                $safetyDays,
                $coverDays,
                $mode,
                $trendLabel,
                $demandMultiplier,
                $aiReason,
                $stats['provider']
            );

            $payload = [
                'status'       => 'active',
                'avg_daily'    => round($avgDaily, 2),
                'reorder_point'=> round($reorderPoint, 2),
                'suggested_qty'=> (int) ceil($suggestedQty),
                'current_stock'=> $current,
                'window_days'  => $coverDays,
                'urgency'      => $urgency,
                'reason'       => $reason,
                'generated_at' => $now,
            ];

            if ($existing) {
                $existing->update($payload);
                $stats['updated']++;
            } else {
                OrderSuggestion::create($payload + ['product_id' => $product->id]);
                $stats['created']++;
            }
        }

        return $stats;
    }

    /**
     * Local deterministic trend multiplier used when AI providers are offline.
     *
     * @return array{0:string, 1:float}
     */
    private function computeLocalMomentum(int $earlierHalf, int $recentHalf, string $season): array
    {
        $seasonBoost = match ($season) {
            'rainy', 'summer_construction', 'holiday_rush' => 0.10,
            default => 0.0,
        };

        if ($recentHalf > $earlierHalf && ($earlierHalf === 0 || ($recentHalf / max(1, $earlierHalf)) >= 1.15)) {
            $growth = $earlierHalf > 0 ? ($recentHalf - $earlierHalf) / $earlierHalf : 0.25;
            $mult = min(1.60, round(1.0 + min(0.45, $growth * 0.5) + $seasonBoost, 2));

            return ['rising', $mult];
        }

        if ($earlierHalf > 0 && $recentHalf < $earlierHalf * 0.7) {
            return ['declining', max(0.85, round(0.90 + $seasonBoost, 2))];
        }

        return ['steady', round(1.0 + $seasonBoost, 2)];
    }

    /**
     * Ask Gemini (primary) or Ollama Cloud (fallback) to analyze sales momentum
     * and predict higher-demand products for the upcoming forecast horizon.
     *
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     * @param  \Illuminate\Support\Collection<int, mixed>  $soldMap
     * @param  \Illuminate\Support\Collection<int, mixed>  $recentHalfMap
     * @return array{items:array<int, array{trend:string, demand_multiplier:float, reason:string}>, provider:string, model_used:?string, ai_applied:bool}
     */
    private function requestAiTrendForecast(
        $products,
        $soldMap,
        $recentHalfMap,
        int $windowDays,
        int $coverDays,
        string $season,
        ?string $contextNote
    ): array {
        $candidates = [];
        foreach ($products as $p) {
            $sold = (int) ($soldMap[$p->id] ?? 0);
            $recent = (int) ($recentHalfMap[$p->id] ?? 0);
            $earlier = max(0, $sold - $recent);
            if ($sold > 0 || (int) $p->current_stock <= (int) $p->reorder_threshold) {
                $candidates[] = [
                    'id' => (int) $p->id,
                    'name' => (string) $p->name,
                    'category' => (string) ($p->category ?? 'General'),
                    'current_stock' => (int) $p->current_stock,
                    'reorder_threshold' => (int) $p->reorder_threshold,
                    'sold_window' => $sold,
                    'earlier_half_sold' => $earlier,
                    'recent_half_sold' => $recent,
                ];
            }
        }

        if (empty($candidates)) {
            return ['items' => [], 'provider' => 'Local Trend Fallback', 'model_used' => null, 'ai_applied' => false];
        }

        // Prioritize top movers & lowest stock items to keep prompt compact & fast.
        usort($candidates, fn (array $a, array $b): int => ($b['sold_window'] <=> $a['sold_window']) ?: ($a['current_stock'] <=> $b['current_stock']));
        $candidates = array_slice($candidates, 0, 35);

        $seasonLabel = self::SEASON_LABELS[$season] ?? 'Normal season';
        $systemPrompt = 'You are a Philippine hardware store demand forecasting assistant. '
            . 'Analyze each product\'s past sales (earlier_half_sold vs recent_half_sold over the lookback window) '
            . 'and seasonal context to predict upcoming demand. '
            . 'Return ONLY valid JSON matching {"items":[{"id":1,"trend":"rising|steady|declining","demand_multiplier":1.25,"reason":"short 1-sentence reason"}]}. '
            . 'Keep demand_multiplier between 0.85 and 1.80. Do not invent product IDs.';

        $userPrompt = json_encode([
            'lookback_days' => $windowDays,
            'upcoming_horizon_days' => $coverDays,
            'season_context' => $seasonLabel,
            'store_note' => $contextNote,
            'products' => $candidates,
        ], JSON_UNESCAPED_UNICODE);

        $parseModels = static function (mixed $raw, array $default): array {
            $list = is_array($raw) ? $raw : explode(',', (string) $raw);
            $clean = array_values(array_filter(array_map(static fn ($m): string => trim((string) $m), $list)));

            return empty($clean) ? $default : $clean;
        };

        $providers = [];
        $geminiKey = trim((string) config('services.gemini.key', ''));
        if ($geminiKey !== '') {
            $providers[] = [
                'name' => 'Gemini',
                'key' => $geminiKey,
                'base_url' => rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/'),
                'models' => $parseModels(config('services.gemini.models'), ['gemini-3.5-flash-lite', 'gemini-3.1-flash-lite']),
            ];
        }
        $ollamaKey = trim((string) config('services.ollama.key', ''));
        if ($ollamaKey !== '') {
            $providers[] = [
                'name' => 'Ollama',
                'key' => $ollamaKey,
                'base_url' => rtrim((string) config('services.ollama.base_url', 'https://ollama.com/v1'), '/'),
                'models' => $parseModels(config('services.ollama.models'), ['gemma4:31b-cloud']),
            ];
        }

        foreach ($providers as $provider) {
            foreach ($provider['models'] as $model) {
                try {
                    $response = Http::withToken($provider['key'])
                        ->acceptJson()
                        ->timeout(20)
                        ->post($provider['base_url'] . '/chat/completions', [
                            'model' => $model,
                            'temperature' => 0.2,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [
                                ['role' => 'system', 'content' => $systemPrompt],
                                ['role' => 'user', 'content' => $userPrompt],
                            ],
                        ]);

                    if (! $response->successful()) {
                        Log::warning("AI forecast {$provider['name']} ({$model}) HTTP {$response->status()}");
                        continue;
                    }

                    $content = (string) data_get($response->json(), 'choices.0.message.content', '');
                    $content = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($content)) ?? trim($content);
                    $decoded = json_decode($content, true);
                    if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
                        continue;
                    }

                    $mapped = [];
                    foreach ($decoded['items'] as $entry) {
                        if (! is_array($entry) || ! isset($entry['id'])) {
                            continue;
                        }
                        $pid = (int) $entry['id'];
                        $trend = in_array($entry['trend'] ?? '', ['rising', 'steady', 'declining'], true)
                            ? (string) $entry['trend']
                            : 'steady';
                        $mult = is_numeric($entry['demand_multiplier'] ?? null)
                            ? max(0.85, min(1.80, round((float) $entry['demand_multiplier'], 2)))
                            : 1.0;
                        $reason = trim((string) ($entry['reason'] ?? ''));

                        $mapped[$pid] = [
                            'trend' => $trend,
                            'demand_multiplier' => $mult,
                            'reason' => $reason,
                        ];
                    }

                    return [
                        'items' => $mapped,
                        'provider' => $provider['name'],
                        'model_used' => $model,
                        'ai_applied' => true,
                    ];
                } catch (\Throwable $e) {
                    Log::warning("AI forecast {$provider['name']} ({$model}) failed: " . $e->getMessage());
                }
            }
        }

        return ['items' => [], 'provider' => 'Local Trend Fallback', 'model_used' => null, 'ai_applied' => false];
    }

    /**
     * Human-readable justification shown next to each suggestion.
     */
    private function buildReason(
        bool $usesFallback,
        int $historyDays,
        int $sold,
        int $current,
        float $avgDaily,
        float $reorderPoint,
        ?float $daysLeft,
        int $windowDays,
        int $safetyDays,
        int $coverDays,
        string $mode,
        ?string $trendLabel,
        float $demandMultiplier,
        ?string $aiReason,
        string $provider
    ): string {
        if ($mode === 'ai' && ! $usesFallback) {
            $trendTag = $trendLabel === 'rising'
                ? sprintf('Rising demand (+%d%%)', (int) round(($demandMultiplier - 1.0) * 100))
                : ($trendLabel === 'declining' ? 'Slower demand' : 'Steady demand');
            $prefix = "AI Forecast (Next {$coverDays}d · {$trendTag}): ";
            if ($aiReason !== null && $aiReason !== '') {
                return $prefix . $aiReason;
            }

            return $prefix . sprintf(
                'Projected %.2f units/day over the next %d days (sold %d in last %d days; %d on hand).',
                $avgDaily,
                $coverDays,
                $sold,
                $windowDays,
                $current
            );
        }

        if ($usesFallback) {
            return sprintf(
                'Less than %d days of sales history (%d day%s recorded) — using the static %d-unit minimum threshold instead of the forecast.',
                self::MIN_HISTORY_DAYS,
                $historyDays,
                $historyDays === 1 ? '' : 's',
                self::STATIC_FALLBACK_THRESHOLD
            );
        }

        if ($current <= 0) {
            return sprintf('Out of stock. Sold %d pcs in the last %d days.', $sold, $windowDays);
        }

        if ($daysLeft !== null && $daysLeft <= 3) {
            return sprintf(
                'Critical: only ~%s days of supply left at %.2f pcs/day. Reorder point is %.1f.',
                $daysLeft,
                $avgDaily,
                $reorderPoint
            );
        }

        return sprintf(
            'Stock %d is at/below the reorder point of %.1f (%d-day demand). Suggested top-up restores a %d-day supply.',
            $current,
            $reorderPoint,
            $safetyDays,
            $coverDays
        );
    }
}
