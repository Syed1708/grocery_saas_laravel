<?php

use App\Models\Account;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The blueprint refuses to void a sale that already has returns against it
 * (sale-actions.ts: "এই চালানের বিপরীতে ইতিমধ্যে সেলস রিটার্ন সম্পন্ন করা হয়েছে").
 * Voiding such a sale would delete the invoice while its return rows and the
 * restocked goods remain, silently corrupting stock and the khata.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-VD', 'is_main' => true, 'status' => 'active',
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
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-vd', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice', 'barcode' => 'BC-VD-1', 'sku' => 'SKU-VD-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 60, 'selling_price' => 100, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 100,
    ]);

    $this->customer = Customer::create([
        'name' => 'Karim', 'phone' => '01733333333', 'opening_due' => 0, 'current_due' => 0,
        'credit_limit' => 100000, 'status' => 'active',
    ]);

    $this->sale = Sale::create([
        'branch_id' => $this->branch->id, 'customer_id' => $this->customer->id, 'user_id' => $this->user->id,
        'invoice_no' => 'INV-VD-1', 'sale_date' => now()->toDateString(),
        'subtotal' => 500, 'discount' => 0, 'vat_percent' => 0, 'vat_amount' => 0,
        'grand_total' => 500, 'paid_amount' => 500, 'due_amount' => 0,
        'payment_method' => 'cash', 'payment_status' => 'paid',
    ]);

    SaleItem::create([
        'sale_id' => $this->sale->id, 'product_id' => $this->product->id,
        'unit_id' => $this->product->unit_id, 'quantity' => 5, 'unit_price' => 100,
        'purchase_cost' => 60, 'discount' => 0, 'line_total' => 500,
    ]);
});

test('voiding a sale that has returns is refused', function () {
    $return = SaleReturn::create([
        'branch_id' => $this->branch->id, 'sale_id' => $this->sale->id,
        'customer_id' => $this->customer->id, 'user_id' => $this->user->id,
        'return_no' => 'RET-VD-1', 'return_date' => now()->toDateString(),
        'total_refund' => 100, 'refund_method' => 'cash',
    ]);
    SaleReturnItem::create([
        'sale_return_id' => $return->id, 'product_id' => $this->product->id,
        'unit_id' => $this->product->unit_id, 'quantity' => 1, 'refund_price' => 100,
        'item_condition' => 'restock',
    ]);

    $this->actingAs($this->user)
        ->delete(route('sales.destroy', $this->sale))
        ->assertRedirect();

    // The sale must survive: its return rows would otherwise be orphaned.
    expect(Sale::find($this->sale->id))->not->toBeNull();
    expect(SaleReturn::where('sale_id', $this->sale->id)->exists())->toBeTrue();
});

test('voiding a sale without returns still works', function () {
    $this->actingAs($this->user)
        ->delete(route('sales.destroy', $this->sale))
        ->assertRedirect(route('sales.index'));

    expect(Sale::find($this->sale->id))->toBeNull();
});
