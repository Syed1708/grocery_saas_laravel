<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockWastage extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'wastage_no',
        'date',
        'total_quantity',
        'total_cost',
        'reason',
        'notes',
        'branch_id',
    ];

    protected $casts = [
        'date' => 'date',
        'total_quantity' => 'decimal:2',
        'total_cost' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(StockWastageItem::class, 'wastage_id');
    }

    /**
     * Human labels for the wastage reasons (Bangla + English).
     *
     * @return array<string, string>
     */
    public static function reasonOptions(): array
    {
        return [
            'rotten_perishable' => 'পচে নষ্ট (ফলমূল, শাকসবজি)',
            'broken_damaged' => 'ভেঙে নষ্ট (বোতল, প্যাকেট লিক)',
            'expired_no_return' => 'মেয়াদোত্তীর্ণ (কোম্পানি ফেরত নেয় না)',
            'pest_damage' => 'ইঁদুর বা পোকামাকড়ের ক্ষতি',
            'internal_store_use' => 'দোকানের নিজস্ব কাজে ব্যবহার',
            'other' => 'অন্যান্য',
        ];
    }
}
