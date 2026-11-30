<?php

use App\Helpers\LedgerHelper;
use App\Helpers\PaymentMethods;
use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Test Branch', 'code' => 'TST-01', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Counter Cash', 'type' => 'cash',
        'opening_balance' => 1000, 'current_balance' => 1000, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    // Give the test user a role that owns the privileges these routes require,
    // otherwise CheckModulePrivilege correctly redirects away from the module.
    $role = Role::firstOrCreate(
        ['slug' => 'manager'],
        ['name' => 'Branch Manager']
    );

    foreach (['expenses.manage', 'pos.access', 'sales.view', 'purchases.manage', 'accounts.manage'] as $slug) {
        $privilege = Privilege::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug]
        );
        $role->privileges()->syncWithoutDetaching([$privilege->id]);
    }

    $this->user->assignRole($role);
});

test('payment methods rule accepts only known methods', function () {
    expect(PaymentMethods::isValid('cash'))->toBeTrue()
        ->and(PaymentMethods::isValid('rocket'))->toBeTrue()
        ->and(PaymentMethods::isValid('bitcoin'))->toBeFalse()
        ->and(PaymentMethods::normalize('bitcoin'))->toBe('cash');
});

test('posting money in increases the account balance and records a ledger row', function () {
    LedgerHelper::postIn('cash', 250.00, 'sale', 'Sale', 99, 'INV-1', 'POS sale');

    expect((float) $this->cash->fresh()->current_balance)->toBe(1250.00);

    $transaction = AccountTransaction::where('reference_type', 'Sale')->where('reference_id', 99)->first();

    expect($transaction)->not->toBeNull()
        ->and($transaction->type)->toBe('sale')
        ->and((float) $transaction->balance_after)->toBe(1250.00);
});

test('posting money out decreases the account balance', function () {
    LedgerHelper::postOut('cash', 400.00, 'expense', 'Expense', 7, 'EXP-1', 'rent');

    expect((float) $this->cash->fresh()->current_balance)->toBe(600.00);
});

test('reversing a reference restores the balance and deletes the rows', function () {
    LedgerHelper::postIn('cash', 300.00, 'sale', 'Sale', 5, 'INV-5');
    LedgerHelper::postOut('cash', 100.00, 'expense', 'Sale', 5, 'INV-5');

    expect((float) $this->cash->fresh()->current_balance)->toBe(1200.00);

    LedgerHelper::reverse('Sale', 5);

    expect((float) $this->cash->fresh()->current_balance)->toBe(1000.00)
        ->and(AccountTransaction::where('reference_type', 'Sale')->where('reference_id', 5)->count())->toBe(0);
});

test('posting fails loudly when the branch has no matching account', function () {
    expect(fn () => LedgerHelper::postIn('bank', 50.00, 'sale', 'Sale', 1))
        ->toThrow(ValidationException::class);
});

test('an expense writes a ledger row and deleting it reverses the account', function () {
    $category = ExpenseCategory::create([
        'name' => 'Utilities', 'code' => 'UTIL', 'status' => 'active',
    ]);

    $this->actingAs($this->user)->post(route('expenses.store'), [
        'category_id' => $category->id,
        'voucher_no' => 'EXP-TEST-1',
        'expense_date' => now()->toDateString(),
        'amount' => 150,
        'payment_method' => 'cash',
    ])->assertRedirect(route('expenses.index'));

    expect((float) $this->cash->fresh()->current_balance)->toBe(850.00);

    $expense = Expense::where('voucher_no', 'EXP-TEST-1')->firstOrFail();

    $this->actingAs($this->user)->delete(route('expenses.destroy', $expense))
        ->assertRedirect(route('expenses.index'));

    expect((float) $this->cash->fresh()->current_balance)->toBe(1000.00);
});
