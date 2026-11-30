<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partner extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'relationship',
        'phone',
        'nid_number',
        'equity_percent',
        'opening_capital',
        'current_balance',
        'monthly_allowance',
        'status',
        'notes',
    ];

    protected $casts = [
        'equity_percent' => 'decimal:2',
        'opening_capital' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'monthly_allowance' => 'decimal:2',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(PartnerTransaction::class);
    }

    public function rations(): HasMany
    {
        return $this->hasMany(PartnerRation::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Recalculate the running equity balance from the ledger.
     * CAPITAL_INJECTION adds; every other movement subtracts.
     */
    public function recalculateBalance(): float
    {
        $injected = (float) $this->transactions()->where('type', 'capital_injection')->sum('amount');
        $drawn = (float) $this->transactions()->where('type', '!=', 'capital_injection')->sum('amount');
        $rations = (float) $this->rations()->sum('total_cost');

        $balance = (float) $this->opening_capital + $injected - $drawn - $rations;

        $this->update(['current_balance' => $balance]);

        return $balance;
    }
}
