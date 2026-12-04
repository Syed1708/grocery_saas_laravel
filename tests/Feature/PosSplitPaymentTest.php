<?php

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-SP', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
    $this->user->assignRole($role);

    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 10000, 'current_balance' => 10000, 'status' => 'active',
    ]);
    $this->bkash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'bKash', 'type' => 'bkash',
        'opening_balance' => 5000, 'current_balance' => 5000, 'status' => 'active',
    ]);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-sp', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice', 'barcode' => 'BC-SP-1', 'sku' => 'SKU-SP-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 60, 'selling_price' => 100, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 100,
    ]);

    $this->customer = Customer::create([
        'name' => 'Walk-in', 'phone' => '01744444444', 'opening_due' => 0, 'current_due' => 0,
        'credit_limit' => 100000, 'status' => 'active',
    ]);
});

test('a split checkout is recoverable and posts each portion to its own account', function () {
    $this->actingAs($this->user)->postJson(route('pos.checkout'), [
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 100,
        ]],
        'customer_id' => $this->customer->id,
        'discount' => 0,
        'vat_percent' => 0,
        'cash_paid' => 400,
        'bkash_paid' => 600,
        'bank_paid' => 0,
    ])->assertOk();

    $sale = Sale::latest('id')->firstOrFail();

    // The split must be machine-readable, not prose.
    expect($sale->notes)->toStartWith('SPLIT:');

    $split = json_decode(substr($sale->notes, strlen('SPLIT:')), true);

    expect($split)->toBeArray()
        ->and((float) $split['cash'])->toBe(400.0)
        ->and((float) $split['bkash'])->toBe(600.0);

    // Each portion landed in the matching account.
    expect((float) $this->cash->fresh()->current_balance)->toBe(10400.0)
        ->and((float) $this->bkash->fresh()->current_balance)->toBe(5600.0);

    // And the ledger holds one row per funded account.
    $rows = AccountTransaction::where('reference_type', 'Sale')
        ->where('reference_id', $sale->id)
        ->get();

    expect($rows)->toHaveCount(2)
        ->and($rows->sum(fn ($r) => (float) $r->amount))->toBe(1000.0);
});

test('voiding a split sale reverses both accounts exactly', function () {
    $this->actingAs($this->user)->postJson(route('pos.checkout'), [
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 100,
        ]],
        'customer_id' => $this->customer->id,
        'discount' => 0,
        'vat_percent' => 0,
        'cash_paid' => 400,
        'bkash_paid' => 600,
        'bank_paid' => 0,
    ])->assertOk();

    $sale = Sale::latest('id')->firstOrFail();

    $this->actingAs($this->user)->delete(route('sales.destroy', $sale))->assertRedirect();

    // Both accounts back to their opening balances.
    expect((float) $this->cash->fresh()->current_balance)->toBe(10000.0)
        ->and((float) $this->bkash->fresh()->current_balance)->toBe(5000.0);

    expect(AccountTransaction::where('reference_type', 'Sale')->where('reference_id', $sale->id)->count())
        ->toBe(0);
});
