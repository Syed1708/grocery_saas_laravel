<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerRation extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'partner_id',
        'branch_id',
        'ration_no',
        'ration_date',
        'total_cost',
        'notes',
    ];

    protected $casts = [
        'ration_date' => 'date',
        'total_cost' => 'decimal:2',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PartnerRationItem::class, 'ration_id');
    }
}
