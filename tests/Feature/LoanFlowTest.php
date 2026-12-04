<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Branch;
use App\Models\Loan;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-LN', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Counter Cash', 'type' => 'cash',
        'opening_balance' => 10000, 'current_balance' => 10000, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $privilege = Privilege::firstOrCreate(
        ['slug' => 'accounts.manage'],
        ['name' => 'Accounts']
    );
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $this->user->assignRole($role);
});

test('creating a loan stock subscript works and generates a loan number', function () {
    $this->actingAs($this->user)->post(route('loans.store'), [
        'type' => 'taken',
        'person_name' => 'Karim Mia',
        'amount' => 500,
        'loan_date' => now()->toDateString(),
        'account_id' => $this->cash->id,
    ])->assertRedirect(route('loans.index'));

    $loan = Loan::first();

    expect($loan)->not->toBeNull()
        ->and($loan->loan_no)->toStartWith('LN-')
        ->and((float) $loan->amount)->toBe(500.0);

    // Money came into the cash account.
    expect((float) $this->cash->fresh()->current_balance)->toBe(10500.0);
});

test('loan ledger rows use values the type enum actually allows', function () {
    $this->actingAs($this->user)->post(route('loans.store'), [
        'type' => 'given',
        'person_name' => 'Rahim',
        'amount' => 300,
        'loan_date' => now()->toDateString(),
        'account_id' => $this->cash->id,
    ])->assertRedirect(route('loans.index'));

    $tx = AccountTransaction::where('trx_code', 'like', 'LOAN-%')->first();

    expect($tx)->not->toBeNull();
    expect($tx->type)->toBeIn(['loan_disbursement', 'loan_repayment']);

    $loan = Loan::first();

    // withoutExceptionHandling so a real 500 shows its cause instead of a bare status.
    $this->actingAs($this->user)
        ->withoutExceptionHandling()
        ->post(route('loans.installments', $loan), [
            'amount' => 100,
            'payment_date' => now()->toDateString(),
            'account_id' => $this->cash->id,
            'payment_method' => 'cash',
            'note' => 'first installment',
        ]);

    $repay = AccountTransaction::where('type', 'loan_repayment')->first();
    expect($repay)->not->toBeNull('no loan_repayment ledger row was written');
});
