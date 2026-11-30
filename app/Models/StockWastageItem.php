<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockWastageItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'wastage_id',
        'product_id',
        'quantity',
        'unit_cost',
        'line_cost',
        'reason',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'line_cost' => 'decimal:2',
    ];

    public function wastage(): BelongsTo
    {
        return $this->belongsTo(StockWastage::class, 'wastage_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
