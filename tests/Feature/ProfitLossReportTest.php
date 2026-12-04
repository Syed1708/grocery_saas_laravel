<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\OtherIncome;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\StockWastage;
use App\Models\StockWastageItem;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Pins the profit & loss formula to the blueprint (grocery-pos-saas
 * queries/profit-loss-queries.ts):
 *
 *   netRevenue = salesSubtotal - salesDiscount
 *   netCogs    = max(0, cogs - restockReturnValue)     COGS at line purchaseCost
 *   grossProfit= netRevenue - netCogs
 *   damaged    = damagedReturns + stockWastage.totalCost
 *   totalOpex  = operatingExpenses + payroll + damaged
 *   netProfit  = grossProfit - totalOpex + otherIncome
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-PL', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $privilege = Privilege::firstOrCreate(
        ['slug' => 'reports.view'],
        ['name' => 'Reports']
    );
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $this->user->assignRole($role);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-pl', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Test Item', 'barcode' => 'BC-PL-1', 'sku' => 'SKU-PL-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 60, 'selling_price' => 100, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 100,
    ]);
});

function makeSale(User $user, Branch $branch, Product $product, float $qty, float $price, float $cost): Sale
{
    $customer = Customer::create([
        'name' => 'Walk-in', 'phone' => '017'.rand(10000000, 99999999), 'status' => 'active',
    ]);

    $sale = Sale::create([
        'branch_id' => $branch->id, 'customer_id' => $customer->id, 'user_id' => $user->id,
        'invoice_no' => 'INV-PL-'.uniqid(), 'sale_date' => now()->toDateString(),
        'subtotal' => $qty * $price, 'discount' => 0, 'vat_percent' => 0, 'vat_amount' => 0,
        'grand_total' => $qty * $price, 'paid_amount' => $qty * $price, 'due_amount' => 0,
        'payment_method' => 'cash', 'payment_status' => 'paid',
    ]);

    SaleItem::create([
        'sale_id' => $sale->id, 'product_id' => $product->id, 'unit_id' => $product->unit_id,
        'quantity' => $qty, 'unit_price' => $price, 'purchase_cost' => $cost,
        'discount' => 0, 'line_total' => $qty * $price,
    ]);

    return $sale;
}

function pnl(User $user): array
{
    $html = test()->actingAs($user)
        ->get(route('reports.profit-loss', [
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
            'export' => 'csv',
        ]))
        ->streamedContent();

    $out = [];
    foreach (explode("\n", $html) as $line) {
        $cells = str_getcsv(trim($line));
        if (count($cells) === 3) {
            $out[$cells[1]] = (float) $cells[2];
        }
    }

    return $out;
}

test('gross profit uses sale line cost and net revenue', function () {
    makeSale($this->user, $this->branch, $this->product, 10, 100, 60);

    $p = pnl($this->user);

    // Revenue 1000, COGS 600, gross profit 400.
    expect($p['Sales Subtotal'])->toBe(1000.0)
        ->and($p['Gross COGS'])->toBe(600.0)
        ->and($p['Gross Profit'])->toBe(400.0)
        ->and($p['Net Profit'])->toBe(400.0);
});

test('stock wastage is counted as a loss so profit is not overstated', function () {
    makeSale($this->user, $this->branch, $this->product, 10, 100, 60);

    $wastage = StockWastage::create([
        'wastage_no' => 'WST-PL-1', 'date' => now()->toDateString(),
        'total_quantity' => 5, 'total_cost' => 300,
        'reason' => 'rotten_perishable', 'branch_id' => $this->branch->id,
    ]);

    StockWastageItem::create([
        'wastage_id' => $wastage->id, 'product_id' => $this->product->id,
        'quantity' => 5, 'unit_cost' => 60, 'line_cost' => 300, 'reason' => 'rotten_perishable',
    ]);

    $p = pnl($this->user);

    // gross 400 - wastage 300 = 100
    expect($p['Stock Wastage Loss'])->toBe(300.0)
        ->and($p['Damaged Goods Loss'])->toBe(300.0)
        ->and($p['Net Profit'])->toBe(100.0);
});

test('a damaged return is a loss while a restock return reduces cogs', function () {
    $sale = makeSale($this->user, $this->branch, $this->product, 10, 100, 60);

    // Change the product's purchase price AFTER the sale: history must not move.
    $this->product->update(['purchase_price' => 999]);

    $restock = SaleReturn::create([
        'branch_id' => $this->branch->id, 'sale_id' => $sale->id, 'customer_id' => $sale->customer_id,
        'user_id' => $this->user->id, 'return_no' => 'RET-PL-1', 'return_date' => now()->toDateString(),
        'total_refund' => 200, 'refund_method' => 'cash',
    ]);
    SaleReturnItem::create([
        'sale_return_id' => $restock->id, 'product_id' => $this->product->id,
        'unit_id' => $this->product->unit_id, 'quantity' => 2, 'refund_price' => 100,
        'item_condition' => 'restock',
    ]);

    $damaged = SaleReturn::create([
        'branch_id' => $this->branch->id, 'sale_id' => $sale->id, 'customer_id' => $sale->customer_id,
        'user_id' => $this->user->id, 'return_no' => 'RET-PL-2', 'return_date' => now()->toDateString(),
        'total_refund' => 100, 'refund_method' => 'cash',
    ]);
    SaleReturnItem::create([
        'sale_return_id' => $damaged->id, 'product_id' => $this->product->id,
        'unit_id' => $this->product->unit_id, 'quantity' => 1, 'refund_price' => 100,
        'item_condition' => 'damaged',
    ]);

    $p = pnl($this->user);

    // Historical cost is 60, not the updated 999.
    expect($p['Gross COGS'])->toBe(600.0)
        ->and($p['Restocked Returns'])->toBe(120.0)   // 2 x 60
        ->and($p['Net COGS'])->toBe(480.0)            // 600 - 120
        ->and($p['Damaged Returns Loss'])->toBe(60.0) // 1 x 60
        // net revenue 1000 - net cogs 480 = gross 520, minus 60 damage loss
        ->and($p['Gross Profit'])->toBe(520.0)
        ->and($p['Net Profit'])->toBe(460.0);
});

test('operating expenses and other income move net profit', function () {
    makeSale($this->user, $this->branch, $this->product, 10, 100, 60);

    $cat = ExpenseCategory::create(['name' => 'Rent', 'code' => 'RENT-PL', 'status' => 'active']);
    Expense::create([
        'branch_id' => $this->branch->id, 'category_id' => $cat->id, 'user_id' => $this->user->id,
        'voucher_no' => 'EXP-PL-1', 'expense_date' => now()->toDateString(),
        'amount' => 150, 'payment_method' => 'cash',
    ]);

    OtherIncome::create([
        'branch_id' => $this->branch->id, 'user_id' => $this->user->id,
        'income_source' => 'Carton sale', 'receipt_no' => 'INC-PL-1',
        'income_date' => now()->toDateString(), 'amount' => 50, 'payment_method' => 'cash',
    ]);

    $p = pnl($this->user);

    expect($p['Shop Expenses'])->toBe(150.0)
        ->and($p['Other Income'])->toBe(50.0)
        ->and($p['Net Profit'])->toBe(400.0 - 150.0 + 50.0);
});
