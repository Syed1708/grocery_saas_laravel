<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\StockWastage;
use App\Models\StockWastageItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferController extends Controller
{
    public function index(Request $request)
    {
        $branchId = $this->activeBranchId();

        $query = StockTransfer::with(['fromBranch', 'toBranch', 'items.product'])
            ->forBranch($branchId)
            ->latest('dispatch_date')
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('direction')) {
            if ($request->direction === 'sent') {
                $query->where('from_branch_id', $branchId);
            } elseif ($request->direction === 'received') {
                $query->where('to_branch_id', $branchId);
            }
        }

        $transfers = $query->paginate(20)->withQueryString();
        $branches = Branch::where('status', 'active')->orderBy('name')->get();

        return view('stock.transfers', compact('transfers', 'branches'));
    }

    public function create()
    {
        $branches = Branch::where('status', 'active')->orderBy('name')->get();
        $products = Product::with('unit')->active()->orderBy('name')->get();
        $autoNo = 'TR-'.date('ymd').'-'.rand(100, 999);

        return view('stock.transfer_create', compact('branches', 'products', 'autoNo'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'transfer_no' => 'required|string|unique:stock_transfers,transfer_no',
            'dispatch_date' => 'required|date',
            'to_branch_id' => 'required|exists:branches,id',
            'driver_name' => 'nullable|string|max:100',
            'driver_phone' => 'nullable|string|max:20',
            'vehicle_no' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0',
        ]);

        $fromBranchId = $this->activeBranchId();

        if ((int) $validated['to_branch_id'] === (int) $fromBranchId) {
            throw ValidationException::withMessages([
                'to_branch_id' => 'একই শাখায় স্টক ট্রান্সফার করা সম্ভব নয়।',
            ]);
        }

        DB::transaction(function () use ($validated, $fromBranchId) {
            $totalQuantity = 0.0;
            $totalCost = 0.0;
            $merged = $this->mergeLines($validated['items']);

            $lines = [];

            foreach ($merged as $productId => $quantity) {
                $product = Product::findOrFail($productId);

                $stock = ProductStock::where('product_id', $product->id)
                    ->where('branch_id', $fromBranchId)
                    ->first();

                if (! $stock || (float) $stock->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "'{$product->name}' এর উৎস শাখায় পর্যাপ্ত স্টক নেই (বর্তমান: "
                            .($stock ? $stock->quantity : 0).')',
                    ]);
                }

                // Value at the DB cost, never the client's number.
                $unitCost = (float) $product->purchase_price;
                $lineCost = $unitCost * $quantity;

                $totalQuantity += $quantity;
                $totalCost += $lineCost;

                $lines[] = [
                    'product_id' => $product->id,
                    'quantity_sent' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_cost' => $lineCost,
                ];
            }

            $transfer = StockTransfer::create([
                'transfer_no' => $validated['transfer_no'],
                'dispatch_date' => $validated['dispatch_date'],
                'status' => 'dispatched',
                'total_items' => count($lines),
                'total_quantity' => $totalQuantity,
                'total_cost' => $totalCost,
                'driver_name' => $validated['driver_name'] ?? null,
                'driver_phone' => $validated['driver_phone'] ?? null,
                'vehicle_no' => $validated['vehicle_no'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $validated['to_branch_id'],
            ]);

            foreach ($lines as $line) {
                $line['transfer_id'] = $transfer->id;
                StockTransferItem::create($line);

                // Dispatch leaves the source branch immediately.
                ProductStock::where('product_id', $line['product_id'])
                    ->where('branch_id', $fromBranchId)
                    ->decrement('quantity', $line['quantity_sent']);
            }
        });

        return redirect()->route('stock-transfers.index')->with('success', 'স্টক ট্রান্সফার সফলভাবে ডিসপ্যাচ করা হয়েছে!');
    }

    public function show(StockTransfer $transfer)
    {
        $transfer->load(['fromBranch', 'toBranch', 'items.product.unit']);

        return view('stock.transfer_show', compact('transfer'));
    }

    /**
     * Confirm receipt at the destination.
     *
     * Every line must reconcile: received + damaged === sent.
     */
    public function receive(Request $request, StockTransfer $transfer)
    {
        if ($transfer->status !== 'dispatched') {
            return back()->with('error', 'শুধুমাত্র ডিসপ্যাচড ট্রান্সফার গ্রহণ করা যায়।');
        }

        $validated = $request->validate([
            'receive_date' => 'required|date',
            'items' => 'required|array',
            'items.*.id' => 'required|exists:stock_transfer_items,id',
            'items.*.quantity_received' => 'required|numeric|min:0',
            'items.*.transit_damage' => 'nullable|numeric|min:0',
        ]);

        DB::transaction(function () use ($validated, $transfer) {
            foreach ($validated['items'] as $line) {
                $item = StockTransferItem::where('transfer_id', $transfer->id)
                    ->findOrFail($line['id']);

                $received = (float) $line['quantity_received'];
                $damaged = (float) ($line['transit_damage'] ?? 0);
                $sent = (float) $item->quantity_sent;

                // Hard reconciliation rule from the reference implementation.
                if (abs(($received + $damaged) - $sent) > 0.009) {
                    throw ValidationException::withMessages([
                        'items' => "'{$item->product?->name}': প্রেরিত {$sent}, গৃহীত {$received} + ক্ষত {$damaged} মিলছে না।",
                    ]);
                }

                $item->update([
                    'quantity_received' => $received,
                    'transit_damage' => $damaged,
                ]);

                if ($received > 0) {
                    ProductStock::firstOrCreate(
                        ['product_id' => $item->product_id, 'branch_id' => $transfer->to_branch_id],
                        ['quantity' => 0]
                    )->increment('quantity', $received);
                }

                // Transit damage is destroyed in transit: log it as a wastage at the
                // destination so the loss is visible and counted in P&L.
                if ($damaged > 0) {
                    $this->logTransitDamage($transfer, $item, $damaged);
                }
            }

            $transfer->update([
                'status' => 'completed',
                'receive_date' => $validated['receive_date'],
            ]);
        });

        return redirect()->route('stock-transfers.show', $transfer)
            ->with('success', 'ট্রান্সফার সফলভাবে গ্রহণ ও মিলানো হয়েছে!');
    }

    /**
     * Cancel a dispatched transfer and roll the stock back to the source branch.
     */
    public function cancel(StockTransfer $transfer)
    {
        if ($transfer->status !== 'dispatched') {
            return back()->with('error', 'শুধুমাত্র ডিসপ্যাচড ট্রান্সফার বাতিল করা যায়।');
        }

        DB::transaction(function () use ($transfer) {
            foreach ($transfer->items as $item) {
                ProductStock::firstOrCreate(
                    ['product_id' => $item->product_id, 'branch_id' => $transfer->from_branch_id],
                    ['quantity' => 0]
                )->increment('quantity', $item->quantity_sent);
            }

            $transfer->update(['status' => 'cancelled']);
        });

        return redirect()->route('stock-transfers.index')->with('success', 'ট্রান্সফার বাতিল ও স্টক ফেরত দেওয়া হয়েছে!');
    }

    /**
     * Record in-transit damage as a destination-branch wastage entry.
     */
    private function logTransitDamage(StockTransfer $transfer, StockTransferItem $item, float $damaged): void
    {
        $wastage = StockWastage::create([
            'wastage_no' => 'WST-TR-'.$transfer->transfer_no.'-'.$item->id,
            'date' => now()->toDateString(),
            'total_quantity' => $damaged,
            'total_cost' => $damaged * (float) $item->unit_cost,
            'reason' => 'broken_damaged',
            'notes' => "In-transit damage on transfer {$transfer->transfer_no}",
            'branch_id' => $transfer->to_branch_id,
        ]);

        StockWastageItem::create([
            'wastage_id' => $wastage->id,
            'product_id' => $item->product_id,
            'quantity' => $damaged,
            'unit_cost' => (float) $item->unit_cost,
            'line_cost' => $damaged * (float) $item->unit_cost,
            'reason' => 'broken_damaged',
        ]);
    }

    /**
     * Collapse duplicate product lines by summing quantities.
     *
     * @param  array<int, array{product_id: int|string, quantity: int|string}>  $items
     * @return array<int, float>
     */
    private function mergeLines(array $items): array
    {
        $merged = [];

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $quantity = (float) $item['quantity'];

            $merged[$productId] = ($merged[$productId] ?? 0) + $quantity;
        }

        return $merged;
    }

    private function activeBranchId(): ?int
    {
        return session('active_branch_id')
            ?? Branch::where('is_main', true)->value('id')
            ?? Branch::first()?->id;
    }
}
