<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DefectivePurchaseOrder extends Model
{
    protected $table = 'defective_purchase_orders';

    protected $fillable = [
        'po_number',
        'product_id',
        'defect_product_id',
        'supplier_id',
        'stock_in_id',
        'user_id',
        'defect_quantity',
        'unit_of_measure',
        'status',
        'note',
        'resolution_note',
        'resolved_at',
        'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'defect_product_id' => 'integer',
            'supplier_id' => 'integer',
            'stock_in_id' => 'integer',
            'user_id' => 'integer',
            'defect_quantity' => 'integer',
            'resolved_by' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function defectProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'defect_product_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function stockIn(): BelongsTo
    {
        return $this->belongsTo(StockIn::class, 'stock_in_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
