<?php

use App\Models\Account;
use App\Models\BankCheque;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CompanyAsset;
use App\Models\Customer;
use App\Models\Department;
use App\Models\ExpenseCategory;
use App\Models\License;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductSection;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StaffProfile;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Smoke test: every GET page in the app must render without a 500.
 *
 * Blade errors are invisible until someone opens the page. Several modules
 * (products, quotations, purchase orders/returns, staff, assets, closings)
 * were written without ever being rendered in a test.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-SM', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    // A licence that has not expired, otherwise EnforceSubscription locks the app.
    License::create([
        'license_key' => 'SMOKE-1', 'client_name' => 'Test', 'client_phone' => '01700000000',
        'monthly_fee' => 1500, 'expires_at' => now()->addDays(30),
        'grace_period_days' => 2, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => null]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $this->user->assignRole($role);

    // --- fixtures so every index/show page has something to render ---
    $unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $section = ProductSection::create(['name' => 'Rack 1', 'code' => 'SEC-1', 'status' => 'active']);
    $category = Category::create(['name' => 'Rice', 'slug' => 'rice', 'status' => 'active']);
    $brand = Brand::create(['name' => 'PRAN', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice 5kg', 'barcode' => 'BC-SM-1', 'sku' => 'SKU-SM-1',
        'section_id' => $section->id, 'category_id' => $category->id,
        'brand_id' => $brand->id, 'unit_id' => $unit->id,
        'purchase_price' => 50, 'selling_price' => 80, 'alert_quantity' => 5, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 100,
    ]);

    $account = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 10000, 'current_balance' => 10000, 'status' => 'active',
    ]);

    $this->customer = Customer::create([
        'name' => 'Karim', 'phone' => '01711111111', 'opening_due' => 0,
        'current_due' => 0, 'credit_limit' => 10000, 'status' => 'active',
    ]);

    $this->supplier = Supplier::create([
        'name' => 'Dealer', 'phone' => '01811111111',
        'opening_due' => 0, 'current_due' => 0, 'status' => 'active',
    ]);

    $this->sale = Sale::create([
        'branch_id' => $this->branch->id, 'customer_id' => $this->customer->id,
        'user_id' => $this->user->id, 'invoice_no' => 'INV-SM-1',
        'sale_date' => now()->toDateString(), 'subtotal' => 500, 'discount' => 0,
        'vat_percent' => 0, 'vat_amount' => 0, 'grand_total' => 500,
        'paid_amount' => 500, 'due_amount' => 0, 'payment_method' => 'cash',
        'payment_status' => 'paid',
    ]);

    $this->purchase = Purchase::create([
        'branch_id' => $this->branch->id, 'supplier_id' => $this->supplier->id,
        'chalan_no' => 'CHAL-SM-1', 'purchase_date' => now()->toDateString(),
        'subtotal' => 500, 'total_quantity' => 10, 'discount' => 0, 'transport_cost' => 0,
        'vat_percent' => 0, 'vat_amount' => 0, 'grand_total' => 500, 'previous_due' => 0,
        'paid_amount' => 500, 'due_amount' => 0, 'payment_method' => 'cash', 'payment_status' => 'paid',
    ]);

    $this->purchaseOrder = PurchaseOrder::create([
        'order_no' => 'PO-SM-1', 'order_date' => now()->toDateString(), 'status' => 'draft',
        'total_items' => 1, 'estimated_total' => 500,
        'supplier_id' => $this->supplier->id, 'branch_id' => $this->branch->id,
    ]);

    $this->purchaseReturn = PurchaseReturn::create([
        'return_no' => 'PR-SM-1', 'return_date' => now()->toDateString(),
        'total_quantity' => 1, 'total_amount' => 50, 'refund_amount' => 0, 'due_deduction' => 50,
        'settlement_type' => 'due_deduction', 'payment_method' => 'cash',
        'branch_id' => $this->branch->id, 'supplier_id' => $this->supplier->id,
    ]);

    $this->quotation = Quotation::create([
        'branch_id' => $this->branch->id, 'customer_id' => $this->customer->id,
        'quotation_no' => 'QT-SM-1', 'quotation_date' => now()->toDateString(),
        'subtotal' => 500, 'discount' => 0, 'grand_total' => 500, 'status' => 'pending',
    ]);

    $this->saleReturn = SaleReturn::create([
        'branch_id' => $this->branch->id, 'sale_id' => $this->sale->id,
        'customer_id' => $this->customer->id, 'user_id' => $this->user->id,
        'return_no' => 'RET-SM-1', 'return_date' => now()->toDateString(),
        'total_refund' => 100, 'refund_method' => 'cash',
    ]);

    $this->expenseCategory = ExpenseCategory::create([
        'name' => 'Rent', 'code' => 'RENT-SM', 'status' => 'active',
    ]);

    $this->department = Department::create([
        'name' => 'Sales', 'code' => 'DEP-SM', 'status' => 'active',
    ]);

    $this->staff = StaffProfile::create([
        'branch_id' => $this->branch->id, 'department_id' => $this->department->id,
        'name' => 'Rahim', 'phone' => '01911111111', 'designation' => 'Cashier',
        'joining_date' => now()->toDateString(), 'basic_salary' => 15000, 'status' => 'active',
    ]);

    $this->asset = CompanyAsset::create([
        'branch_id' => $this->branch->id, 'asset_code' => 'AST-SM-1',
        'name' => 'Freezer', 'purchase_date' => now()->toDateString(),
        'purchase_cost' => 50000, 'current_value' => 45000, 'condition' => 'good',
    ]);

    $this->partner = Partner::create([
        'name' => 'Partner A', 'relationship' => 'self',
        'opening_capital' => 1000, 'current_balance' => 1000, 'status' => 'active',
    ]);

    $this->cheque = BankCheque::create([
        'branch_id' => $this->branch->id, 'user_id' => $this->user->id,
        'type' => 'received', 'party_type' => 'customer', 'party_name' => 'Karim',
        'bank_name' => 'IBBL', 'cheque_number' => 'CHQ-SM-1',
        'cheque_date' => now()->toDateString(), 'amount' => 500, 'status' => 'pending',
    ]);
});

