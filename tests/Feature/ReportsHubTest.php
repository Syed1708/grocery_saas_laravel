<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\License;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Reports hub (/reports).
 *
 * The blueprint has reports/overview; this app only exposed reports through
 * the sidebar. The hub must render, show the live KPI strip, and link to
 * every report route — if a route name drifts, the card 500s.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-HUB', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    License::create([
        'license_key' => 'HUB-1', 'client_name' => 'Test', 'client_phone' => '01700000000',
        'monthly_fee' => 1500, 'expires_at' => now()->addDays(30),
        'grace_period_days' => 2, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);
    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $this->user->assignRole($role);
});

test('the reports hub renders', function () {
    $this->actingAs($this->user)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertSee('Reports &amp; Financials', false);
});

test('the hub links to every report route', function () {
    $response = $this->actingAs($this->user)->get(route('reports.index'));

    $response->assertOk();

    $html = $response->getContent();

    $routes = [
        'reports.sales',
        'reports.purchases',
        'reports.expenses',
        'reports.profit-loss',
        'reports.balance',
        'reports.due-collection',
        'reports.due-paid',
        'reports.stock',
        'reports.supplier-purchases',
        'reports.customer-ledger',
        'reports.daily-product-profit',
        'reports.family',
        'closings.index',
    ];

    foreach ($routes as $name) {
        expect($html)->toContain(route($name, absolute: false));
    }
});

test('every report route the hub links to actually resolves', function () {
    $this->actingAs($this->user);

    foreach ([
        'reports.sales', 'reports.purchases', 'reports.expenses', 'reports.profit-loss', 'reports.balance',
        'reports.due-collection', 'reports.due-paid', 'reports.stock',
        'reports.supplier-purchases', 'reports.customer-ledger',
        'reports.daily-product-profit', 'reports.family', 'closings.index',
    ] as $name) {
        $this->get(route($name))->assertOk();
    }
});

test('the KPI strip reflects today data only', function () {
    $unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc-hub', 'allow_decimal' => false, 'status' => 'active']);
    $category = Category::create(['name' => 'Misc', 'slug' => 'misc-hub', 'status' => 'active']);

    $product = Product::create([
        'name' => 'Hub Item', 'barcode' => 'BC-HUB-1', 'sku' => 'SKU-HUB-1',
        'category_id' => $category->id, 'unit_id' => $unit->id,
        'purchase_price' => 60, 'selling_price' => 100, 'alert_quantity' => 5, 'status' => 'active',
    ]);

    // Low stock: 3 > 0 and <= 5.
    ProductStock::create([
        'product_id' => $product->id, 'branch_id' => $this->branch->id, 'quantity' => 3,
    ]);

    $customer = Customer::create([
        'name' => 'Bakir Customer', 'phone' => '01711111111',
        'opening_due' => 0, 'current_due' => 1250, 'status' => 'active',
    ]);

    Supplier::create([
        'name' => 'Dealer', 'phone' => '01811111111',
        'opening_due' => 0, 'current_due' => 800, 'status' => 'active',
    ]);

    // Today's sale: 2,000 total, 1,500 paid.
    Sale::create([
        'branch_id' => $this->branch->id, 'customer_id' => $customer->id, 'user_id' => $this->user->id,
        'invoice_no' => 'INV-HUB-1', 'sale_date' => now()->toDateString(),
        'subtotal' => 2000, 'discount' => 0, 'vat_percent' => 0, 'vat_amount' => 0,
        'grand_total' => 2000, 'paid_amount' => 1500, 'due_amount' => 500,
        'payment_method' => 'cash', 'payment_status' => 'partial',
    ]);

    $expenseCategory = ExpenseCategory::create(['name' => 'Bills', 'code' => 'BILL-HUB', 'status' => 'active']);

    Expense::create([
        'branch_id' => $this->branch->id, 'category_id' => $expenseCategory->id,
        'voucher_no' => 'EXP-HUB-1', 'expense_date' => now()->toDateString(),
        'amount' => 300, 'payment_method' => 'cash',
    ]);

    $response = $this->actingAs($this->user)->get(route('reports.index'));

    $response->assertOk();

    $response->assertViewHas('stats', function (array $stats) {
        return abs($stats['todaySalesTotal'] - 2000.0) < 0.01
            && $stats['todayInvoicesCount'] === 1
            && abs($stats['todayCollected'] - 1500.0) < 0.01
            && abs($stats['customerDue'] - 1250.0) < 0.01
            && abs($stats['supplierDue'] - 800.0) < 0.01
            && abs($stats['todayExpenses'] - 300.0) < 0.01
            && $stats['lowStockCount'] === 1;
    });
});

test('the hub is reachable from the sidebar config', function () {
    $sidebar = config('tyro-dashboard.resources');

    expect($sidebar)->toHaveKey('reports_hub')
        ->and($sidebar['reports_hub']['url'])->toBe('/reports')
        ->and($sidebar['reports_hub']['privilege'])->toBe('reports.view');
});
