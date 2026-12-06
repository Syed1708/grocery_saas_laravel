<?php

namespace App\Http\Controllers;

use App\Helpers\LedgerHelper;
use App\Helpers\PaymentMethods;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Partner;
use App\Models\PartnerRation;
use App\Models\PartnerRationItem;
use App\Models\PartnerTransaction;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ShopSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PartnerLedgerController extends Controller
{
    /**
     * Partner list with equity summary.
     */
    public function index()
    {
        $partners = Partner::withCount(['transactions', 'rations'])
            ->orderBy('name')
            ->paginate(15);

        $totalEquity = (float) Partner::sum('current_balance');
        $totalDrawings = (float) PartnerTransaction::where('type', '!=', 'capital_injection')->sum('amount');
        $totalCapital = (float) Partner::sum('opening_capital')
            + (float) PartnerTransaction::where('type', 'capital_injection')->sum('amount');
        $totalRations = (float) PartnerRation::sum('total_cost');

        return view('partners.index', compact(
            'partners', 'totalEquity', 'totalDrawings', 'totalCapital', 'totalRations'
        ));
    }

    public function create()
    {
        return view('partners.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:191|unique:partners,name',
            'relationship' => 'required|in:father,uncle,brother,self,other',
            'phone' => 'nullable|string|max:20',
            'nid_number' => 'nullable|string|max:50',
            'equity_percent' => 'nullable|numeric|min:0|max:100',
            'opening_capital' => 'nullable|numeric|min:0',
            'monthly_allowance' => 'nullable|numeric|min:0',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string',
        ]);

        $validated['opening_capital'] = (float) ($validated['opening_capital'] ?? 0);
        $validated['current_balance'] = $validated['opening_capital'];

        Partner::create($validated);

        return redirect()->route('partners.index')->with('success', 'নতুন পার্টনার সফলভাবে যুক্ত হয়েছেন!');
    }

    public function show(Partner $partner)
    {
        $partner->load(['transactions' => fn ($q) => $q->latest('transaction_date')->latest('id')->limit(50)]);

        $transactions = $partner->transactions()
            ->with('account')
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(20, ['*'], 'tx_page')
            ->withQueryString();

        $rations = $partner->rations()
            ->with('items.product')
            ->latest('ration_date')
            ->paginate(10, ['*'], 'ration_page')
            ->withQueryString();

        $accounts = Account::active()->get();
        $products = Product::with('unit')->active()->orderBy('name')->get();
        $nextVoucher = 'VCH-'.date('ymd').'-'.rand(100, 999);
        $nextRation = 'RAT-'.date('ymd').'-'.rand(100, 999);

        return view('partners.show', compact(
            'partner', 'transactions', 'rations', 'accounts', 'products', 'nextVoucher', 'nextRation'
        ));
    }

    public function edit(Partner $partner)
    {
        return view('partners.edit', compact('partner'));
    }

    public function update(Request $request, Partner $partner)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:191|unique:partners,name,'.$partner->id,
            'relationship' => 'required|in:father,uncle,brother,self,other',
            'phone' => 'nullable|string|max:20',
            'nid_number' => 'nullable|string|max:50',
            'equity_percent' => 'nullable|numeric|min:0|max:100',
            'opening_capital' => 'nullable|numeric|min:0',
            'monthly_allowance' => 'nullable|numeric|min:0',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string',
        ]);

        $partner->update($validated);
        $partner->recalculateBalance();

        return redirect()->route('partners.index')->with('success', 'পার্টনারের তথ্য আপডেট করা হয়েছে!');
    }

    public function destroy(Partner $partner)
    {
        if ($partner->transactions()->exists() || $partner->rations()->exists()) {
            return back()->with('error', 'এই পার্টনারের লেনদেন বা রেশন রয়েছে। আগে সেগুলো মুছে ফেলুন।');
        }

        $partner->delete();

        return redirect()->route('partners.index')->with('success', 'পার্টনার মুছে ফেলা হয়েছে!');
    }

    /**
     * Record a drawing / capital injection / household bill / profit distribution.
     *
     * Every movement except capital injection takes money OUT of the chosen
     * account; capital injection puts money IN.
     */
    public function storeTransaction(Request $request, Partner $partner)
    {
        $validated = $request->validate([
            'type' => 'required|in:cash_drawing,bank_drawing,capital_injection,household_expense,profit_distribution',
            'amount' => 'required|numeric|gt:0',
            'transaction_date' => 'required|date',
            'payment_method' => 'required|string|'.PaymentMethods::rule(),
            'account_id' => 'nullable|exists:accounts,id',
            'voucher_no' => 'required|string|unique:partner_transactions,voucher_no',
            'purpose' => 'nullable|string|max:191',
            'notes' => 'nullable|string',
        ]);

        $isInjection = $validated['type'] === 'capital_injection';
        $accountId = $validated['account_id'] ?? null;

        // A drawing takes real money out of a real account. Refuse it up front
        // when the account cannot cover it, rather than driving the balance
        // negative (blueprint: "অপর্যাপ্ত ব্যালেন্স").
        if (! $isInjection) {
            $fundingAccount = $accountId
                ? Account::find($accountId)
                : $this->accountForMethod($validated['payment_method']);

            if ($fundingAccount && (float) $fundingAccount->current_balance < (float) $validated['amount']) {
                return back()->withInput()->with(
                    'error',
                    "অপর্যাপ্ত ব্যালেন্স: {$fundingAccount->name} অ্যাকাউন্টে আছে ৳"
                        .number_format((float) $fundingAccount->current_balance, 2).'।'
                );
            }
        }

        DB::transaction(function () use ($validated, $partner, $isInjection, $accountId) {
            $transaction = PartnerTransaction::create([
                'partner_id' => $partner->id,
                'branch_id' => $accountId
                    ? Account::find($accountId)?->branch_id
                    : $this->activeBranchId(),
                'account_id' => $accountId,
                'voucher_no' => $validated['voucher_no'],
                'type' => $validated['type'],
                'amount' => $validated['amount'],
                'transaction_date' => $validated['transaction_date'],
                'payment_method' => $validated['payment_method'],
                'purpose' => $validated['purpose'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($isInjection) {
                LedgerHelper::postIn(
                    $validated['payment_method'],
                    (float) $validated['amount'],
                    'income',
                    'PartnerTransaction',
                    $transaction->id,
                    $validated['voucher_no'],
                    'পার্টনার মূলধন জমা'
                );
            } else {
                LedgerHelper::postOut(
                    $validated['payment_method'],
                    (float) $validated['amount'],
                    'expense',
                    'PartnerTransaction',
                    $transaction->id,
                    $validated['voucher_no'],
                    'পারিবারিক খরচ / উত্তোলন'
                );
            }

            $partner->recalculateBalance();
        });

        return back()->with('success', 'লেনদেন সফলভাবে সংরক্ষণ করা হয়েছে!');
    }

    /**
     * Remove a partner movement and undo its account effect.
     */
    public function destroyTransaction(PartnerTransaction $transaction)
    {
        DB::transaction(function () use ($transaction) {
            $partner = $transaction->partner;

            LedgerHelper::reverse('PartnerTransaction', $transaction->id);

            $transaction->delete();

            $partner?->recalculateBalance();
        });

        return back()->with('success', 'লেনদেন মুছে ফেলা হয়েছে!');
    }

    /**
     * Home groceries taken by a partner, valued at purchase cost.
     */
    public function storeRation(Request $request, Partner $partner)
    {
        $validated = $request->validate([
            'ration_date' => 'required|date',
            'ration_no' => 'required|string|unique:partner_rations,ration_no',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0',
            'notes' => 'nullable|string',
        ]);

        $branchId = $this->activeBranchId();

        DB::transaction(function () use ($validated, $partner, $branchId) {
            $totalCost = 0.0;
            $lines = [];

            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $quantity = (float) $item['quantity'];

                // Guard stock: never let a ration take more than the branch holds.
                $stock = ProductStock::where('product_id', $product->id)
                    ->where('branch_id', $branchId)
                    ->first();

                if (! $stock || (float) $stock->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "'{$product->name}' এর পর্যাপ্ত স্টক নেই (বর্তমান: "
                            .($stock ? $stock->quantity : 0).')',
                    ]);
                }

                // Always value at the DB purchase cost, never a client-supplied price.
                $unitCost = (float) $product->purchase_price;
                $lineTotal = $unitCost * $quantity;
                $totalCost += $lineTotal;

                $lines[] = [
                    'product_id' => $product->id,
                    'unit_id' => $product->unit_id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                ];
            }

            $ration = PartnerRation::create([
                'partner_id' => $partner->id,
                'branch_id' => $branchId,
                'ration_no' => $validated['ration_no'],
                'ration_date' => $validated['ration_date'],
                'total_cost' => $totalCost,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $line['ration_id'] = $ration->id;
                PartnerRationItem::create($line);

                // Atomic guard: only decrement when the row still has enough, so
                // a concurrent sale cannot leave stock negative between the
                // earlier check and this write.
                $affected = ProductStock::where('product_id', $line['product_id'])
                    ->where('branch_id', $branchId)
                    ->where('quantity', '>=', $line['quantity'])
                    ->decrement('quantity', $line['quantity']);

                if ($affected === 0) {
                    throw ValidationException::withMessages([
                        'items' => 'স্টক পর্যাপ্ত নয় — অন্য একটি লেনদেন একই সময়ে স্টক কমিয়েছে।',
                    ]);
                }
            }

            $partner->recalculateBalance();
        });

        return back()->with('success', 'পারিবারিক বাজার (রেশন) সফলভাবে এন্ট্রি করা হয়েছে!');
    }

    /**
     * Delete a ration and restore its stock to the branch.
     */
    public function destroyRation(PartnerRation $ration)
    {
        DB::transaction(function () use ($ration) {
            $partner = $ration->partner;

            foreach ($ration->items as $item) {
                ProductStock::where('product_id', $item->product_id)
                    ->where('branch_id', $ration->branch_id)
                    ->increment('quantity', $item->quantity);
            }

            $ration->items()->delete();
            $ration->delete();

            $partner?->recalculateBalance();
        });

        return back()->with('success', 'রেশন মুছে স্টক ফেরত দেওয়া হয়েছে!');
    }

    /**
     * Printable voucher for a single partner movement (drawing, injection,
     * household bill, profit distribution).
     */
    public function voucher(PartnerTransaction $transaction)
    {
        $transaction->load(['partner', 'account', 'branch']);

        return view('partners.voucher', [
            'transaction' => $transaction,
            'partner' => $transaction->partner,
            'shop' => $this->shopInfo(),
        ]);
    }

    /**
     * Printable invoice for a single home-grocery ration.
     */
    public function rationInvoice(PartnerRation $ration)
    {
        $ration->load(['partner', 'items.product.unit', 'branch']);

        return view('partners.ration', [
            'ration' => $ration,
            'partner' => $ration->partner,
            'shop' => $this->shopInfo(),
        ]);
    }

    /**
     * Printable statement covering every movement and ration for one partner.
     */
    public function statement(Partner $partner)
    {
        $transactions = $partner->transactions()
            ->with('account')
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $rations = $partner->rations()
            ->with('items.product.unit')
            ->orderBy('ration_date')
            ->orderBy('id')
            ->get();

        $totalInjected = (float) $transactions->where('type', 'capital_injection')->sum('amount');
        $totalDrawn = (float) $transactions->where('type', '!=', 'capital_injection')->sum('amount');
        $totalRations = (float) $rations->sum('total_cost');

        return view('partners.statement', [
            'partner' => $partner,
            'transactions' => $transactions,
            'rations' => $rations,
            'totalInjected' => $totalInjected,
            'totalDrawn' => $totalDrawn,
            'totalRations' => $totalRations,
            'shop' => $this->shopInfo(),
        ]);
    }

    /**
     * Shop identity for printable documents.
     *
     * @return array<string, string>
     */
    private function shopInfo(): array
    {
        return [
            'name' => ShopSetting::get('shop_name', 'মেসার্স মদিনা জেনারেল স্টোর'),
            'name_en' => ShopSetting::get('shop_name_en', 'Madina General Store'),
            'address' => ShopSetting::get('address', 'দোকান নং ১২, কাওরান বাজার, ঢাকা'),
            'phone' => ShopSetting::get('phone', '01712345678'),
            'print_time' => now()->format('d M, Y h:i A'),
        ];
    }

    private function activeBranchId(): ?int
    {
        return session('active_branch_id')
            ?? Branch::where('is_main', true)->value('id')
            ?? Branch::first()?->id;
    }

    /**
     * The account that would fund a payment method, used to pre-check a drawing.
     */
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
