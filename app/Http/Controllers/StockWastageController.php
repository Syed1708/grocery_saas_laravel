<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockWastage;
use App\Models\StockWastageItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockWastageController extends Controller
{
    public function index(Request $request)
    {
        $query = StockWastage::with(['items.product'])->latest('date')->latest('id');

        if ($request->filled('reason')) {
            $query->where('reason', $request->reason);
        }

        if ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->to_date);
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where('wastage_no', 'like', "%{$s}%");
        }

        $wastages = $query->paginate(20)->withQueryString();

        $totalLoss = (float) StockWastage::sum('total_cost');
        $lossThisMonth = (float) StockWastage::whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->sum('total_cost');

        return view('stock.wastages', compact('wastages', 'totalLoss', 'lossThisMonth'));
    }

    public function create()
    {
        $products = Product::with('unit')->active()->orderBy('name')->get();
        $autoNo = 'WST-'.date('ymd').'-'.rand(100, 999);

        return view('stock.wastage_create', compact('products', 'autoNo'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'wastage_no' => 'required|string|unique:stock_wastages,wastage_no',
            'date' => 'required|date',
            'reason' => 'required|in:rotten_perishable,broken_damaged,expired_no_return,pest_damage,internal_store_use,other',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0',
        ]);

        $branchId = $this->activeBranchId();

        DB::transaction(function () use ($validated, $branchId) {
            $totalQuantity = 0.0;
            $totalCost = 0.0;
            $lines = [];

            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $quantity = (float) $item['quantity'];

                // Never let a wastage entry take more than the branch actually holds.
                $stock = ProductStock::where('product_id', $product->id)
                    ->where('branch_id', $branchId)
                    ->first();

                if (! $stock || (float) $stock->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "'{$product->name}' এর পর্যাপ্ত স্টক নেই (বর্তমান: "
                            .($stock ? $stock->quantity : 0).')',
                    ]);
                }

                // Value the loss at the DB purchase cost, never a client-supplied price.
                $unitCost = (float) $product->purchase_price;
                $lineCost = $unitCost * $quantity;

                $totalQuantity += $quantity;
                $totalCost += $lineCost;

                $lines[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_cost' => $lineCost,
                    'reason' => $validated['reason'],
                ];
            }

            $wastage = StockWastage::create([
                'wastage_no' => $validated['wastage_no'],
                'date' => $validated['date'],
                'total_quantity' => $totalQuantity,
                'total_cost' => $totalCost,
                'reason' => $validated['reason'],
                'notes' => $validated['notes'] ?? null,
                'branch_id' => $branchId,
            ]);

            foreach ($lines as $line) {
                $line['wastage_id'] = $wastage->id;
                StockWastageItem::create($line);

                ProductStock::where('product_id', $line['product_id'])
                    ->where('branch_id', $branchId)
                    ->decrement('quantity', $line['quantity']);
            }
        });

        return redirect()->route('wastages.index')->with('success', 'স্টক ক্ষতি (ওয়েস্টেজ) সফলভাবে এন্ট্রি করা হয়েছে!');
    }

    public function show(StockWastage $wastage)
    {
        $wastage->load(['items.product.unit']);

        return view('stock.wastage_show', compact('wastage'));
    }

    public function destroy(StockWastage $wastage)
    {
        DB::transaction(function () use ($wastage) {
            // Restore the stock that this wastage had written off.
            foreach ($wastage->items as $item) {
                ProductStock::firstOrCreate(
                    ['product_id' => $item->product_id, 'branch_id' => $wastage->branch_id],
                    ['quantity' => 0]
                )->increment('quantity', $item->quantity);
            }

            $wastage->items()->delete();
            $wastage->delete();
        });

        return redirect()->route('wastages.index')->with('success', 'ওয়েস্টেজ মুছে স্টক ফেরত দেওয়া হয়েছে!');
    }

    private function activeBranchId(): ?int
    {
        return session('active_branch_id')
            ?? Branch::where('is_main', true)->value('id')
            ?? Branch::first()?->id;
    }
}
