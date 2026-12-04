<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Supplier khata integrity. Same contract as customer khata, mirrored:
 *
 *   supplier balance = opening_due
 *                    + SUM(purchases.due_amount)
 *                    - SUM(supplier_payments.amount)
 *                    - SUM(purchase_returns.due_deduction)
 *
 * current_due is the cached copy and must always equal that.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-SP', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
    $this->user->assignRole($role);

    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 10000, 'current_balance' => 10000, 'status' => 'active',
    ]);

    $this->supplier = Supplier::create([
        'name' => 'Haji Enterprise', 'phone' => '01777777777',
        'opening_due' => 0, 'current_due' => 1000, 'status' => 'active',
    ]);
});

test('a supplier payment reduces due and moves cash out of the account', function () {
    $this->actingAs($this->user)->post(route('suppliers.payment.store', $this->supplier), [
        'amount' => 400,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'voucher_no' => 'PAY-SP-1',
    ])->assertRedirect();

    expect((float) $this->supplier->fresh()->current_due)->toBe(600.0)
        ->and((float) $this->cash->fresh()->current_balance)->toBe(9600.0)
        ->and(SupplierPayment::where('voucher_no', 'PAY-SP-1')->exists())->toBeTrue()
        ->and(AccountTransaction::where('reference_type', 'SupplierPayment')->count())->toBe(1);
});

test('a payment larger than the outstanding due is rejected', function () {
    $this->actingAs($this->user)->post(route('suppliers.payment.store', $this->supplier), [
        'amount' => 5000,   // due is only 1000
        'payment_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'voucher_no' => 'PAY-SP-2',
    ])->assertSessionHasErrors('amount');

    expect((float) $this->supplier->fresh()->current_due)->toBe(1000.0)
        ->and((float) $this->cash->fresh()->current_balance)->toBe(10000.0);
});

test('supplier current_due matches the ledger after a payment', function () {
    // Start from a real opening balance so the derivation is well defined.
    $this->supplier->update(['opening_due' => 1000, 'current_due' => 1000]);

    $this->actingAs($this->user)->post(route('suppliers.payment.store', $this->supplier), [
        'amount' => 250,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'voucher_no' => 'PAY-SP-3',
    ])->assertRedirect();

    $supplier = $this->supplier->fresh();

    $derived = (float) $supplier->opening_due
        + (float) Purchase::where('supplier_id', $supplier->id)->sum('due_amount')
        - (float) SupplierPayment::where('supplier_id', $supplier->id)->sum('amount')
        - (float) PurchaseReturn::where('supplier_id', $supplier->id)->sum('due_deduction');

    expect((float) $supplier->current_due)->toBe(750.0)
        ->and((float) $supplier->current_due)->toBe(round($derived, 2));
});

test('a supplier created with an opening due starts with that balance', function () {
    $this->actingAs($this->user)->post(route('suppliers.store'), [
        'name' => 'New Dealer',
        'phone' => '01888888888',
        'opening_due' => 750,
        'status' => 'active',
    ])->assertRedirect(route('suppliers.index'));

    $supplier = Supplier::where('phone', '01888888888')->firstOrFail();

    expect((float) $supplier->opening_due)->toBe(750.0)
        ->and((float) $supplier->current_due)->toBe(750.0);
});
