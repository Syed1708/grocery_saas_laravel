<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_id',
        'product_id',
        'unit_id',
        'quantity',
        'billed_quantity',
        'damaged_quantity',
        'missing_quantity',
        'unit_cost',
        'commission', // 👈 Added
        'line_total',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'billed_quantity' => 'decimal:2',
        'damaged_quantity' => 'decimal:2',
        'missing_quantity' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'commission' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
