<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockIn;
use App\Models\User;

/**
 * Shared helper that routes damaged or defective product units into their
 * dedicated `-DEF` row (`is_defect = true`, `is_active = false`) so they show
 * up under the Defect Items tab without inflating active sellable stock.
 */
class DefectStockRouter
{
    public static function route(
        User $user,
        Product $product,
        int $defectQty,
        ?int $supplierId = null,
        ?string $unitOfMeasure = null,
        ?string $note = null
    ): Product {
        $baseDefectSku = substr((string) $product->sku, 0, 44) . '-DEF';

        $existingDefect = Product::where('is_defect', true)
            ->where('sku', $baseDefectSku)
            ->first();

        $resolvedSupplierId = $supplierId;
        if ($resolvedSupplierId === null) {
            $resolvedSupplierId = StockIn::where('product_id', $product->id)
                ->whereNotNull('supplier_id')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->value('supplier_id');
        }

        $unit = trim((string) $unitOfMeasure) ?: ($product->receiving_unit ?: 'piece');
        $defectNote = trim((string) $note) !== ''
            ? trim((string) $note)
            : ('Defect items from ' . $product->sku);

        if ($existingDefect) {
            $before = (int) $existingDefect->current_stock;
            $after = $before + $defectQty;
            $existingDefect->update([
                'current_stock' => $after,
                'is_active' => false,
                'is_listed' => false,
                'is_queue_dismissed' => true,
                'is_defect' => true,
            ]);

            if ($resolvedSupplierId !== null || trim((string) $note) !== '') {
                StockIn::create([
                    'product_id' => $existingDefect->id,
                    'supplier_id' => $resolvedSupplierId,
                    'user_id' => $user->id,
                    'quantity_received' => 0,
                    'unit_of_measure' => $unit,
                    'unit_conversion' => 1,
                    'piece_delta' => 0,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'note' => $defectNote,
                ]);
            }

            return $existingDefect->fresh();
        }

        $defectSku = $baseDefectSku;
        $suffix = 2;
        while (Product::where('sku', $defectSku)->exists()) {
            $defectSku = substr((string) $product->sku, 0, 41) . '-DEF' . $suffix;
            $suffix++;
        }

        $defectProduct = Product::create([
            'user_id' => $user->id,
            'name' => $product->name,
            'sku' => $defectSku,
            'category' => $product->category,
            'category_id' => $product->category_id,
            'price' => $product->price,
            'current_stock' => $defectQty,
            'reorder_threshold' => 0,
            'receiving_unit' => $product->receiving_unit,
            'pieces_per_receiving_unit' => $product->pieces_per_receiving_unit ?? 1,
            'is_active' => false,
            'is_listed' => false,
            'is_queue_dismissed' => true,
            'is_defect' => true,
        ]);

        if ($resolvedSupplierId !== null || trim((string) $note) !== '') {
            StockIn::create([
                'product_id' => $defectProduct->id,
                'supplier_id' => $resolvedSupplierId,
                'user_id' => $user->id,
                'quantity_received' => 0,
                'unit_of_measure' => $unit,
                'unit_conversion' => 1,
                'piece_delta' => 0,
                'stock_before' => 0,
                'stock_after' => $defectQty,
                'note' => $defectNote,
            ]);
        }

        return $defectProduct;
    }
}
