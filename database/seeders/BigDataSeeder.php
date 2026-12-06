<?php

namespace Database\Seeders;

use App\Models\Partner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Large, realistic-volume dataset for load testing every module.
 *
 * Deliberately NOT registered in DatabaseSeeder — run it explicitly:
 *
 *     php artisan db:seed --class=BigDataSeeder
 *
 * REQUIRES AN EMPTY DATABASE. It writes fixed codes (SEC-1, SKU-000001,
 * INV-0000001) so running it against a database that already holds data
 * collides on unique keys and dies halfway, leaving a partial dataset behind.
 * The seeder detects that and refuses before writing anything.
 *
 * Correct way to use it:
 *
 *     mysql -e 'CREATE DATABASE grocery_shop_bench'
 *     # point DB_DATABASE at grocery_shop_bench
 *     php artisan migrate --force
 *     php artisan db:seed --class=BigDataSeeder
 *
 * Or, if you intend to wipe the current database:
 *
 *     php artisan migrate:fresh --seed=BigDataSeeder
 *
 * Never run it against a database with real shop data.
 *
 * Tune the SCALE constant to multiply every volume at once.
 *
 * Data shape (at SCALE = 1):
 *   ~2 years of sales, 50 invoices/day
 *   ~36,500 sales, ~128,000 sale items, 1,000 products, 2,000 customers
 *   full purchasing, expenses, payroll, accounts, family ledger, inventory
 */
class BigDataSeeder extends Seeder
{
    /** Multiply every volume by this. */
    private const SCALE = 1;

    private const DAYS = 730;

    private const SALES_PER_DAY = 50;

    private const PRODUCTS = 1000;

    private const CUSTOMERS = 2000;

    private const SUPPLIERS = 100;

    private const STAFF = 24;

    private int $invoiceSeq = 0;

    private int $chalanSeq = 0;

    /**
     * Tables the seeder writes with fixed, non-unique-safe codes. If any of
     * them already holds rows, this seeder would collide and leave a partial
     * dataset, so it refuses instead.
     */
    private const OWNED_TABLES = [
        'products',
        'product_sections',
        'categories',
        'brands',
        'sales',
        'customers',
        'suppliers',
        'expenses',
    ];

    private function guardAgainstExistingData(): void
    {
        // Escape hatch for operators who really do want to add to existing data.
        if (in_array('--force', $_SERVER['argv'] ?? [], true)) {
            $this->command->warn('--force given: seeding into a database that already has data. Codes may collide.');

            return;
        }

        $existing = [];

        foreach (self::OWNED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $count = DB::table($table)->count();

            if ($count > 0) {
                $existing[$table] = $count;
            }
        }

        if ($existing === []) {
            return;
        }

        $detail = collect($existing)
            ->map(fn ($n, $t) => "{$t} ({$n})")
            ->implode(', ');

        throw new RuntimeException(
            "BigDataSeeder needs an empty database, but these tables already hold rows: {$detail}.\n"
            ."It writes fixed codes (SEC-1, SKU-000001, INV-0000001) that would collide and leave a partial dataset.\n\n"
            ."Use a throwaway database instead:\n"
            ."  1. create a scratch schema and point DB_DATABASE at it\n"
            ."  2. php artisan migrate --force\n"
            ."  3. php artisan db:seed --class=BigDataSeeder\n\n"
            .'To wipe and reseed THIS database instead: php artisan migrate:fresh --seed'
        );
    }

