<?php

use App\Models\Account;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The blueprint recomputes every Z-closing total on the server and accepts only
 * countedCash from the client. Otherwise a cashier can post a matching
 * expected_cash and the drawer appears to reconcile no matter what happened.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-Z', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
    $this->user->assignRole($role);

    Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 5000, 'current_balance' => 5000, 'status' => 'active',
    ]);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-z', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice', 'barcode' => 'BC-Z-1', 'sku' => 'SKU-Z-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 60, 'selling_price' => 100, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 100,
    ]);

    $customer = Customer::create([
        'name' => 'Walk-in', 'phone' => '01755555555', 'opening_due' => 0, 'current_due' => 0,
        'credit_limit' => 100000, 'status' => 'active',
    ]);

    $sale = Sale::create([
        'branch_id' => $this->branch->id, 'customer_id' => $customer->id, 'user_id' => $this->user->id,
        'invoice_no' => 'INV-Z-1', 'sale_date' => now()->toDateString(),
        'subtotal' => 1000, 'discount' => 0, 'vat_percent' => 0, 'vat_amount' => 0,
        'grand_total' => 1000, 'paid_amount' => 1000, 'due_amount' => 0,
        'payment_method' => 'cash', 'payment_status' => 'paid',
    ]);

    SaleItem::create([
        'sale_id' => $sale->id, 'product_id' => $this->product->id,
        'unit_id' => $this->product->unit_id, 'quantity' => 10, 'unit_price' => 100,
        'purchase_cost' => 60, 'discount' => 0, 'line_total' => 1000,
    ]);
});

test('tampered client totals cannot fake a balanced drawer', function () {
    // Cashier claims expected_cash == counted_cash to look perfect.
    $this->actingAs($this->user)->post(route('closings.store'), [
        'closing_date' => now()->toDateString(),
        'counted_cash' => 3000,
        'opening_cash' => 99999,
        'cash_sales' => 99999,
        'cash_due_collected' => 0,
        'cash_other_income' => 0,
        'cash_expenses' => 0,
        'cash_supplier_paid' => 0,
        'cash_refunds' => 0,
        'expected_cash' => 3000,
        'total_invoices' => 999,
    ])->assertRedirect();

    $closing = CashRegister::latest('id')->firstOrFail();

    // Server-computed: opening 5000 + cash sales 1000 = 6000 expected.
    expect((float) $closing->expected_cash)->toBe(6000.0)
        ->and((float) $closing->opening_cash)->toBe(5000.0)
        ->and((float) $closing->cash_sales)->toBe(1000.0)
        ->and($closing->total_invoices)->toBe(1)
        // counted 3000 vs expected 6000 => real 3000 shortage, not zero.
        ->and((float) $closing->difference)->toBe(-3000.0);
});

test('a genuine balanced drawer still reports zero difference', function () {
    $this->actingAs($this->user)->post(route('closings.store'), [
        'closing_date' => now()->toDateString(),
        'counted_cash' => 6000,
    ])->assertRedirect();

    $closing = CashRegister::latest('id')->firstOrFail();

    expect((float) $closing->expected_cash)->toBe(6000.0)
        ->and((float) $closing->difference)->toBe(0.0);
});
