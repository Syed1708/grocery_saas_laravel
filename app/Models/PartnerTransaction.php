<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerTransaction extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'partner_id',
        'branch_id',
        'account_id',
        'voucher_no',
        'type',
        'amount',
        'transaction_date',
        'payment_method',
        'purpose',
        'notes',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Capital injections flow money INTO the business; everything else takes it out.
     */
    public function isInflow(): bool
    {
        return $this->type === 'capital_injection';
    }
}