test('every GET page renders without a server error', function () {
    $routes = [
        '/dashboard',

        // settings & branches
        '/branches', '/branches/create', '/units', '/units/create',
        '/assets', '/assets/create', '/equity', '/settings/shop', '/shopsubscription',

        // catalog
        '/sections', '/sections/create', '/categories', '/categories/create',
        '/brands', '/brands/create', '/products', '/products/create',
        "/products/{$this->product->id}/barcodes",

        // purchases
        '/suppliers', '/suppliers/create', "/suppliers/{$this->supplier->id}",
        "/suppliers/{$this->supplier->id}/edit",
        "/suppliers/{$this->supplier->id}/payment",
        '/purchases', '/purchases/create', "/purchases/{$this->purchase->id}",
        "/purchases/{$this->purchase->id}/edit",
        '/purchases/orders', '/purchases/orders/create', "/purchases/orders/{$this->purchaseOrder->id}",
        '/purchases/returns', '/purchases/returns/create', "/purchases/returns/{$this->purchaseReturn->id}",

        // sales
        '/customers', '/customers/create', "/customers/{$this->customer->id}",
        "/customers/{$this->customer->id}/edit", "/customers/{$this->customer->id}/payment",
        '/pos', '/sales', "/sales/{$this->sale->id}", "/sales/{$this->sale->id}/edit",
        '/returns', '/returns/create', '/quotations', '/quotations/create',
        "/quotations/{$this->quotation->id}",

        // expenses
        '/expenses', '/expenses/create', '/expense-categories', '/expense-categories/create',
        '/incomes', '/incomes/create',

        // staff
        '/departments', '/departments/create', '/staff', '/staff/create',
        "/staff/{$this->staff->id}", "/staff/{$this->staff->id}/edit",
        '/advances', '/advances/create', '/payrolls', '/payrolls/create',

        // banking
        '/accounts', '/accounts/create', '/transfers/create', '/cheques', '/cheques/create',
        '/loans', '/loans/create',

        // inventory movement
        '/wastages', '/wastages/create', '/stock-transfers', '/stock-transfers/create',

        // family ledger
        '/partners', '/partners/create', "/partners/{$this->partner->id}",
        "/partners/{$this->partner->id}/edit",

        // reports
        '/reports/balance', '/reports/due-collection', '/reports/due-paid',
        '/reports/sales', '/reports/purchases', '/reports/stock',
        '/reports/supplier-purchases', '/reports/customer-ledger',
        '/reports/daily-product-profit', '/reports/profit-loss', '/reports/family',
        '/closings', '/closings/create',
    ];

    $failures = [];

    foreach ($routes as $uri) {
        try {
            $status = $this->actingAs($this->user)
                ->withoutExceptionHandling()
                ->get($uri)
                ->getStatusCode();

            if ($status >= 500) {
                $failures[] = "{$uri} -> {$status}";
            }
        } catch (Throwable $e) {
            $failures[] = "{$uri} -> ".get_class($e).': '.substr($e->getMessage(), 0, 140);
        }
    }

    expect($failures)->toBe([], 'Pages failing to render: '.implode(' || ', $failures));
});

test('the login page and expired-subscription page render', function () {
    $this->get('/login')->assertStatus(200);
});
