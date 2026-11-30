<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'return_no',
        'return_date',
        'total_quantity',
        'total_amount',
        'refund_amount',
        'due_deduction',
        'settlement_type',
        'payment_method',
        'notes',
        'branch_id',
        'supplier_id',
        'purchase_id',
    ];

    protected $casts = [
        'return_date' => 'date',
        'total_quantity' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'due_deduction' => 'decimal:2',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class, 'return_id');
    }
}
