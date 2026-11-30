<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'order_no',
        'order_date',
        'status',
        'total_items',
        'estimated_total',
        'notes',
        'supplier_id',
        'branch_id',
    ];

    protected $casts = [
        'order_date' => 'date',
        'estimated_total' => 'decimal:2',
        'total_items' => 'integer',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'order_id');
    }
}
