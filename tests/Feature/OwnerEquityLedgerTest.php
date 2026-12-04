<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Branch;
use App\Models\OwnerTransaction;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Owner equity must move real money. The blueprint posts every capital/drawing
 * row to the account ledger with referenceType EQUITY, and reverses it on
 * delete (finance-actions.ts: applyLedger / reverseLedger).
 *
 * Without this, capital injections and personal drawings exist only as a
 * separate table while the actual cash drawer never changes.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-EQ', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $privilege = Privilege::firstOrCreate(
        ['slug' => 'settings.manage'],
        ['name' => 'Settings']
    );
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $this->user->assignRole($role);

    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 1000, 'current_balance' => 1000, 'status' => 'active',
    ]);
});

test('owner capital injection increases the funding account', function () {
    $this->actingAs($this->user)->post(route('equity.store'), [
        'type' => 'capital',
        'transaction_date' => now()->toDateString(),
        'amount' => 5000,
        'payment_method' => 'cash',
        'purpose' => 'Initial investment',
    ])->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(6000.0);

    $tx = AccountTransaction::where('reference_type', 'Equity')->first();
    expect($tx)->not->toBeNull()
        ->and((float) $tx->amount)->toBe(5000.0);
});

test('owner drawing decreases the funding account', function () {
    $this->actingAs($this->user)->post(route('equity.store'), [
        'type' => 'drawing',
        'transaction_date' => now()->toDateString(),
        'amount' => 400,
        'payment_method' => 'cash',
        'purpose' => 'Personal use',
    ])->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(600.0);
});

test('deleting an equity row reverses its ledger effect', function () {
    $this->actingAs($this->user)->post(route('equity.store'), [
        'type' => 'capital',
        'transaction_date' => now()->toDateString(),
        'amount' => 5000,
        'payment_method' => 'cash',
    ])->assertRedirect();

    $equity = OwnerTransaction::latest('id')->firstOrFail();

    $this->actingAs($this->user)->delete(route('equity.destroy', $equity))->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(1000.0)
        ->and(AccountTransaction::where('reference_type', 'Equity')->count())->toBe(0);
});

test('a drawing larger than the account balance is refused', function () {
    $this->actingAs($this->user)->post(route('equity.store'), [
        'type' => 'drawing',
        'transaction_date' => now()->toDateString(),
        'amount' => 99999,   // account has 1000
        'payment_method' => 'cash',
    ]);

    expect((float) $this->cash->fresh()->current_balance)->toBe(1000.0)
        ->and(OwnerTransaction::count())->toBe(0);
});
