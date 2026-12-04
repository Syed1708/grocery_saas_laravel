<?php

namespace App\Http\Controllers;

use App\Helpers\LedgerHelper;
use App\Helpers\PaymentMethods;
use App\Models\Account;
use App\Models\Branch;
use App\Models\OwnerTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerTransactionController extends Controller
{
    public function index()
    {
        $transactions = OwnerTransaction::with('branch')->latest('transaction_date')->paginate(15);

        $totalCapital = OwnerTransaction::capital()->sum('amount');
        $totalDrawing = OwnerTransaction::drawing()->sum('amount');
        $netEquity = $totalCapital - $totalDrawing;

        $branches = Branch::active()->get();

        return view('equity.index', compact('transactions', 'totalCapital', 'totalDrawing', 'netEquity', 'branches'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:capital,drawing',
            'transaction_date' => 'required|date',
            'amount' => 'required|numeric|gt:0',
            'payment_method' => 'required|string|'.PaymentMethods::rule(),
            'reference' => 'nullable|string|max:100',
            'purpose' => 'nullable|string|max:191',
            'branch_id' => 'nullable|exists:branches,id',
            'notes' => 'nullable|string',
        ]);

        // A drawing takes money out of a real account; refuse it up front when
        // the account cannot cover it rather than posting a negative balance.
        if ($validated['type'] === 'drawing') {
            $account = $this->accountForMethod($validated['payment_method']);

            if ($account && (float) $account->current_balance < (float) $validated['amount']) {
                return back()->withInput()->with(
                    'error',
                    "অপর্যাপ্ত ব্যালেন্স: {$account->name} অ্যাকাউন্টে আছে ৳"
                        .number_format((float) $account->current_balance, 2).'।'
                );
            }
        }

        DB::transaction(function () use ($validated) {
            $equity = OwnerTransaction::create($validated);

            // Capital and drawings are real cash movements, so they belong in the
            // account ledger exactly like sales and expenses.
            if ($validated['type'] === 'capital') {
                LedgerHelper::postIn(
                    $validated['payment_method'],
                    (float) $validated['amount'],
                    'deposit',
                    'Equity',
                    $equity->id,
                    $validated['reference'] ?? null,
                    'মূলধন জমা (Owner capital)'
                );
            } else {
                LedgerHelper::postOut(
                    $validated['payment_method'],
                    (float) $validated['amount'],
                    'withdraw',
                    'Equity',
                    $equity->id,
                    $validated['reference'] ?? null,
                    'ব্যক্তিগত উত্তোলন (Owner drawing)'
                );
            }
        });

        $msg = $validated['type'] === 'capital'
            ? 'নতুন মূলধন সফলভাবে যুক্ত করা হয়েছে!'
            : 'ব্যক্তিগত উত্তোলন সফলভাবে এন্ট্রি করা হয়েছে!';

        return back()->with('success', $msg);
    }

    public function destroy(OwnerTransaction $transaction)
    {
        DB::transaction(function () use ($transaction) {
            LedgerHelper::reverse('Equity', $transaction->id);
            $transaction->delete();
        });

        return back()->with('success', 'লেনদেনটি সফলভাবে মুছে ফেলা হয়েছে!');
    }

    private function accountForMethod(string $paymentMethod): ?Account
    {
        $type = PaymentMethods::normalize($paymentMethod);

        return Account::where('type', $type)->where('status', 'active')->first()
            ?? Account::withoutGlobalScopes()
                ->whereNull('branch_id')
                ->where('type', $type)
                ->where('status', 'active')
                ->first();
    }
}
