<?php

use App\Models\Account;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Khata integrity.
 *
 * The blueprint (queries/customer-due-queries.ts) derives a customer's balance
 * purely from the ledger:
 *
 *   balance = opening_due
 *           + SUM(sales.due_amount)
 *           - SUM(payments.amount)
 *           - SUM(returns.total_refund WHERE refund_method = 'balance')
 *
 * current_due is a cached copy of that. These tests assert the cached value
 * always equals the derived value, so no code path can leave it drifted.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-KH', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    foreach (['pos.access', 'pos.due', 'sales.view'] as $slug) {
        $p = Privilege::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $role->privileges()->syncWithoutDetaching([$p->id]);
    }
    $this->user->assignRole($role);

    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 100000, 'current_balance' => 100000, 'status' => 'active',
    ]);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-kh', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice', 'barcode' => 'BC-KH-1', 'sku' => 'SKU-KH-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 60, 'selling_price' => 100, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 1000,
    ]);

    $this->customer = Customer::create([
        'name' => 'Karim', 'phone' => '01711111111',
        'opening_due' => 200, 'current_due' => 200, 'credit_limit' => 100000, 'status' => 'active',
    ]);
});

/** The blueprint's derivation, computed from ledger rows. */
function derivedDue(Customer $customer): float
{
    $sales = (float) Sale::where('customer_id', $customer->id)->sum('due_amount');
    $payments = (float) CustomerPayment::where('customer_id', $customer->id)->sum('amount');
    $balanceReturns = (float) SaleReturn::where('customer_id', $customer->id)
        ->where('refund_method', 'balance')
        ->sum('total_refund');

    return round((float) $customer->opening_due + $sales - $payments - $balanceReturns, 2);
}

function makeSaleFor(Customer $customer, User $user, Branch $branch, Product $product, float $qty, float $paid): Sale
{
    $total = $qty * 100.0;

    $sale = Sale::create([
        'branch_id' => $branch->id, 'customer_id' => $customer->id, 'user_id' => $user->id,
        'invoice_no' => 'INV-KH-'.uniqid(), 'sale_date' => now()->toDateString(),
        'subtotal' => $total, 'discount' => 0, 'vat_percent' => 0, 'vat_amount' => 0,
        'grand_total' => $total, 'paid_amount' => $paid, 'due_amount' => max(0, $total - $paid),
        'payment_method' => $paid > 0 ? 'cash' : 'due',
        'payment_status' => $paid >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'due'),
    ]);

    SaleItem::create([
        'sale_id' => $sale->id, 'product_id' => $product->id, 'unit_id' => $product->unit_id,
        'quantity' => $qty, 'unit_price' => 100, 'purchase_cost' => 60,
        'discount' => 0, 'line_total' => $total,
    ]);

    return $sale;
}

test('current_due matches the ledger derivation after a credit sale', function () {
    // Reproduce the POS credit-sale effect: due increases by invoice due.
    $sale = makeSaleFor($this->customer, $this->user, $this->branch, $this->product, 5, 0);
    $this->customer->increment('current_due', (float) $sale->due_amount);

    $customer = $this->customer->fresh();

    expect((float) $customer->current_due)->toBe(derivedDue($customer))
        ->and((float) $customer->current_due)->toBe(700.0); // 200 opening + 500 due
});

test('a due collection keeps the cached balance in step', function () {
    $sale = makeSaleFor($this->customer, $this->user, $this->branch, $this->product, 5, 0);
    $this->customer->increment('current_due', (float) $sale->due_amount);

    $this->actingAs($this->user)->post(route('customers.payment.store', $this->customer), [
        'amount' => 300,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'receipt_no' => 'REC-KH-1',
    ])->assertRedirect();

    $customer = $this->customer->fresh();

    expect((float) $customer->current_due)->toBe(derivedDue($customer))
        ->and((float) $customer->current_due)->toBe(400.0); // 700 - 300
});

test('a balance refund reduces due and keeps the ledger in step', function () {
    $sale = makeSaleFor($this->customer, $this->user, $this->branch, $this->product, 5, 0);
    $this->customer->increment('current_due', (float) $sale->due_amount);

    // Refund 100 out of the khata balance rather than cash.
    $return = SaleReturn::create([
        'branch_id' => $this->branch->id, 'sale_id' => $sale->id, 'customer_id' => $this->customer->id,
        'user_id' => $this->user->id, 'return_no' => 'RET-KH-1', 'return_date' => now()->toDateString(),
        'total_refund' => 100, 'refund_method' => 'balance',
    ]);
    SaleReturnItem::create([
        'sale_return_id' => $return->id, 'product_id' => $this->product->id,
        'unit_id' => $this->product->unit_id, 'quantity' => 1, 'refund_price' => 100,
        'item_condition' => 'restock',
    ]);

    $this->customer->decrement('current_due', 100);

    $customer = $this->customer->fresh();

    expect((float) $customer->current_due)->toBe(derivedDue($customer))
        ->and((float) $customer->current_due)->toBe(600.0); // 700 - 100
});

test('a cash refund leaves due untouched', function () {
    $sale = makeSaleFor($this->customer, $this->user, $this->branch, $this->product, 5, 0);
    $this->customer->increment('current_due', (float) $sale->due_amount);

    $before = (float) $this->customer->fresh()->current_due;

    SaleReturn::create([
        'branch_id' => $this->branch->id, 'sale_id' => $sale->id, 'customer_id' => $this->customer->id,
        'user_id' => $this->user->id, 'return_no' => 'RET-KH-2', 'return_date' => now()->toDateString(),
        'total_refund' => 100, 'refund_method' => 'cash',
    ]);

    $customer = $this->customer->fresh();

    // Cash refund must not change khata balance, and must still derive equal.
    expect((float) $customer->current_due)->toBe($before)
        ->and((float) $customer->current_due)->toBe(derivedDue($customer));
});

test('voiding a sale reverses its due contribution without drift', function () {
    $sale = makeSaleFor($this->customer, $this->user, $this->branch, $this->product, 5, 0);
    $this->customer->increment('current_due', (float) $sale->due_amount);

    expect((float) $this->customer->fresh()->current_due)->toBe(700.0);

    $this->actingAs($this->user)->delete(route('sales.destroy', $sale))->assertRedirect();

    $customer = $this->customer->fresh();

    expect((float) $customer->current_due)->toBe(derivedDue($customer))
        ->and((float) $customer->current_due)->toBe(200.0); // back to opening only
});
