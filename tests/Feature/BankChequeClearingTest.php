<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\BankCheque;
use App\Models\Branch;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Cheque clearing, pinned to the blueprint (account-actions.ts):
 *
 *   RECEIVED -> clearing deposits the amount into the chosen account
 *   ISSUED   -> clearing withdraws it, and is REFUSED when the account
 *               cannot cover it ("Insufficient balance ...")
 *   a cleared cheque can never be cleared twice, edited or deleted
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-CH', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
    $this->user->assignRole($role);

    $this->bank = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Bank', 'type' => 'bank',
        'opening_balance' => 1000, 'current_balance' => 1000, 'status' => 'active',
    ]);
});

function makeCheque(string $type, float $amount): BankCheque
{
    return BankCheque::create([
        'branch_id' => test()->branch->id,
        'user_id' => test()->user->id,
        'type' => $type,
        'party_type' => 'customer',
        'party_name' => 'Karim',
        'bank_name' => 'Islami Bank',
        'cheque_number' => 'CHQ-'.uniqid(),
        'cheque_date' => now()->toDateString(),
        'amount' => $amount,
        'status' => 'pending',
    ]);
}

function payload(float $accountId): array
{
    return [
        'status' => 'cleared',
        'account_id' => $accountId,
        'clearing_date' => now()->toDateString(),
    ];
}

test('clearing a received cheque deposits into the account', function () {
    $cheque = makeCheque('received', 500);

    $this->actingAs($this->user)
        ->patch(route('cheques.status', $cheque), payload($this->bank->id))
        ->assertRedirect(route('cheques.index'));

    expect((float) $this->bank->fresh()->current_balance)->toBe(1500.0)
        ->and($cheque->fresh()->status)->toBe('cleared')
        ->and(AccountTransaction::where('type', 'deposit')->where('amount', 500)->exists())->toBeTrue();
});

test('clearing an issued cheque withdraws from the account', function () {
    $cheque = makeCheque('issued', 400);

    $this->actingAs($this->user)
        ->patch(route('cheques.status', $cheque), payload($this->bank->id))
        ->assertRedirect(route('cheques.index'));

    expect((float) $this->bank->fresh()->current_balance)->toBe(600.0);
});

test('clearing an issued cheque beyond the account balance is refused', function () {
    $cheque = makeCheque('issued', 5000);   // account holds 1000

    $this->actingAs($this->user)
        ->patch(route('cheques.status', $cheque), payload($this->bank->id));

    // Balance must not go negative and the cheque must stay pending.
    expect((float) $this->bank->fresh()->current_balance)->toBe(1000.0)
        ->and($cheque->fresh()->status)->toBe('pending')
        ->and(AccountTransaction::where('type', 'withdraw')->exists())->toBeFalse();
});

test('a cleared cheque cannot be cleared twice', function () {
    $cheque = makeCheque('received', 500);

    $this->actingAs($this->user)->patch(route('cheques.status', $cheque), payload($this->bank->id));
    $this->actingAs($this->user)->patch(route('cheques.status', $cheque), payload($this->bank->id));

    // Only one deposit should exist.
    expect((float) $this->bank->fresh()->current_balance)->toBe(1500.0)
        ->and(AccountTransaction::where('type', 'deposit')->count())->toBe(1);
});

test('a cleared cheque cannot be deleted', function () {
    $cheque = makeCheque('received', 500);
    $this->actingAs($this->user)->patch(route('cheques.status', $cheque), payload($this->bank->id));

    $this->actingAs($this->user)->delete(route('cheques.destroy', $cheque))->assertRedirect();

    expect(BankCheque::find($cheque->id))->not->toBeNull();
});
