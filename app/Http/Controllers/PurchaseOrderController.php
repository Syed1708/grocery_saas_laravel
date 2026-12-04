<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ShopSetting;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    public function index(Request $request)
    {
        $query = PurchaseOrder::with(['supplier', 'items.product'])->latest('order_date')->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where('order_no', 'like', "%{$s}%");
        }

        $orders = $query->paginate(20)->withQueryString();
        $suppliers = Supplier::active()->orderBy('name')->get();

        return view('purchases.orders.index', compact('orders', 'suppliers'));
    }

    public function create()
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        $products = Product::with('unit')->active()->orderBy('name')->get();
        $autoNo = 'PO-'.date('ymd').'-'.rand(100, 999);

        return view('purchases.orders.create', compact('suppliers', 'products', 'autoNo'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_no' => 'required|string|unique:purchase_orders,order_no',
            'order_date' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'status' => 'required|in:draft,sent_to_sr',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_cost' => 'required|numeric|min:0',
        ]);

        $branchId = $this->activeBranchId();

        DB::transaction(function () use ($validated, $branchId) {
            $estimatedTotal = 0.0;
            $lines = [];

            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $quantity = (float) $item['quantity'];
                $unitCost = (float) $item['unit_cost'];
                $lineTotal = $quantity * $unitCost;

                $estimatedTotal += $lineTotal;

                // Snapshot the stock at order time so the buyer sees what is on hand.
                $stock = ProductStock::where('product_id', $product->id)
                    ->where('branch_id', $branchId)
                    ->value('quantity') ?? 0;

                $lines[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                    'current_stock' => $stock,
                ];
            }

            $order = PurchaseOrder::create([
                'order_no' => $validated['order_no'],
                'order_date' => $validated['order_date'],
                'status' => $validated['status'],
                'total_items' => count($lines),
                'estimated_total' => $estimatedTotal,
                'notes' => $validated['notes'] ?? null,
                'supplier_id' => $validated['supplier_id'],
                'branch_id' => $branchId,
            ]);

            foreach ($lines as $line) {
                $line['order_id'] = $order->id;
                PurchaseOrderItem::create($line);
            }
        });

        return redirect()->route('purchases.orders.index')->with('success', 'ক্রয় অর্ডার সফলভাবে তৈরি হয়েছে!');
    }

    public function show(PurchaseOrder $order)
    {
        $order->load(['supplier', 'items.product.unit']);

        // The printable header partial needs the shop identity.
        $shop = $this->shopInfo();

        return view('purchases.orders.show', compact('order', 'shop'));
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

    public function updateStatus(Request $request, PurchaseOrder $order)
    {
        $validated = $request->validate([
            'status' => 'required|in:draft,sent_to_sr,converted,cancelled',
        ]);

        $order->update(['status' => $validated['status']]);

        return back()->with('success', 'অর্ডারের স্ট্যাটাস আপডেট করা হয়েছে!');
    }

    public function destroy(PurchaseOrder $order)
    {
        $order->items()->delete();
        $order->delete();

        return redirect()->route('purchases.orders.index')->with('success', 'ক্রয় অর্ডার মুছে ফেলা হয়েছে!');
    }

    private function activeBranchId(): ?int
    {
        return session('active_branch_id')
            ?? Branch::where('is_main', true)->value('id')
            ?? Branch::first()?->id;
    }
}
