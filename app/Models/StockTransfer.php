<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    use HasFactory;

    protected $fillable = [
        'transfer_no',
        'dispatch_date',
        'receive_date',
        'status',
        'total_items',
        'total_quantity',
        'total_cost',
        'driver_name',
        'driver_phone',
        'vehicle_no',
        'notes',
        'from_branch_id',
        'to_branch_id',
    ];

    protected $casts = [
        'dispatch_date' => 'date',
        'receive_date' => 'date',
        'total_quantity' => 'decimal:2',
        'total_cost' => 'decimal:2',
        'total_items' => 'integer',
    ];

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class, 'transfer_id');
    }

    /**
     * A transfer is only visible to the branch that sent it or received it,
     * so it deliberately does NOT use the single-branch BelongsToBranch scope.
     */
    public function scopeForBranch($query, ?int $branchId)
    {
        if (! $branchId) {
            return $query;
        }

        return $query->where(function ($q) use ($branchId) {
            $q->where('from_branch_id', $branchId)
                ->orWhere('to_branch_id', $branchId);
        });
    }
}