    public function run(): void
    {
        // This seeder is additive and assumes it owns the dataset it writes.
        // On a database that already holds data the fixed codes below
        // (SEC-1, SKU-000001, INV-0000001…) collide with existing rows and the
        // run dies halfway, leaving a partial dataset behind. Refuse up front.
        $this->guardAgainstExistingData();

        // Base data the app cannot function without.
        $this->call([
            Module1Seeder::class, // roles, privileges, branches, users, licence
            Module2Seeder::class, // units, assets, equity, shop settings
            Module8Seeder::class, // accounts per branch
        ]);

        $branches = DB::table('branches')->pluck('id')->all();
        $users = DB::table('users')->pluck('id')->all();
        $units = DB::table('units')->pluck('id')->all();
        $accounts = DB::table('accounts')->get(['id', 'branch_id', 'type']);

        $this->command->info('Seeding masters…');

        $catalog = $this->seedCatalog($units);
        [$customers, $suppliers] = $this->seedParties($branches);

        $this->command->info('Seeding sales history ('.self::DAYS.' days)…');
        $salesStats = $this->seedSales($branches, $users, $customers, $catalog);

        $this->command->info('Seeding purchases…');
        $this->seedPurchases($branches, $users, $suppliers, $catalog, $accounts);

        $this->command->info('Seeding expenses, incomes, payroll…');
        $this->seedExpenses($branches, $users);
        $this->seedIncomes($branches, $users);
        $this->seedPayroll($branches);

        $this->command->info('Seeding accounts, cheques, loans…');
        $this->seedAccountTransactions($branches, $users, $accounts);
        $this->seedCheques($branches, $users, $accounts);
        $this->seedLoans($branches, $accounts);

        $this->command->info('Seeding Z-closings…');
        $this->seedClosings($branches, $users, $salesStats);

        $this->command->info('Seeding family ledger…');
        $this->seedPartners($branches, $accounts, $catalog);

        $this->command->info('Seeding inventory movement…');
        $this->seedTransfers($branches);
        $this->seedWastage($branches, $catalog);

        $this->command->info('Seeding quotations & purchase orders…');
        $this->seedQuotations($branches, $users, $customers, $catalog);
        $this->seedPurchaseOrders($branches, $suppliers, $catalog);

        $this->command->info('Seeding returns…');
        $this->seedSaleReturns($branches, $users);
        $this->seedPurchaseReturns($branches, $suppliers, $catalog);

        $this->command->info('Done.');
        $this->report();
    }

    // ---------------------------------------------------------------- catalog

