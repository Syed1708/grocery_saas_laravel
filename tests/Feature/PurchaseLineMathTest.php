<?php

use App\Models\Account;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Purchase line math, pinned to the blueprint (purchase-actions.ts):
 *
 *   netQty   = max(0, billedQuantity - damagedQuantity - missingQuantity)
 *   lineTotal= netQty * unitCost - commission
 *   subtotal = SUM(lineTotal)
 *   grandTotal = max(0, subtotal - discount) + transport + vat
 *
 * Critically, stock must increase by netQty only: goods that arrived damaged or
 * short were never sellable and must not inflate inventory.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-PU', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
    $this->user->assignRole($role);

    Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 100000, 'current_balance' => 100000, 'status' => 'active',
    ]);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-pu', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice', 'barcode' => 'BC-PU-1', 'sku' => 'SKU-PU-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 50, 'selling_price' => 80, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 10,
    ]);

    $this->supplier = Supplier::create([
        'name' => 'Haji Enterprise', 'phone' => '01766666666',
        'opening_due' => 0, 'current_due' => 0, 'status' => 'active',
    ]);
});

test('damaged and missing quantity are excluded from cost and stock', function () {
    $this->actingAs($this->user)->post(route('purchases.store'), [
        'supplier_id' => $this->supplier->id,
        'chalan_no' => 'CHAL-PU-1',
        'purchase_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'paid_amount' => 0,
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 100,   // billed
            'billed_quantity' => 100,
            'damaged_quantity' => 5,
            'missing_quantity' => 3,
            'unit_cost' => 50,
            'commission' => 0,
        ]],
    ])->assertRedirect(route('purchases.index'));

    $purchase = Purchase::latest('id')->firstOrFail();

    // netQty = 100 - 5 - 3 = 92 -> subtotal 4600
    expect((float) $purchase->subtotal)->toBe(4600.0)
        ->and((float) $purchase->grand_total)->toBe(4600.0);

    // Stock must rise by 92, not 100.
    expect((float) ProductStock::where('product_id', $this->product->id)
        ->where('branch_id', $this->branch->id)->value('quantity'))->toBe(102.0);

    // Supplier owes for the net billed amount only.
    expect((float) $this->supplier->fresh()->current_due)->toBe(4600.0);
});

test('commission reduces the line total', function () {
    $this->actingAs($this->user)->post(route('purchases.store'), [
        'supplier_id' => $this->supplier->id,
        'chalan_no' => 'CHAL-PU-2',
        'purchase_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'paid_amount' => 0,
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_cost' => 50,
            'commission' => 100,
        ]],
    ])->assertRedirect(route('purchases.index'));

    $purchase = Purchase::latest('id')->firstOrFail();

    // 10 * 50 - 100 = 400
    expect((float) $purchase->subtotal)->toBe(400.0);
});

test('discount, transport and vat compose like the blueprint', function () {
    $this->actingAs($this->user)->post(route('purchases.store'), [
        'supplier_id' => $this->supplier->id,
        'chalan_no' => 'CHAL-PU-3',
        'purchase_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'paid_amount' => 1000,
        'discount' => 100,
        'transport_cost' => 200,
        'vat_percent' => 5,
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 20,
            'unit_cost' => 50,
        ]],
    ])->assertRedirect(route('purchases.index'));

    $purchase = Purchase::latest('id')->firstOrFail();

    // subtotal 1000, base 900, vat 45, + transport 200 => 1145
    expect((float) $purchase->subtotal)->toBe(1000.0)
        ->and((float) $purchase->vat_amount)->toBe(45.0)
        ->and((float) $purchase->grand_total)->toBe(1145.0)
        ->and((float) $purchase->due_amount)->toBe(145.0)
        ->and($purchase->payment_status)->toBe('partial');
});

test('editing a purchase reverses old stock and applies the new net quantity', function () {
    $this->actingAs($this->user)->post(route('purchases.store'), [
        'supplier_id' => $this->supplier->id,
        'chalan_no' => 'CHAL-PU-4',
        'purchase_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'paid_amount' => 0,
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_cost' => 50,
        ]],
    ])->assertRedirect();

    $purchase = Purchase::latest('id')->firstOrFail();

    $this->actingAs($this->user)->put(route('purchases.update', $purchase), [
        'supplier_id' => $this->supplier->id,
        'chalan_no' => 'CHAL-PU-4',
        'purchase_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'paid_amount' => 0,
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 20,
            'billed_quantity' => 20,
            'damaged_quantity' => 4,
            'missing_quantity' => 0,
            'unit_cost' => 50,
        ]],
    ])->assertRedirect();

    // net 16 -> stock 10 + 16 = 26
    expect((float) ProductStock::where('product_id', $this->product->id)
        ->where('branch_id', $this->branch->id)->value('quantity'))->toBe(26.0);

    expect((float) $purchase->fresh()->subtotal)->toBe(800.0);
});
