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
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Same khata contract as CustomerKhataIntegrityTest, but driven through the
 * real HTTP controllers instead of hand-applying the increments.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-KH2', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    foreach (['pos.access', 'pos.due', 'sales.view', 'sales.return'] as $slug) {
        $p = Privilege::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $role->privileges()->syncWithoutDetaching([$p->id]);
    }
    $this->user->assignRole($role);

    Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 100000, 'current_balance' => 100000, 'status' => 'active',
    ]);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-kh2', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice', 'barcode' => 'BC-KH2-1', 'sku' => 'SKU-KH2-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 60, 'selling_price' => 100, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 1000,
    ]);

    $this->customer = Customer::create([
        'name' => 'Karim', 'phone' => '01722222222',
        'opening_due' => 0, 'current_due' => 0, 'credit_limit' => 100000, 'status' => 'active',
    ]);
});

function derivedKhata(Customer $customer): float
{
    $sales = (float) Sale::where('customer_id', $customer->id)->sum('due_amount');
    $payments = (float) CustomerPayment::where('customer_id', $customer->id)->sum('amount');
    $balanceReturns = (float) SaleReturn::where('customer_id', $customer->id)
        ->where('refund_method', 'balance')->sum('total_refund');

    return round((float) $customer->opening_due + $sales - $payments - $balanceReturns, 2);
}

function seedCreditSale(Customer $customer, User $user, Branch $branch, Product $product, float $qty, float $paid): Sale
{
    $total = $qty * 100.0;

    $sale = Sale::create([
        'branch_id' => $branch->id, 'customer_id' => $customer->id, 'user_id' => $user->id,
        'invoice_no' => 'INV-KH2-'.uniqid(), 'sale_date' => now()->toDateString(),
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

    $customer->increment('current_due', (float) $sale->due_amount);

    return $sale;
}

test('a real balance-method return keeps cached due equal to the ledger', function () {
    $sale = seedCreditSale($this->customer, $this->user, $this->branch, $this->product, 5, 0);

    expect((float) $this->customer->fresh()->current_due)->toBe(500.0);

    $this->actingAs($this->user)->post(route('returns.store'), [
        'sale_id' => $sale->id,
        'refund_method' => 'balance',
        'items' => [
            $this->product->id => [
                'return_qty' => 2,
                'price' => 100,
                'unit_id' => $this->product->unit_id,
                'condition' => 'restock',
            ],
        ],
    ])->assertRedirect();

    $customer = $this->customer->fresh();

    expect((float) $customer->current_due)->toBe(300.0)          // 500 - 200
        ->and((float) $customer->current_due)->toBe(derivedKhata($customer));
});

test('a real UPDATE on a sale keeps cached due equal to the ledger', function () {
    $sale = seedCreditSale($this->customer, $this->user, $this->branch, $this->product, 5, 0);

    expect((float) $this->customer->fresh()->current_due)->toBe(500.0);

    // Reduce the invoice to 3 units, fully paid -> due should drop to 0.
    $this->actingAs($this->user)->put(route('sales.update', $sale), [
        'customer_id' => $this->customer->id,
        'sale_date' => now()->toDateString(),
        'paid_amount' => 300,
        'discount' => 0,
        'vat_percent' => 0,
        'payment_method' => 'cash',
        'items' => [[
            'product_id' => $this->product->id,
            'quantity' => 3,
            'unit_price' => 100,
        ]],
    ])->assertRedirect();

    $customer = $this->customer->fresh();

    expect((float) $customer->current_due)->toBe(derivedKhata($customer))
        ->and((float) $customer->current_due)->toBe(0.0);
});

test('a real sale void keeps cached due equal to the ledger', function () {
    $sale = seedCreditSale($this->customer, $this->user, $this->branch, $this->product, 5, 0);

    $this->actingAs($this->user)->delete(route('sales.destroy', $sale))->assertRedirect();

    $customer = $this->customer->fresh();

    expect((float) $customer->current_due)->toBe(derivedKhata($customer))
        ->and((float) $customer->current_due)->toBe(0.0);
});
