<?php

namespace App\Http\Controllers;

use App\Helpers\LedgerHelper;
use App\Helpers\PaymentMethods;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\ShopSetting;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseReturnController extends Controller
{
    public function index(Request $request)
    {
        $query = PurchaseReturn::with(['supplier', 'items.product'])->latest('return_date')->latest('id');

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->filled('from_date')) {
            $query->whereDate('return_date', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('return_date', '<=', $request->to_date);
        }

        $returns = $query->paginate(20)->withQueryString();
        $suppliers = Supplier::active()->orderBy('name')->get();
        $totalReturned = (float) PurchaseReturn::sum('total_amount');

        return view('purchases.returns.index', compact('returns', 'suppliers', 'totalReturned'));
    }

    public function create(Request $request)
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        $products = Product::with('unit')->active()->orderBy('name')->get();
        $autoNo = 'PR-'.date('ymd').'-'.rand(100, 999);

        $purchase = null;
        if ($request->filled('purchase_id')) {
            $purchase = Purchase::with('items.product')->find($request->purchase_id);
        }

        return view('purchases.returns.create', compact('suppliers', 'products', 'autoNo', 'purchase'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'return_no' => 'required|string|unique:purchase_returns,return_no',
            'return_date' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'purchase_id' => 'nullable|exists:purchases,id',
            'settlement_type' => 'required|in:due_deduction,cash_refund,partial',
            'payment_method' => 'nullable|string|'.PaymentMethods::rule(),
            'refund_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_cost' => 'required|numeric|min:0',
            'items.*.reason' => 'nullable|string|max:100',
        ]);

        $branchId = $this->activeBranchId();

        DB::transaction(function () use ($validated, $branchId) {
            $totalQuantity = 0.0;
            $totalAmount = 0.0;
            $lines = [];

            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $quantity = (float) $item['quantity'];
                $unitCost = (float) $item['unit_cost'];
                $lineTotal = $quantity * $unitCost;

                $totalQuantity += $quantity;
                $totalAmount += $lineTotal;

                $lines[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                    'reason' => $item['reason'] ?? null,
                ];
            }

            $refundAmount = (float) ($validated['refund_amount'] ?? 0);

            if ($refundAmount > $totalAmount) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'রিফান্ডের পরিমাণ মোট মূল্যের চেয়ে বেশি হতে পারে না।',
                ]);
            }

            $dueDeduction = $totalAmount - $refundAmount;

            // Settlement rules: due_deduction keeps the refund at 0, cash_refund
            // deducts no due, partial splits the two.
            if ($validated['settlement_type'] === 'due_deduction') {
                $refundAmount = 0.0;
                $dueDeduction = $totalAmount;
            } elseif ($validated['settlement_type'] === 'cash_refund') {
                $refundAmount = $totalAmount;
                $dueDeduction = 0.0;
            }

            $return = PurchaseReturn::create([
                'return_no' => $validated['return_no'],
                'return_date' => $validated['return_date'],
                'total_quantity' => $totalQuantity,
                'total_amount' => $totalAmount,
                'refund_amount' => $refundAmount,
                'due_deduction' => $dueDeduction,
                'settlement_type' => $validated['settlement_type'],
                'payment_method' => $validated['payment_method'] ?? 'cash',
                'notes' => $validated['notes'] ?? null,
                'branch_id' => $branchId,
                'supplier_id' => $validated['supplier_id'],
                'purchase_id' => $validated['purchase_id'] ?? null,
            ]);

            foreach ($lines as $line) {
                $line['return_id'] = $return->id;
                PurchaseReturnItem::create($line);

                // Returning goods to the supplier removes them from our shop floor.
                $stock = ProductStock::firstOrCreate(
                    ['product_id' => $line['product_id'], 'branch_id' => $branchId],
                    ['quantity' => 0]
                );

                if ((float) $stock->quantity < $line['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => "'".(Product::find($line['product_id'])?->name ?? 'পণ্য')
                            ."' এর পর্যাপ্ত স্টক নেই (বর্তমান: {$stock->quantity})।",
                    ]);
                }

                $stock->decrement('quantity', $line['quantity']);
            }

            // Reduce what we owe the supplier.
            if ($dueDeduction > 0) {
                Supplier::where('id', $validated['supplier_id'])
                    ->decrement('current_due', $dueDeduction);
            }

            // A cash refund comes back into the account.
            if ($refundAmount > 0) {
                LedgerHelper::postIn(
                    $validated['payment_method'] ?? 'cash',
                    $refundAmount,
                    'deposit',
                    'PurchaseReturn',
                    $return->id,
                    $return->return_no,
                    'মহাজন ফেরত (রিফান্ড)'
                );
            }
        });

        return redirect()->route('purchases.returns.index')->with('success', 'মহাজন ফেরত সফলভাবে সম্পন্ন হয়েছে!');
    }

    public function show(PurchaseReturn $return)
    {
        $return->load(['supplier', 'items.product.unit', 'purchase']);

        // The printable header partial needs the shop identity.
        $shop = $this->shopInfo();

        return view('purchases.returns.show', compact('return', 'shop'));
    }

    /**
     * @return array<string, mixed>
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

    public function destroy(PurchaseReturn $return)
    {
        DB::transaction(function () use ($return) {
            foreach ($return->items as $item) {
                ProductStock::firstOrCreate(
                    ['product_id' => $item->product_id, 'branch_id' => $return->branch_id],
                    ['quantity' => 0]
                )->increment('quantity', $item->quantity);
            }

            if ((float) $return->due_deduction > 0) {
                Supplier::where('id', $return->supplier_id)
                    ->increment('current_due', $return->due_deduction);
            }

            LedgerHelper::reverse('PurchaseReturn', $return->id);

            $return->items()->delete();
            $return->delete();
        });

        return redirect()->route('purchases.returns.index')->with('success', 'মহাজন ফেরত বাতিল ও স্টক ফেরত দেওয়া হয়েছে!');
    }

    private function activeBranchId(): ?int
    {
        return session('active_branch_id')
            ?? Branch::where('is_main', true)->value('id')
            ?? Branch::first()?->id;
    }
}
