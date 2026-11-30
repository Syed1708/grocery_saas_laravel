<?php

namespace App\Helpers;

use App\Models\Account;
use App\Models\AccountTransaction;
use Illuminate\Validation\ValidationException;

/**
 * Posts money movements into the accounts ledger.
 *
 * Parity with grocery-pos-saas cash-reconciliation rules: every financial write
 * (sale, purchase, expense, income, payroll, advance, due collection, supplier
 * payment, refund) must move the matching branch account and leave an
 * AccountTransaction tagged with reference_type + reference_id so edits and
 * deletes can reverse it.
 *
 * Callers MUST already be inside a DB::transaction — this helper never opens one.
 */
class LedgerHelper
{
    /**
     * Transaction types that increased the account balance.
     *
     * @var array<int, string>
     */
    private const INBOUND_TYPES = [
        'deposit',
        'transfer_in',
        'sale',
        'income',
        'loan_disbursement',
    ];

    /**
     * Money into an account (sale, due collection, income, supplier refund).
     */
    public static function postIn(
        string $paymentMethod,
        float $amount,
        string $type,
        string $referenceType,
        ?int $referenceId = null,
        ?string $voucherNo = null,
        ?string $note = null
    ): ?AccountTransaction {
        return self::post(true, $paymentMethod, $amount, $type, $referenceType, $referenceId, $voucherNo, $note);
    }

    /**
     * Money out of an account (purchase, expense, payroll, advance, refund).
     */
    public static function postOut(
        string $paymentMethod,
        float $amount,
        string $type,
        string $referenceType,
        ?int $referenceId = null,
        ?string $voucherNo = null,
        ?string $note = null
    ): ?AccountTransaction {
        return self::post(false, $paymentMethod, $amount, $type, $referenceType, $referenceId, $voucherNo, $note);
    }

    /**
     * Reverse every posting made for a reference, then remove those rows.
     * Used before re-posting on edit, and on delete.
     */
    public static function reverse(string $referenceType, int $referenceId): void
    {
        $transactions = AccountTransaction::withoutGlobalScopes()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->get();

        foreach ($transactions as $transaction) {
            $account = Account::withoutGlobalScopes()->find($transaction->account_id);

            if ($account) {
                $direction = in_array($transaction->type, self::INBOUND_TYPES, true) ? -1 : 1;
                $account->increment('current_balance', $direction * (float) $transaction->amount);
                $account->refresh();
            }

            $transaction->delete();
        }
    }

    private static function post(
        bool $inbound,
        string $paymentMethod,
        float $amount,
        string $type,
        string $referenceType,
        ?int $referenceId,
        ?string $voucherNo,
        ?string $note
    ): ?AccountTransaction {
        if ($amount <= 0) {
            return null;
        }

        $account = self::resolveAccount($paymentMethod);

        if (! $account) {
            return null;
        }

        $account->increment('current_balance', $inbound ? $amount : -$amount);
        $account->refresh();

        return AccountTransaction::create([
            'branch_id' => $account->branch_id,
            'account_id' => $account->id,
            'type' => $type,
            'amount' => $amount,
            'balance_after' => $account->current_balance,
            'transaction_date' => now()->toDateString(),
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'voucher_no' => $voucherNo,
            'note' => $note,
            'user_id' => auth()->id(),
        ]);
    }

    /**
     * Resolve the active-branch account that funds this payment method.
     *
     * Never auto-creates an account: if the operator has not set one up, the
     * caller gets a validation error instead of a silent balance mismatch.
     */
    private static function resolveAccount(string $paymentMethod): ?Account
    {
        $method = PaymentMethods::normalize($paymentMethod);

        // Split/mixed payments are posted line by line by the caller.
        if ($paymentMethod === 'mixed') {
            return null;
        }

        $account = Account::where('type', $method)->where('status', 'active')->first();

        // Fall back to a shared (branch-less) account of the same type before failing.
        if (! $account) {
            $account = Account::withoutGlobalScopes()
                ->whereNull('branch_id')
                ->where('type', $method)
                ->where('status', 'active')
                ->first();
        }

        if (! $account) {
            throw ValidationException::withMessages([
                'payment_method' => "এই শাখায় '".PaymentMethods::label($method)."' ধরনের কোনো সক্রিয় অ্যাকাউন্ট নেই। প্রথমে অ্যাকাউন্টস মডিউল থেকে একটি অ্যাকাউন্ট তৈরি করুন।",
            ]);
        }

        return $account;
    }
}