    /** @return array{ids: int[], cost: array<int, float>, price: array<int, float>} */
    private function seedCatalog(array $units): array
    {
        $now = now();
        $sections = [];
        $categories = [];
        $brands = [];

        for ($i = 1; $i <= 12; $i++) {
            $sections[] = ['name' => "Section $i", 'code' => "SEC-$i", 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('product_sections')->insert($sections);

        for ($i = 1; $i <= 30; $i++) {
            $categories[] = ['name' => "Category $i", 'slug' => "cat-$i", 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('categories')->insert($categories);

        for ($i = 1; $i <= 40; $i++) {
            $brands[] = ['name' => "Brand $i", 'company_name' => "Company $i", 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('brands')->insert($brands);

        $sectionIds = DB::table('product_sections')->pluck('id')->all();
        $categoryIds = DB::table('categories')->pluck('id')->all();
        $brandIds = DB::table('brands')->pluck('id')->all();

        $rows = [];
        $total = self::PRODUCTS * self::SCALE;
        for ($i = 1; $i <= $total; $i++) {
            $cost = random_int(2000, 50000) / 100;
            $rows[] = [
                'name' => "Product $i",
                'name_en' => "Product $i EN",
                'barcode' => sprintf('880%010d', $i),
                'sku' => sprintf('SKU-%06d', $i),
                'section_id' => $sectionIds[array_rand($sectionIds)],
                'category_id' => $categoryIds[array_rand($categoryIds)],
                'brand_id' => $brandIds[array_rand($brandIds)],
                'unit_id' => $units[array_rand($units)],
                'purchase_price' => $cost,
                'selling_price' => round($cost * 1.25, 2),
                'wholesale_price' => round($cost * 1.15, 2),
                'vat_percent' => 0,
                'alert_quantity' => 10,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('products')->insert($chunk);
        }

        $products = DB::table('products')->get(['id', 'purchase_price', 'selling_price']);
        $cost = [];
        $price = [];
        $ids = [];
        foreach ($products as $p) {
            $ids[] = $p->id;
            $cost[$p->id] = (float) $p->purchase_price;
            $price[$p->id] = (float) $p->selling_price;
        }

        // Opening stock for every product on every branch.
        $branches = DB::table('branches')->pluck('id')->all();
        $stockRows = [];
        foreach ($branches as $branchId) {
            foreach ($ids as $productId) {
                $stockRows[] = [
                    'product_id' => $productId,
                    'branch_id' => $branchId,
                    'quantity' => random_int(100, 900),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($stockRows, 1000) as $chunk) {
            DB::table('product_stocks')->insert($chunk);
        }

        return ['ids' => $ids, 'cost' => $cost, 'price' => $price];
    }

    /** @return array{0: int[], 1: int[]} */
    private function seedParties(array $branches): array
    {
        $now = now();

        $customers = [];
        $total = self::CUSTOMERS * self::SCALE;
        for ($i = 1; $i <= $total; $i++) {
            $customers[] = [
                'branch_id' => $branches[array_rand($branches)],
                'name' => "Customer $i",
                'phone' => sprintf('017%08d', $i),
                'type' => $i % 10 === 0 ? 'walk_in' : 'permanent',
                'credit_limit' => 50000,
                'opening_due' => 0,
                'current_due' => 0,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($customers, 500) as $chunk) {
            DB::table('customers')->insert($chunk);
        }

        $suppliers = [];
        for ($i = 1; $i <= self::SUPPLIERS; $i++) {
            $suppliers[] = [
                'branch_id' => $branches[array_rand($branches)],
                'name' => "Supplier $i",
                'company_name' => "Distributor $i",
                'phone' => sprintf('018%08d', $i),
                'opening_due' => 0,
                'current_due' => 0,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('suppliers')->insert($suppliers);

        return [
            DB::table('customers')->pluck('id')->all(),
            DB::table('suppliers')->pluck('id')->all(),
        ];
    }

    // ------------------------------------------------------------------ sales

    /** @return array<string, array<int, float>> daily cash totals per branch */
    private function seedSales(array $branches, array $users, array $customers, array $catalog): array
    {
        $now = now();
        $dailyCash = [];

        $methods = ['cash', 'bkash', 'bank', 'card', 'due'];

        for ($d = self::DAYS - 1; $d >= 0; $d--) {
            $date = $now->copy()->subDays($d)->toDateString();
            $saleRows = [];
            $itemsBySale = [];

            for ($s = 0; $s < self::SALES_PER_DAY; $s++) {
                $this->invoiceSeq++;
                $branchId = $branches[array_rand($branches)];
                $customerId = $customers[array_rand($customers)];

                $lineCount = random_int(1, 6);
                $subtotal = 0.0;
                $items = [];

                for ($l = 0; $l < $lineCount; $l++) {
                    $productId = $catalog['ids'][array_rand($catalog['ids'])];
                    $qty = random_int(1, 5);
                    $unitPrice = $catalog['price'][$productId];
                    $lineTotal = round($qty * $unitPrice, 2);
                    $subtotal += $lineTotal;
                    $items[] = [$productId, $qty, $unitPrice, $catalog['cost'][$productId], $lineTotal];
                }

                $discount = random_int(0, 1) ? 0 : round($subtotal * 0.02, 2);
                $grand = round($subtotal - $discount, 2);
                $method = $methods[array_rand($methods)];
                $paid = $method === 'due' ? 0.0 : (random_int(0, 9) === 0 ? round($grand * 0.5, 2) : $grand);
                $due = round($grand - $paid, 2);

                $saleRows[] = [
                    'branch_id' => $branchId,
                    'customer_id' => $customerId,
                    'user_id' => $users[array_rand($users)],
                    'invoice_no' => sprintf('INV-%07d', $this->invoiceSeq),
                    'sale_date' => $date,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'vat_percent' => 0,
                    'vat_amount' => 0,
                    'grand_total' => $grand,
                    'paid_amount' => $paid,
                    'due_amount' => $due,
                    'change_amount' => 0,
                    'payment_method' => $method,
                    'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'due'),
                    'is_synced' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $itemsBySale[] = $items;

                if ($method === 'cash') {
                    $dailyCash[$branchId][$date] = ($dailyCash[$branchId][$date] ?? 0) + $paid;
                }
            }

            // Insert the day's sales, then their items.
            // Do NOT use lastInsertId(): it returns the LAST id on SQLite but the
            // FIRST on MySQL for multi-row inserts. Capture max(id) before the
            // insert instead — we are the only writer during seeding, so
            // firstId = maxBefore + 1 is deterministic on every driver.
            $firstId = (int) DB::table('sales')->max('id') + 1;
            DB::table('sales')->insert($saleRows);

            $itemRows = [];
            foreach ($saleRows as $idx => $row) {
                $saleId = $firstId + $idx;
                foreach ($itemsBySale[$idx] as [$productId, $qty, $unitPrice, $purchaseCost, $lineTotal]) {
                    $itemRows[] = [
                        'sale_id' => $saleId,
                        'product_id' => $productId,
                        'unit_id' => 1,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'purchase_cost' => $purchaseCost,
                        'discount' => 0,
                        'line_total' => $lineTotal,
                        'created_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($itemRows, 1000) as $chunk) {
                DB::table('sale_items')->insert($chunk);
            }
        }

        return $dailyCash;
    }

    // -------------------------------------------------------------- purchases

    private function seedPurchases(array $branches, array $users, array $suppliers, array $catalog, $accounts): void
    {
        $now = now();
        $total = 400 * self::SCALE;

        for ($i = 1; $i <= $total; $i++) {
            $this->chalanSeq++;
            $branchId = $branches[array_rand($branches)];
            $subtotal = 0.0;
            $items = [];
            $lineCount = random_int(2, 10);

            for ($l = 0; $l < $lineCount; $l++) {
                $productId = $catalog['ids'][array_rand($catalog['ids'])];
                $qty = random_int(20, 200);
                $cost = $catalog['cost'][$productId];
                $lineTotal = round($qty * $cost, 2);
                $subtotal += $lineTotal;
                $items[] = [$productId, $qty, $cost, $lineTotal];
            }

            $grand = $subtotal;
            $paid = random_int(0, 3) === 0 ? 0.0 : $grand;
            $due = round($grand - $paid, 2);

            DB::table('purchases')->insert([[
                'branch_id' => $branchId,
                'supplier_id' => $suppliers[array_rand($suppliers)],
                'chalan_no' => sprintf('CHAL-%06d', $this->chalanSeq),
                'purchase_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'subtotal' => $subtotal,
                'total_quantity' => array_sum(array_column($items, 1)),
                'discount' => 0,
                'transport_cost' => 0,
                'vat_percent' => 0,
                'vat_amount' => 0,
                'grand_total' => $grand,
                'previous_due' => 0,
                'paid_amount' => $paid,
                'due_amount' => $due,
                'payment_method' => 'cash',
                'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'due'),
                'created_at' => $now,
                'updated_at' => $now,
            ]]);

            $purchaseId = DB::table('purchases')->max('id');

            $itemRows = [];
            foreach ($items as [$productId, $qty, $cost, $lineTotal]) {
                $itemRows[] = [
                    'purchase_id' => $purchaseId,
                    'product_id' => $productId,
                    'unit_id' => 1,
                    'quantity' => $qty,
                    'billed_quantity' => $qty,
                    'damaged_quantity' => 0,
                    'missing_quantity' => 0,
                    'unit_cost' => $cost,
                    'commission' => 0,
                    'line_total' => $lineTotal,
                    'created_at' => $now,
                ];
            }
            DB::table('purchase_items')->insert($itemRows);
        }
    }

    // ------------------------------------------------------------ opex & staff

    private function seedExpenses(array $branches, array $users): void
    {
        $now = now();
        $cats = [];
        for ($i = 1; $i <= 12; $i++) {
            $cats[] = ['name' => "Expense type $i", 'code' => "EXP-$i", 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('expense_categories')->insert($cats);
        $catIds = DB::table('expense_categories')->pluck('id')->all();

        $rows = [];
        $seq = 0;
        for ($d = self::DAYS - 1; $d >= 0; $d--) {
            for ($k = 0; $k < 3; $k++) {
                $seq++;
                $rows[] = [
                    'branch_id' => $branches[array_rand($branches)],
                    'category_id' => $catIds[array_rand($catIds)],
                    'user_id' => $users[array_rand($users)],
                    'voucher_no' => sprintf('EXP-%06d', $seq),
                    'expense_date' => $now->copy()->subDays($d)->toDateString(),
                    'amount' => random_int(1000, 150000) / 100,
                    'payment_method' => 'cash',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('expenses')->insert($chunk);
        }
    }

    private function seedIncomes(array $branches, array $users): void
    {
        $now = now();
        $rows = [];
        $total = 500 * self::SCALE;
        for ($i = 1; $i <= $total; $i++) {
            $rows[] = [
                'branch_id' => $branches[array_rand($branches)],
                'user_id' => $users[array_rand($users)],
                'income_source' => 'Other income '.$i,
                'receipt_no' => sprintf('INC-%06d', $i),
                'income_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'amount' => random_int(500, 20000) / 100,
                'payment_method' => 'cash',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('other_incomes')->insert($chunk);
        }
    }

    private function seedPayroll(array $branches): void
    {
        $now = now();

        $depts = [];
        for ($i = 1; $i <= 8; $i++) {
            $depts[] = ['name' => "Department $i", 'code' => "DEPT-$i", 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('departments')->insert($depts);
        $deptIds = DB::table('departments')->pluck('id')->all();

        $staffRows = [];
        for ($i = 1; $i <= self::STAFF; $i++) {
            $staffRows[] = [
                'branch_id' => $branches[array_rand($branches)],
                'department_id' => $deptIds[array_rand($deptIds)],
                'name' => "Staff $i",
                'phone' => sprintf('019%08d', $i),
                'designation' => 'Salesperson',
                'joining_date' => $now->copy()->subMonths(random_int(2, 36))->toDateString(),
                'basic_salary' => random_int(12000, 40000),
                'daily_allowance' => 100,
                'overtime_rate' => 150,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('staff_profiles')->insert($staffRows);
        $staffIds = DB::table('staff_profiles')->pluck('id')->all();

        // 12 months of payroll per staff member.
        $payrollRows = [];
        $advanceRows = [];
        $seq = 0;
        for ($m = 11; $m >= 0; $m--) {
            $monthDate = $now->copy()->subMonths($m);
            foreach ($staffIds as $staffId) {
                $seq++;
                $basic = 20000;
                $payrollRows[] = [
                    'branch_id' => $branches[array_rand($branches)],
                    'staff_id' => $staffId,
                    'month' => $monthDate->format('F'),
                    'year' => (int) $monthDate->format('Y'),
                    'salary_date' => $monthDate->copy()->endOfMonth()->toDateString(),
                    'basic_salary' => $basic,
                    'allowance' => 1000,
                    'overtime_amount' => random_int(0, 3000),
                    'advance_deduction' => 0,
                    'penalty_deduction' => 0,
                    'net_salary' => $basic + 1000,
                    'payment_method' => 'cash',
                    'payment_status' => 'paid',
                    'payslip_no' => sprintf('PAY-%06d', $seq),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($payrollRows, 500) as $chunk) {
            DB::table('payrolls')->insert($chunk);
        }

        for ($i = 1; $i <= 200; $i++) {
            $advanceRows[] = [
                'branch_id' => $branches[array_rand($branches)],
                'staff_id' => $staffIds[array_rand($staffIds)],
                'advance_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'amount' => random_int(500, 10000),
                'payment_method' => 'cash',
                'is_deducted' => (bool) random_int(0, 1),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('salary_advances')->insert($advanceRows);

        // Company assets.
        $assetRows = [];
        for ($i = 1; $i <= 60; $i++) {
            $assetRows[] = [
                'branch_id' => $branches[array_rand($branches)],
                'name' => "Asset $i",
                'asset_code' => sprintf('AST-%04d', $i),
                'purchase_date' => $now->copy()->subMonths(random_int(1, 48))->toDateString(),
                'purchase_cost' => random_int(5000, 200000),
                'current_value' => random_int(2000, 150000),
                'condition' => 'good',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('company_assets')->insert($assetRows);
    }

    // ---------------------------------------------------------------- banking

    private function seedAccountTransactions(array $branches, array $users, $accounts): void
    {
        $now = now();
        $rows = [];
        $types = ['deposit', 'withdraw', 'expense', 'income'];

        if ($accounts->isEmpty()) {
            return;
        }

        for ($i = 1; $i <= 5000 * self::SCALE; $i++) {
            $account = $accounts[array_rand($accounts->all())];
            $rows[] = [
                'branch_id' => $account->branch_id ?? $branches[0],
                'account_id' => $account->id,
                'type' => $types[array_rand($types)],
                'amount' => random_int(100, 100000) / 100,
                'balance_after' => random_int(1000, 500000) / 100,
                'transaction_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'voucher_no' => sprintf('TXN-%06d', $i),
                'note' => 'Seeded ledger row',
                'user_id' => $users[array_rand($users)],
                'created_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('account_transactions')->insert($chunk);
        }
    }

    private function seedCheques(array $branches, array $users, $accounts): void
    {
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 200; $i++) {
            $rows[] = [
                'branch_id' => $branches[array_rand($branches)],
                'user_id' => $users[array_rand($users)],
                'type' => random_int(0, 1) ? 'received' : 'issued',
                'party_type' => 'other',
                'party_name' => "Party $i",
                'bank_name' => 'Islami Bank',
                'cheque_number' => sprintf('CHQ-%06d', $i),
                'cheque_date' => $now->copy()->subDays(random_int(0, 300))->toDateString(),
                'amount' => random_int(1000, 100000),
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('bank_cheques')->insert($rows);
    }

    private function seedLoans(array $branches, $accounts): void
    {
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 120; $i++) {
            $amount = random_int(5000, 200000);
            $rows[] = [
                'branch_id' => $branches[array_rand($branches)],
                'account_id' => $accounts->isNotEmpty() ? $accounts->first()->id : null,
                'type' => random_int(0, 1) ? 'taken' : 'given',
                'loan_no' => sprintf('LN-%06d', $i),
                'person_name' => "Borrower $i",
                'amount' => $amount,
                'total_paid' => 0,
                'remaining_amount' => $amount,
                'loan_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('loans')->insert($rows);
    }

    private function seedClosings(array $branches, array $users, array $dailyCash): void
    {
        $now = now();
        $rows = [];

        foreach ($branches as $branchId) {
            for ($d = 0; $d < self::DAYS; $d++) {
                $date = $now->copy()->subDays($d)->toDateString();
                $cash = $dailyCash[$branchId][$date] ?? 0;

                $rows[] = [
                    'branch_id' => $branchId,
                    'user_id' => $users[array_rand($users)],
                    'closing_date' => $date,
                    'opening_time' => '08:00:00',
                    'closing_time' => '22:00:00',
                    'opening_cash' => 5000,
                    'cash_sales' => $cash,
                    'cash_due_collected' => 0,
                    'cash_other_income' => 0,
                    'cash_expenses' => 0,
                    'cash_supplier_paid' => 0,
                    'cash_refunds' => 0,
                    'expected_cash' => 5000 + $cash,
                    'counted_cash' => 5000 + $cash,
                    'difference' => 0,
                    'total_invoices' => self::SALES_PER_DAY,
                    'status' => 'closed',
                    'created_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('cash_registers')->insert($chunk);
        }
    }

    // ---------------------------------------------------------- family ledger

    private function seedPartners(array $branches, $accounts, array $catalog): void
    {
        $now = now();
        $partnerRows = [];
        for ($i = 1; $i <= 5; $i++) {
            $partnerRows[] = [
                'name' => "Partner $i",
                'relationship' => $i === 1 ? 'self' : 'brother',
                'equity_percent' => 20,
                'opening_capital' => 500000,
                'current_balance' => 500000,
                'monthly_allowance' => 20000,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('partners')->insert($partnerRows);
        $partnerIds = DB::table('partners')->pluck('id')->all();

        $types = ['cash_drawing', 'bank_drawing', 'capital_injection', 'household_expense', 'profit_distribution'];
        $txRows = [];
        for ($i = 1; $i <= 600; $i++) {
            $txRows[] = [
                'partner_id' => $partnerIds[array_rand($partnerIds)],
                'branch_id' => $branches[array_rand($branches)],
                'voucher_no' => sprintf('VCH-%06d', $i),
                'type' => $types[array_rand($types)],
                'amount' => random_int(500, 50000),
                'transaction_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'payment_method' => 'cash',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($txRows, 500) as $chunk) {
            DB::table('partner_transactions')->insert($chunk);
        }

        $rationRows = [];
        $rationItemRows = [];
        for ($i = 1; $i <= 200; $i++) {
            $branchId = $branches[array_rand($branches)];
            $totalCost = 0;
            $lines = [];
            for ($l = 0; $l < 5; $l++) {
                $productId = $catalog['ids'][array_rand($catalog['ids'])];
                $qty = random_int(1, 10);
                $cost = $catalog['cost'][$productId];
                $line = round($qty * $cost, 2);
                $totalCost += $line;
                $lines[] = [$productId, $qty, $cost, $line];
            }

            $rationRows[] = [
                'partner_id' => $partnerIds[array_rand($partnerIds)],
                'branch_id' => $branchId,
                'ration_no' => sprintf('RAT-%06d', $i),
                'ration_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'total_cost' => $totalCost,
                'created_at' => $now,
                'updated_at' => $now,
                '_lines' => $lines,
            ];
        }

        foreach (array_chunk($rationRows, 200) as $chunk) {
            $payload = array_map(function ($row) {
                unset($row['_lines']);

                return $row;
            }, $chunk);
            DB::table('partner_rations')->insert($payload);
        }

        $rationIds = DB::table('partner_rations')->orderBy('id')->pluck('id')->all();
        foreach ($rationRows as $idx => $row) {
            foreach ($row['_lines'] as [$productId, $qty, $cost, $line]) {
                $rationItemRows[] = [
                    'ration_id' => $rationIds[$idx],
                    'product_id' => $productId,
                    'unit_id' => 1,
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'line_total' => $line,
                    'created_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rationItemRows, 1000) as $chunk) {
            DB::table('partner_ration_items')->insert($chunk);
        }

        // The rows above were inserted in bulk, bypassing the model, so the
        // cached partners.current_balance still holds the seeded opening value
        // and would contradict the movement history on the ledger screen and
        // on the printed statement. Recompute it with the same formula the
        // controller uses.
        foreach ($partnerIds as $partnerId) {
            $partner = Partner::find($partnerId);

            if ($partner) {
                $partner->recalculateBalance();
            }
        }
    }

    private function seedTransfers(array $branches): void
    {
        if (count($branches) < 2) {
            return;
        }

        $now = now();
        $rows = [];
        for ($i = 1; $i <= 150; $i++) {
            $from = $branches[array_rand($branches)];
            do {
                $to = $branches[array_rand($branches)];
            } while ($to === $from);

            $rows[] = [
                'transfer_no' => sprintf('TR-%06d', $i),
                'dispatch_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'status' => 'dispatched',
                'total_items' => 3,
                'total_quantity' => 30,
                'total_cost' => random_int(1000, 50000),
                'from_branch_id' => $from,
                'to_branch_id' => $to,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('stock_transfers')->insert($rows);
    }

    private function seedWastage(array $branches, array $catalog): void
    {
        $now = now();
        $reasons = ['rotten_perishable', 'broken_damaged', 'expired_no_return', 'pest_damage', 'other'];
        $rows = [];
        for ($i = 1; $i <= 300; $i++) {
            $rows[] = [
                'wastage_no' => sprintf('WST-%06d', $i),
                'date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'total_quantity' => 5,
                'total_cost' => random_int(100, 5000),
                'reason' => $reasons[array_rand($reasons)],
                'branch_id' => $branches[array_rand($branches)],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('stock_wastages')->insert($rows);
    }

    // ------------------------------------------------------- quotes & orders

    private function seedQuotations(array $branches, array $users, array $customers, array $catalog): void
    {
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 400; $i++) {
            $total = random_int(1000, 50000);
            $rows[] = [
                'branch_id' => $branches[array_rand($branches)],
                'customer_id' => $customers[array_rand($customers)],
                'quotation_no' => sprintf('QT-%06d', $i),
                'quotation_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'subtotal' => $total,
                'discount' => 0,
                'grand_total' => $total,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('quotations')->insert($rows);
    }

    private function seedPurchaseOrders(array $branches, array $suppliers, array $catalog): void
    {
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 250; $i++) {
            $rows[] = [
                'order_no' => sprintf('PO-%06d', $i),
                'order_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'status' => 'draft',
                'total_items' => 4,
                'estimated_total' => random_int(5000, 80000),
                'supplier_id' => $suppliers[array_rand($suppliers)],
                'branch_id' => $branches[array_rand($branches)],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('purchase_orders')->insert($rows);
    }

    private function seedSaleReturns(array $branches, array $users): void
    {
        $now = now();
        $sales = DB::table('sales')->inRandomOrder()->limit(400)->get(['id', 'branch_id', 'customer_id']);

        $rows = [];
        $i = 0;
        foreach ($sales as $sale) {
            $i++;
            $rows[] = [
                'branch_id' => $sale->branch_id,
                'sale_id' => $sale->id,
                'customer_id' => $sale->customer_id,
                'user_id' => $users[array_rand($users)],
                'return_no' => sprintf('RET-%06d', $i),
                'return_date' => $now->copy()->subDays(random_int(0, 300))->toDateString(),
                'total_refund' => random_int(100, 5000),
                'refund_method' => 'cash',
                'created_at' => $now,
            ];
        }
        DB::table('sale_returns')->insert($rows);
    }

    private function seedPurchaseReturns(array $branches, array $suppliers, array $catalog): void
    {
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 150; $i++) {
            $total = random_int(500, 20000);
            $rows[] = [
                'return_no' => sprintf('PR-%06d', $i),
                'return_date' => $now->copy()->subDays(random_int(0, self::DAYS))->toDateString(),
                'total_quantity' => 5,
                'total_amount' => $total,
                'refund_amount' => 0,
                'due_deduction' => $total,
                'settlement_type' => 'due_deduction',
                'payment_method' => 'cash',
                'branch_id' => $branches[array_rand($branches)],
                'supplier_id' => $suppliers[array_rand($suppliers)],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('purchase_returns')->insert($rows);
    }

    // ----------------------------------------------------------------- report

    private function report(): void
    {
        $tables = [
            'branches', 'users', 'products', 'product_stocks', 'customers', 'suppliers',
            'sales', 'sale_items', 'sale_returns', 'purchases', 'purchase_items',
            'purchase_returns', 'purchase_orders', 'quotations', 'expenses',
            'other_incomes', 'payrolls', 'salary_advances', 'departments',
            'staff_profiles', 'company_assets', 'accounts', 'account_transactions',
            'bank_cheques', 'loans', 'cash_registers', 'partners',
            'partner_transactions', 'partner_rations', 'partner_ration_items',
            'stock_transfers', 'stock_wastages',
        ];

        $this->command->info(str_pad('TABLE', 26).'ROWS');
        $this->command->info(str_repeat('-', 40));
        foreach ($tables as $table) {
            try {
                $this->command->info(str_pad($table, 26).number_format(DB::table($table)->count()));
            } catch (\Throwable $e) {
                $this->command->warn(str_pad($table, 26).'missing');
            }
        }
    }
}
