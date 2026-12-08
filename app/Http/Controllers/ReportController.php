<?php

namespace App\Http\Controllers;

use App\Helpers\CsvHelper;
use App\Helpers\PaymentMethods;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\OtherIncome;
use App\Models\Partner;
use App\Models\PartnerRation;
use App\Models\PartnerTransaction;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\ShopSetting;
use App\Models\StockWastage;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ReportController extends Controller
{
    private function getShopInfo(): array
    {
        return [
            'name' => ShopSetting::get('shop_name', 'মেসার্স মদিনা জেনারেল স্টোর'),
            'name_en' => ShopSetting::get('shop_name_en', 'Madina General Store'),
            'address' => ShopSetting::get('address', 'দোকান নং ১২, কাওরান বাজার, ঢাকা'),
            'phone' => ShopSetting::get('phone', '01712345678'),
            'email' => ShopSetting::get('email', 'info@madinastore.test'),
            'print_time' => now()->format('d M, Y h:i A'),
        ];
    }

    /**
     * Inclusive date-range filter.
     *
     * `date` columns are stored as "YYYY-MM-DD 00:00:00" by Laravel's cast, so a
     * bare whereBetween([$from, $to]) with date-only strings silently drops the
     * whole end date. whereDate compares only the date part, keeping it inclusive.
     */
    private function dateRange($query, string $column, string $fromDate, string $toDate)
    {
        return $query->whereDate($column, '>=', $fromDate)
            ->whereDate($column, '<=', $toDate);
    }

    // 0. Reports overview (রিপোর্ট হাব)
    //
    // Landing page for /reports: a live KPI strip plus a card for every report
    // the app offers. The blueprint (grocery-pos-saas) has reports/overview;
    // without this the reports were only reachable from the sidebar.
    public function index()
    {
        $shop = $this->getShopInfo();
        $today = now()->toDateString();

        // Sale and Expense carry the branch global scope, so these already
        // reflect the active branch.
        $todaySales = Sale::query()->whereDate('sale_date', '=', $today);
        $todayExpenses = Expense::query()->whereDate('expense_date', '=', $today);

        // Customer and Supplier are deliberately not branch-scoped — a customer
        // may owe the business from any counter, so this is the total book.
        $stats = [
            'todaySalesTotal' => (float) (clone $todaySales)->sum('grand_total'),
            'todayInvoicesCount' => (clone $todaySales)->count(),
            'todayCollected' => (float) (clone $todaySales)->sum('paid_amount'),
            'customerDue' => (float) Customer::query()->sum('current_due'),
            'supplierDue' => (float) Supplier::query()->sum('current_due'),
            'todayExpenses' => (float) $todayExpenses->sum('amount'),
            'lowStockCount' => $this->lowStockCount(),
        ];

        return view('reports.index', [
            'shop' => $shop,
            'stats' => $stats,
            'cards' => $this->reportCards($stats),
        ]);
    }

    /**
     * Low-stock count for the active branch, using the same definition as the
     * stock report (0 < quantity <= alert_quantity) so the two always agree.
     */
    private function lowStockCount(): int
    {
        $branchId = session('active_branch_id')
            ?? Branch::where('is_main', true)->value('id')
            ?? Branch::first()?->id;

        return Product::query()
            ->active()
            ->leftJoin('product_stocks', function ($join) use ($branchId) {
                $join->on('product_stocks.product_id', '=', 'products.id')
                    ->where('product_stocks.branch_id', '=', $branchId);
            })
            ->whereRaw('COALESCE(product_stocks.quantity, 0) > 0')
            ->whereRaw('COALESCE(product_stocks.quantity, 0) <= products.alert_quantity')
            ->count();
    }

    /**
     * The report catalogue shown on the overview grid.
     *
     * @param  array<string, float|int>  $stats
     * @return array<int, array<string, string>>
     */
    private function reportCards(array $stats): array
    {
        return [
            [
                'title' => 'বিক্রয় ও ইনভয়েস (Sales Invoices)',
                'description' => 'Every issued invoice with payment channel, cashier and due breakdown.',
                'icon' => '🧾',
                'route' => 'reports.sales',
                'badge' => 'Core POS',
                'metric_label' => "Today's invoices",
                'metric_value' => $stats['todayInvoicesCount'].' '.Str::plural('slip', $stats['todayInvoicesCount']),
                'color' => '#2563eb',
            ],
            [
                'title' => 'ক্রয় চালান (Purchases)',
                'description' => 'Supplier chalans, wholesale cost, transport and paid/due split.',
                'icon' => '🚚',
                'route' => 'reports.purchases',
                'badge' => 'Supply chain',
                'metric_label' => 'Payables owed',
                'metric_value' => '৳'.number_format($stats['supplierDue'], 2),
                'color' => '#4f46e5',
            ],
            [
                'title' => 'লাভ-ক্ষতি (Profit & Loss)',
                'description' => 'Revenue, COGS at historical purchase cost, operating expenses and net profit.',
                'icon' => '📈',
                'route' => 'reports.profit-loss',
                'badge' => 'Financials',
                'metric_label' => 'Margin engine',
                'metric_value' => 'Gross vs net',
                'color' => '#059669',
            ],
            [
                'title' => 'দোকানের যাবতীয় খরচ (Expenses)',
                'description' => 'Every overhead — petty cash, rent, utilities, transport — by category and payment channel.',
                'icon' => '🧮',
                'route' => 'reports.expenses',
                'badge' => 'OPEX',
                'metric_label' => "Today's expenses",
                'metric_value' => '৳'.number_format($stats['todayExpenses'], 2),
                'color' => '#dc2626',
            ],
            [
                'title' => 'ব্যালেন্স খতিয়ান (Balance Sheet)',
                'description' => 'Daily cash movement across every payment channel, minus purchases, expenses and payroll.',
                'icon' => '💰',
                'route' => 'reports.balance',
                'badge' => 'Cash flow',
                'metric_label' => "Today's receipts",
                'metric_value' => '৳'.number_format($stats['todayCollected'], 2),
                'color' => '#0891b2',
            ],
            [
                'title' => 'বাকি আদায় (Due Collection)',
                'description' => 'Customer payments received, grouped by customer and date.',
                'icon' => '📥',
                'route' => 'reports.due-collection',
                'badge' => 'Recovery',
                'metric_label' => 'Total outstanding',
                'metric_value' => '৳'.number_format($stats['customerDue'], 2),
                'color' => '#e11d48',
            ],
            [
                'title' => 'মহাজন পরিশোধ (Due Paid)',
                'description' => 'Payments made to suppliers against previous dues.',
                'icon' => '📤',
                'route' => 'reports.due-paid',
                'badge' => 'Payables',
                'metric_label' => 'Supplier book',
                'metric_value' => '৳'.number_format($stats['supplierDue'], 2),
                'color' => '#7c3aed',
            ],
            [
                'title' => 'পণ্য মজুদ (Product Stock)',
                'description' => 'Stock on hand, cost vs retail valuation and low-stock / out-of-stock filters.',
                'icon' => '📦',
                'route' => 'reports.stock',
                'badge' => 'Inventory',
                'metric_label' => 'Low stock alerts',
                'metric_value' => $stats['lowStockCount'].' '.Str::plural('product', $stats['lowStockCount']),
                'color' => '#d97706',
            ],
            [
                'title' => 'মহাজন ক্রয় (Supplier Purchases)',
                'description' => 'Per-supplier purchase history and outstanding balances.',
                'icon' => '🏷️',
                'route' => 'reports.supplier-purchases',
                'badge' => 'Supply chain',
                'metric_label' => 'Payables owed',
                'metric_value' => '৳'.number_format($stats['supplierDue'], 2),
                'color' => '#4338ca',
            ],
            [
                'title' => 'কাস্টমার খতিয়ান (Customer Ledger)',
                'description' => 'A single customer’s sales, payments and running balance.',
                'icon' => '👤',
                'route' => 'reports.customer-ledger',
                'badge' => 'Khata',
                'metric_label' => 'Total outstanding',
                'metric_value' => '৳'.number_format($stats['customerDue'], 2),
                'color' => '#be185d',
            ],
            [
                'title' => 'পণ্য লাভ (Product Profit)',
                'description' => 'Per-product revenue and margin for the selected period.',
                'icon' => '📊',
                'route' => 'reports.daily-product-profit',
                'badge' => 'Analytics',
                'metric_label' => 'Margin by item',
                'metric_value' => 'Cost vs sale',
                'color' => '#0d9488',
            ],
            [
                'title' => 'পারিবারিক লেজার (Family Ledger)',
                'description' => 'Partner capital, drawings, household bills and home groceries at cost.',
                'icon' => '👨‍👩‍👧',
                'route' => 'reports.family',
                'badge' => 'Family',
                'metric_label' => 'Partner equity',
                'metric_value' => 'Drawings & rations',
                'color' => '#9333ea',
            ],
            [
                'title' => 'কাউন্টার ক্লোজিং (Z-Report)',
                'description' => 'Day-end cash drawer reconciliation with shortage / surplus audit.',
                'icon' => '🛡️',
                'route' => 'closings.index',
                'badge' => 'Shift audit',
                'metric_label' => 'Cash drawer',
                'metric_value' => 'Locked audit',
                'color' => '#0e7490',
            ],
        ];
    }

    // 1. Balance Report (দৈনিক ক্যাশ ও সার্বিক ব্যালেন্স রিপোর্ট)
    public function balanceReport(Request $request)
    {
        $fromDate = $request->input('from_date', now()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $shop = $this->getShopInfo();

        // 1. Sales Breakdown
        $salesQuery = $this->dateRange(Sale::query(), 'sale_date', $fromDate, $toDate);
        $cashSales = (float) (clone $salesQuery)->where('payment_method', 'cash')->sum('paid_amount');
        $bkashSales = (float) (clone $salesQuery)->where('payment_method', 'bkash')->sum('paid_amount');
        $nagadSales = (float) (clone $salesQuery)->whereIn('payment_method', ['nagad', 'rocket'])->sum('paid_amount');
        $bankSales = (float) (clone $salesQuery)->where('payment_method', 'bank')->sum('paid_amount');
        $cardSales = (float) (clone $salesQuery)->where('payment_method', 'card')->sum('paid_amount');
        $mixedSales = (float) (clone $salesQuery)->where('payment_method', 'mixed')->sum('paid_amount');
        $dueSales = (float) (clone $salesQuery)->sum('due_amount');
        $totalSales = (float) (clone $salesQuery)->sum('grand_total');

        /*
         * Money actually received from sales in this period, whichever channel
         * it arrived through. Only paid_amount is counted, so credit ("due")
         * sales contribute nothing until the customer actually pays.
         *
         * This must be measured across every method, not just cash. The report
         * used to count only cash + mixed as receipts while still subtracting
         * every purchase, expense and salary on the payment side, which made
         * "In Hand" structurally negative for any shop that takes cards,
         * bKash or bank transfers.
         */
        $salesReceived = (float) (clone $salesQuery)->sum('paid_amount');
        $otherSales = max(0.0, $salesReceived - ($cashSales + $bkashSales + $nagadSales + $bankSales + $cardSales + $mixedSales));

        // 2. Collection & Incomes
        $dueCollection = (float) $this->dateRange(CustomerPayment::query(), 'payment_date', $fromDate, $toDate)->sum('amount');
        $otherIncome = (float) $this->dateRange(OtherIncome::query(), 'income_date', $fromDate, $toDate)->sum('amount');
        $totalReceipts = $salesReceived + $dueCollection + $otherIncome;

        // 3. Purchases & Payments
        $purchasesQuery = $this->dateRange(Purchase::query(), 'purchase_date', $fromDate, $toDate);
        $paidPurchase = (float) (clone $purchasesQuery)->sum('paid_amount');
        $duePurchase = (float) (clone $purchasesQuery)->sum('due_amount');
        $duePaid = (float) $this->dateRange(SupplierPayment::query(), 'payment_date', $fromDate, $toDate)->sum('amount');
        $expense = (float) $this->dateRange(Expense::query(), 'expense_date', $fromDate, $toDate)->sum('amount');

        /*
         * Salary expense.
         *
         * Two traps here, both fixed:
         *
         * 1. The business date is salary_date. An earlier version fell back to
         *    payrolls.created_at whenever salary_date was not in its candidate
         *    list, so a bulk-imported payroll history (all rows created in the
         *    same instant) was charged in full to whatever single day the
         *    report happened to cover — turning "today" into millions of taka
         *    of negative cash.
         * 2. It queried DB::table('payrolls'), which bypasses the BranchScope
         *    global scope, so one branch's report subtracted every branch's
         *    payroll. Using the model keeps it branch-isolated.
         */
        $salaryExpense = 0.0;
        if (Schema::hasTable('payrolls')) {
            $payrollCol = collect(['net_salary', 'net_paid', 'paid_amount', 'amount', 'total_paid', 'salary_amount', 'net_pay'])
                ->first(fn (string $col) => Schema::hasColumn('payrolls', $col));

            if ($payrollCol) {
                $dateCol = collect(['salary_date', 'payment_date', 'paid_at', 'created_at'])
                    ->first(fn (string $col) => Schema::hasColumn('payrolls', $col));

                $salaryExpense = (float) $this->dateRange(Payroll::query(), $dateCol, $fromDate, $toDate)->sum($payrollCol);
            }
        }

        // 4. Net cash movement for the period
        $totalPayments = $paidPurchase + $duePaid + $expense + $salaryExpense;
        $totalInHand = $totalReceipts - $totalPayments;

        if ($request->input('export') === 'csv') {
            return CsvHelper::stream(
                "balance-report_{$fromDate}_to_{$toDate}",
                ['Section', 'Line', 'Amount (BDT)'],
                [
                    ['Receipts', 'Cash Sales', round($cashSales, 2)],
                    ['Receipts', 'bKash Sales', round($bkashSales, 2)],
                    ['Receipts', 'Nagad / Rocket Sales', round($nagadSales, 2)],
                    ['Receipts', 'Bank Sales', round($bankSales, 2)],
                    ['Receipts', 'Card Sales', round($cardSales, 2)],
                    ['Receipts', 'Mixed Sales', round($mixedSales, 2)],
                    ['Receipts', 'Other Sales', round($otherSales, 2)],
                    ['Receipts', 'Due Collection', round($dueCollection, 2)],
                    ['Receipts', 'Other Income', round($otherIncome, 2)],
                    ['Receipts', 'Total Receipts', round($totalReceipts, 2)],
                    ['Payments', 'Purchases Paid', round($paidPurchase, 2)],
                    ['Payments', 'Supplier Due Paid', round($duePaid, 2)],
                    ['Payments', 'Expenses', round($expense, 2)],
                    ['Payments', 'Payroll', round($salaryExpense, 2)],
                    ['Payments', 'Total Payments', round($totalPayments, 2)],
                    ['Balance', 'Net Cash Movement', round($totalInHand, 2)],
                    ['Sales', 'Total Sales', round($totalSales, 2)],
                    ['Sales', 'Outstanding Due', round($dueSales, 2)],
                ]
            );
        }

        return view('reports.balance', compact(
            'fromDate', 'toDate', 'shop', 'cashSales', 'bkashSales', 'nagadSales', 'bankSales',
            'cardSales', 'mixedSales', 'otherSales', 'salesReceived',
            'dueSales', 'totalSales', 'dueCollection', 'otherIncome', 'totalReceipts',
            'paidPurchase', 'duePurchase', 'duePaid', 'expense', 'salaryExpense',
            'totalPayments', 'totalInHand'
        ));
    }

    // 2. Due Collection Report (কাস্টমার বাকি আদায় রিপোর্ট)
    public function dueCollectionReport(Request $request)
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $shop = $this->getShopInfo();

        $payments = CustomerPayment::with(['customer', 'branch'])
            ->whereDate('payment_date', '>=', $fromDate)
            ->whereDate('payment_date', '<=', $toDate)
            ->latest('payment_date')
            ->paginate(25)
            ->withQueryString();

        $totalAmount = $this->dateRange(CustomerPayment::query(), 'payment_date', $fromDate, $toDate)->sum('amount');

        if ($request->input('export') === 'csv') {
            $rows = CustomerPayment::with('customer')
                ->whereDate('payment_date', '>=', $fromDate)
                ->whereDate('payment_date', '<=', $toDate)
                ->orderBy('payment_date')
                ->get()
                ->map(fn ($p) => [
                    $p->receipt_no,
                    $p->payment_date?->format('Y-m-d'),
                    $p->customer?->name ?? '',
                    (float) $p->amount,
                    $p->payment_method,
                ]);

            return CsvHelper::stream(
                "due-collection_{$fromDate}_to_{$toDate}",
                ['Receipt', 'Date', 'Customer', 'Amount (BDT)', 'Method'],
                $rows
            );
        }

        return view('reports.due_collection', compact('payments', 'totalAmount', 'fromDate', 'toDate', 'shop'));
    }

    // 3. Due Paid Report (মহাজন বাকি পরিশোধ রিপোর্ট)
    public function duePaidReport(Request $request)
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $shop = $this->getShopInfo();

        $payments = SupplierPayment::with(['supplier', 'branch'])
            ->whereDate('payment_date', '>=', $fromDate)
            ->whereDate('payment_date', '<=', $toDate)
            ->latest('payment_date')
            ->paginate(25)
            ->withQueryString();

        $totalAmount = $this->dateRange(SupplierPayment::query(), 'payment_date', $fromDate, $toDate)->sum('amount');

        if ($request->input('export') === 'csv') {
            $rows = SupplierPayment::with('supplier')
                ->whereDate('payment_date', '>=', $fromDate)
                ->whereDate('payment_date', '<=', $toDate)
                ->orderBy('payment_date')
                ->get()
                ->map(fn ($p) => [
                    $p->voucher_no,
                    $p->payment_date?->format('Y-m-d'),
                    $p->supplier?->name ?? '',
                    (float) $p->amount,
                    $p->payment_method,
                ]);

            return CsvHelper::stream(
                "due-paid_{$fromDate}_to_{$toDate}",
                ['Voucher', 'Date', 'Supplier', 'Amount (BDT)', 'Method'],
                $rows
            );
        }

        return view('reports.due_paid', compact('payments', 'totalAmount', 'fromDate', 'toDate', 'shop'));
    }

    // 4. Sale Report (বিক্রয় চালান রিপোর্ট)
    public function saleReport(Request $request)
    {
        $fromDate = $request->input('from_date', now()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $shop = $this->getShopInfo();

        $query = $this->dateRange(Sale::with(['customer', 'cashier']), 'sale_date', $fromDate, $toDate);

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        $sales = $query->latest('sale_date')->paginate(25)->withQueryString();
        $totalGrand = (float) (clone $query)->sum('grand_total');
        $totalPaid = (float) (clone $query)->sum('paid_amount');
        $totalDue = (float) (clone $query)->sum('due_amount');

        if ($request->input('export') === 'csv') {
            // Export the WHOLE filtered set, never only the current page.
            $rows = (clone $query)->latest('sale_date')->get()->map(fn ($s) => [
                $s->invoice_no,
                $s->sale_date?->format('Y-m-d'),
                $s->customer?->name ?? 'Walk-in',
                $s->cashier?->name ?? '',
                (float) $s->grand_total,
                (float) $s->paid_amount,
                (float) $s->due_amount,
                $s->payment_status,
            ]);

            return CsvHelper::stream(
                "sales-report_{$fromDate}_to_{$toDate}",
                ['Invoice', 'Date', 'Customer', 'Cashier', 'Total (BDT)', 'Paid (BDT)', 'Due (BDT)', 'Status'],
                $rows
            );
        }

        return view('reports.sales', compact('sales', 'totalGrand', 'totalPaid', 'totalDue', 'fromDate', 'toDate', 'shop'));
    }

    // 5. Purchase Report (ক্রয় চালান রিপোর্ট)
    public function purchaseReport(Request $request)
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $shop = $this->getShopInfo();

        $purchases = $this->dateRange(Purchase::with(['supplier', 'branch']), 'purchase_date', $fromDate, $toDate)
            ->latest('purchase_date')
            ->paginate(25)
            ->withQueryString();

        $totalGrand = $this->dateRange(Purchase::query(), 'purchase_date', $fromDate, $toDate)->sum('grand_total');
        $totalPaid = $this->dateRange(Purchase::query(), 'purchase_date', $fromDate, $toDate)->sum('paid_amount');
        $totalDue = $this->dateRange(Purchase::query(), 'purchase_date', $fromDate, $toDate)->sum('due_amount');

        if ($request->input('export') === 'csv') {
            $rows = $this->dateRange(Purchase::with('supplier'), 'purchase_date', $fromDate, $toDate)
                ->orderBy('purchase_date')
                ->get()
                ->map(fn ($p) => [
                    $p->chalan_no,
                    $p->purchase_date?->format('Y-m-d'),
                    $p->supplier?->name ?? '',
                    (float) $p->grand_total,
                    (float) $p->paid_amount,
                    (float) $p->due_amount,
                    $p->payment_status,
                ]);

            return CsvHelper::stream(
                "purchase-report_{$fromDate}_to_{$toDate}",
                ['Chalan', 'Date', 'Supplier', 'Total (BDT)', 'Paid (BDT)', 'Due (BDT)', 'Status'],
                $rows
            );
        }

        return view('reports.purchases', compact('purchases', 'totalGrand', 'totalPaid', 'totalDue', 'fromDate', 'toDate', 'shop'));
    }

    // 5b. Expense Report (দোকানের যাবতীয় খরচের রিপোর্ট)
    //
    // Expenses existed only as CRUD. This is the reporting view from the
    // blueprint (reports/expenses): spend by category and by payment channel,
    // filterable by date, category, method and free text.
    public function expenseReport(Request $request)
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $categoryId = $request->input('category_id');
        $paymentMethod = $request->input('payment_method');
        $search = $request->input('search');
        $shop = $this->getShopInfo();

        // Expense carries the BranchScope, so this is already the active branch.
        $base = function () use ($fromDate, $toDate, $categoryId, $paymentMethod, $search) {
            $query = $this->dateRange(Expense::query(), 'expense_date', $fromDate, $toDate);

            if (filled($categoryId)) {
                $query->where('category_id', $categoryId);
            }

            if (filled($paymentMethod)) {
                $query->where('payment_method', $paymentMethod);
            }

            if (filled($search)) {
                $s = $search;
                $query->where(function ($q) use ($s) {
                    $q->where('voucher_no', 'like', "%{$s}%")
                        ->orWhere('reference', 'like', "%{$s}%")
                        ->orWhere('note', 'like', "%{$s}%");
                });
            }

            return $query;
        };

        $expenses = $base()
            ->with(['category', 'user'])
            ->latest('expense_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        // Totals cover the whole filtered set, not the visible page.
        $totalExpense = (float) $base()->sum('amount');
        $totalVouchers = (int) $base()->count();

        // Split by payment channel: cash, bank, and wallets (bKash/Nagad/Rocket).
        $byMethod = $base()
            ->select('payment_method', DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method');

        $cashExpense = (float) ($byMethod['cash'] ?? 0);
        $bankExpense = (float) ($byMethod['bank'] ?? 0);
        $walletExpense = $totalExpense - $cashExpense - $bankExpense;

        // Spend per category, with its share of the total.
        $categoryTotals = $base()
            ->select('category_id', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as vouchers'))
            ->groupBy('category_id')
            ->get();

        $categoryNames = ExpenseCategory::whereIn('id', $categoryTotals->pluck('category_id'))
            ->pluck('name', 'id');

        $categoryStats = $categoryTotals
            ->map(fn ($row) => [
                'name' => $categoryNames[$row->category_id] ?? '—',
                'total' => (float) $row->total,
                'vouchers' => (int) $row->vouchers,
                'percent' => $totalExpense > 0 ? round(((float) $row->total / $totalExpense) * 100, 1) : 0.0,
            ])
            ->sortByDesc('total')
            ->values();

        $categories = ExpenseCategory::active()->orderBy('name')->get();

        if ($request->input('export') === 'csv') {
            // Whole filtered set, never just the page.
            $rows = $base()
                ->with('category')
                ->orderBy('expense_date')
                ->orderBy('id')
                ->get()
                ->map(fn ($e) => [
                    $e->voucher_no,
                    $e->expense_date?->format('Y-m-d'),
                    $e->category?->name ?? '',
                    PaymentMethods::label($e->payment_method),
                    (float) $e->amount,
                    $e->reference ?? '',
                    $e->note ?? '',
                ]);

            return CsvHelper::stream(
                "expense-report_{$fromDate}_to_{$toDate}",
                ['Voucher', 'Date', 'Category', 'Payment Method', 'Amount (BDT)', 'Reference', 'Note'],
                $rows
            );
        }

        return view('reports.expenses', compact(
            'expenses', 'categories', 'categoryStats', 'fromDate', 'toDate',
            'categoryId', 'paymentMethod', 'search', 'shop',
            'totalExpense', 'totalVouchers', 'cashExpense', 'bankExpense', 'walletExpense'
        ));
    }

    // 6. Product Stock Report (পণ্য মজুদ ও মূল্যায়ন রিপোর্ট)
    public function productStockReport(Request $request)
    {
        $shop = $this->getShopInfo();
        $categories = Category::active()->get();

        $branchId = session('active_branch_id')
            ?? Branch::where('is_main', true)->value('id')
            ?? Branch::first()?->id;

        // Join the active branch's stock row so status filtering and totals happen
        // in SQL instead of loading every product into memory.
        $query = Product::query()
            ->with(['unit', 'category'])
            ->active()
            ->leftJoin('product_stocks', function ($join) use ($branchId) {
                $join->on('product_stocks.product_id', '=', 'products.id')
                    ->where('product_stocks.branch_id', '=', $branchId);
            })
            ->select('products.*')
            ->selectRaw('COALESCE(product_stocks.quantity, 0) as current_stock_count')
            ->selectRaw('COALESCE(product_stocks.quantity, 0) * products.purchase_price as stock_cost_value')
            ->selectRaw('COALESCE(product_stocks.quantity, 0) * products.selling_price as stock_retail_value');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('products.name', 'like', "%{$s}%")
                    ->orWhere('products.name_en', 'like', "%{$s}%")
                    ->orWhere('products.barcode', 'like', "%{$s}%")
                    ->orWhere('products.sku', 'like', "%{$s}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('products.category_id', $request->category_id);
        }

        $statusFilter = $request->input('stock_status', 'all');

        if ($statusFilter === 'in_stock') {
            $query->whereRaw('COALESCE(product_stocks.quantity, 0) > products.alert_quantity');
        } elseif ($statusFilter === 'low_stock') {
            $query->whereRaw('COALESCE(product_stocks.quantity, 0) > 0')
                ->whereRaw('COALESCE(product_stocks.quantity, 0) <= products.alert_quantity');
        } elseif ($statusFilter === 'out_of_stock') {
            $query->whereRaw('COALESCE(product_stocks.quantity, 0) <= 0');
        }

        // Totals cover the whole filtered set, not just the visible page.
        $totalCostValuation = (float) (clone $query)->sum(DB::raw('COALESCE(product_stocks.quantity, 0) * products.purchase_price'));
        $totalRetailValuation = (float) (clone $query)->sum(DB::raw('COALESCE(product_stocks.quantity, 0) * products.selling_price'));

        if ($request->input('export') === 'csv') {
            $rows = $query->orderBy('products.name')->get()->map(fn ($p) => [
                $p->barcode,
                $p->sku,
                $p->name,
                $p->category?->name ?? '',
                (float) $p->current_stock_count,
                $p->unit?->short_code ?? '',
                (float) $p->purchase_price,
                (float) $p->stock_cost_value,
                (float) $p->selling_price,
                (float) $p->stock_retail_value,
            ]);

            return CsvHelper::stream(
                'stock-report_'.now()->format('Y-m-d'),
                ['Barcode', 'SKU', 'Product', 'Category', 'Qty', 'Unit', 'Cost', 'Cost Value', 'MRP', 'Retail Value'],
                $rows
            );
        }

        $products = $query->orderBy('products.name')->paginate(50)->withQueryString();

        return view('reports.stock', compact('products', 'categories', 'totalCostValuation', 'totalRetailValuation', 'shop'));
    }

    // 7. Supplier Purchase Report (মহাজনভিত্তিক ক্রয় রিপোর্ট)
    public function supplierPurchaseReport(Request $request)
    {
        $shop = $this->getShopInfo();
        $suppliers = Supplier::active()->orderBy('name')->get();
        $selectedSupplier = null;
        $purchases = collect();
        $totalPurchased = 0;
        $totalPaid = 0;
        $totalDue = 0;

        if ($request->filled('supplier_id')) {
            $selectedSupplier = Supplier::findOrFail($request->supplier_id);
            $query = Purchase::where('supplier_id', $selectedSupplier->id);

            if ($request->filled('from_date') && $request->filled('to_date')) {
                $query = $this->dateRange($query, 'purchase_date', $request->from_date, $request->to_date);
            }

            $purchases = $query->latest('purchase_date')->get();
            $totalPurchased = $purchases->sum('grand_total');
            $totalPaid = $purchases->sum('paid_amount');
            $totalDue = $purchases->sum('due_amount');

            if ($request->input('export') === 'csv') {
                $rows = $purchases->map(fn ($p) => [
                    $p->chalan_no,
                    $p->purchase_date?->format('Y-m-d'),
                    (float) $p->grand_total,
                    (float) $p->paid_amount,
                    (float) $p->due_amount,
                ]);

                return CsvHelper::stream(
                    "supplier-purchases_{$selectedSupplier->name}",
                    ['Chalan', 'Date', 'Total (BDT)', 'Paid (BDT)', 'Due (BDT)'],
                    $rows
                );
            }
        }

        return view('reports.supplier_purchases', compact(
            'suppliers', 'selectedSupplier', 'purchases', 'totalPurchased', 'totalPaid', 'totalDue', 'shop'
        ));
    }

    // 8. Daily Product Profit Report (পণ্যভিত্তিক দৈনিক লাভ রিপোর্ট)
    public function dailyProductProfitReport(Request $request)
    {
        $fromDate = $request->input('from_date', now()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $shop = $this->getShopInfo();

        $items = SaleItem::whereHas('sale', function ($q) use ($fromDate, $toDate) {
            $this->dateRange($q, 'sale_date', $fromDate, $toDate);
        })
            ->with(['product.unit', 'product.category'])
            ->select(
                'product_id',
                DB::raw('SUM(quantity) as total_qty'),
                DB::raw('AVG(unit_price) as avg_sale_price'),
                DB::raw('AVG(purchase_cost) as avg_purchase_cost'),
                DB::raw('SUM(line_total) as total_revenue'),
                DB::raw('SUM(quantity * purchase_cost) as total_cost')
            )
            ->groupBy('product_id')
            ->get();

        $totalRevenue = $items->sum('total_revenue');
        $totalCost = $items->sum('total_cost');
        $totalProfit = $totalRevenue - $totalCost;

        if ($request->input('export') === 'csv') {
            $rows = $items->map(fn ($item) => [
                $item->product?->name ?? '',
                $item->product?->category?->name ?? '',
                (float) $item->total_qty,
                round((float) $item->avg_sale_price, 2),
                round((float) $item->avg_purchase_cost, 2),
                (float) $item->total_revenue,
                (float) $item->total_cost,
                (float) $item->total_revenue - (float) $item->total_cost,
            ]);

            return CsvHelper::stream(
                "product-profit_{$fromDate}_to_{$toDate}",
                ['Product', 'Category', 'Qty', 'Avg Price', 'Avg Cost', 'Revenue', 'Cost', 'Profit'],
                $rows
            );
        }

        return view('reports.daily_product_profit', compact(
            'items', 'totalRevenue', 'totalCost', 'totalProfit', 'fromDate', 'toDate', 'shop'
        ));
    }

    // 9. Customer Ledger Report (কাস্টমার খতিয়ান ও বাকি রিপোর্ট)
    public function customerLedgerReport(Request $request)
    {
        $shop = $this->getShopInfo();
        $customers = Customer::active()->orderBy('name')->get();
        $selectedCustomer = null;
        $sales = collect();
        $payments = collect();
        $totalSales = 0;
        $totalPaid = 0;
        $totalDue = 0;
        $totalCollected = 0;

        if ($request->filled('customer_id')) {
            $selectedCustomer = Customer::findOrFail($request->customer_id);
            $salesQuery = Sale::where('customer_id', $selectedCustomer->id);
            $paymentsQuery = CustomerPayment::where('customer_id', $selectedCustomer->id);

            if ($request->filled('from_date') && $request->filled('to_date')) {
                $this->dateRange($salesQuery, 'sale_date', $request->from_date, $request->to_date);
                $this->dateRange($paymentsQuery, 'payment_date', $request->from_date, $request->to_date);
            }

            $sales = $salesQuery->latest('sale_date')->get();
            $payments = $paymentsQuery->latest('payment_date')->get();

            $totalSales = $sales->sum('grand_total');
            $totalPaid = $sales->sum('paid_amount');
            $totalDue = $sales->sum('due_amount');
            $totalCollected = $payments->sum('amount');

            if ($request->input('export') === 'csv') {
                $rows = $sales->map(fn ($s) => [
                    'Sale',
                    $s->invoice_no,
                    $s->sale_date?->format('Y-m-d'),
                    (float) $s->grand_total,
                    (float) $s->paid_amount,
                    (float) $s->due_amount,
                ])->merge($payments->map(fn ($p) => [
                    'Payment',
                    $p->receipt_no,
                    $p->payment_date?->format('Y-m-d'),
                    0,
                    (float) $p->amount,
                    0,
                ]));

                return CsvHelper::stream(
                    "customer-ledger_{$selectedCustomer->name}",
                    ['Record', 'Reference', 'Date', 'Total (BDT)', 'Paid (BDT)', 'Due (BDT)'],
                    $rows
                );
            }
        }

        return view('reports.customer_ledger', compact(
            'customers', 'selectedCustomer', 'sales', 'payments',
            'totalSales', 'totalPaid', 'totalDue', 'totalCollected', 'shop'
        ));
    }

    // 10. Profit & Loss Report (লাভ-ক্ষতি হিসাব)
    public function profitLossReport(Request $request)
    {
        $shop = $this->getShopInfo();

        // Rolling 365 days by default: a partial calendar month would charge full
        // monthly rent/payroll against incomplete sales and look like a loss.
        $fromDate = $request->input('from_date', now()->subDays(364)->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());

        // 1. Revenue and COGS from sales
        $saleAgg = $this->dateRange(Sale::query(), 'sale_date', $fromDate, $toDate)
            ->selectRaw('COALESCE(SUM(subtotal),0) as subtotal, COALESCE(SUM(discount),0) as discount, COALESCE(SUM(grand_total),0) as grand_total')
            ->first();

        $salesSubtotal = (float) ($saleAgg->subtotal ?? 0);
        $salesDiscount = (float) ($saleAgg->discount ?? 0);
        $salesTotal = (float) ($saleAgg->grand_total ?? 0);

        $cogs = (float) SaleItem::whereHas('sale', function ($q) use ($fromDate, $toDate) {
            $this->dateRange($q, 'sale_date', $fromDate, $toDate);
        })->sum(DB::raw('quantity * purchase_cost'));

        // 2. Sale returns. Value at the ORIGINAL sale line cost so a later
        // purchase-price change cannot rewrite history (matches the blueprint):
        // RESTOCK reduces COGS, DAMAGED stays in COGS and is booked as a loss.
        $returnItems = SaleReturnItem::whereHas('returnRecord', function ($q) use ($fromDate, $toDate) {
            $this->dateRange($q, 'return_date', $fromDate, $toDate);
        })->with(['product', 'returnRecord.sale.items'])->get();

        $restockValue = 0.0;
        $damagedValue = 0.0;

        foreach ($returnItems as $item) {
            // Map product => historical purchase cost from the originating sale.
            $historicalCosts = [];
            foreach ($item->returnRecord?->sale?->items ?? [] as $saleItem) {
                if (! isset($historicalCosts[$saleItem->product_id])) {
                    $historicalCosts[$saleItem->product_id] = (float) $saleItem->purchase_cost;
                }
            }

            $lineCost = $historicalCosts[$item->product_id] ?? 0.0;

            if ($lineCost <= 0) {
                $lineCost = (float) $item->product?->purchase_price;
            }

            $value = $lineCost * (float) $item->quantity;

            if ($item->item_condition === 'restock') {
                $restockValue += $value;
            } else {
                $damagedValue += $value;
            }
        }

        $netCogs = max(0, $cogs - $restockValue);
        $grossProfit = ($salesSubtotal - $salesDiscount) - $netCogs;

        // 3. Operating expenses and payroll
        $operatingExpenses = (float) $this->dateRange(Expense::query(), 'expense_date', $fromDate, $toDate)->sum('amount');

        $payroll = (float) $this->dateRange(Payroll::query(), 'salary_date', $fromDate, $toDate)->sum('net_salary');

        // Family drawings / household bills are equity movements, NOT operating expenses.
        $otherIncome = (float) $this->dateRange(OtherIncome::query(), 'income_date', $fromDate, $toDate)->sum('amount');

        $damagedGoodsLoss = $damagedValue;

        // Stock wastage is written off directly from inventory with no expense
        // row, so it must be added to the loss explicitly — otherwise profit is
        // overstated. Parity with the blueprint's P&L.
        $stockWastageLoss = (float) StockWastage::withoutGlobalScopes()
            ->whereDate('date', '>=', $fromDate)
            ->whereDate('date', '<=', $toDate)
            ->sum('total_cost');

        $damagedGoodsLoss += $stockWastageLoss;

        $totalOpex = $operatingExpenses + $payroll + $damagedGoodsLoss;
        $netProfit = $grossProfit - $totalOpex + $otherIncome;

        $netRevenue = $salesSubtotal - $salesDiscount;
        $grossMarginPercent = $netRevenue > 0 ? ($grossProfit / $netRevenue) * 100 : 0.0;
        $netMarginPercent = $netRevenue > 0 ? ($netProfit / $netRevenue) * 100 : 0.0;

        if ($request->input('export') === 'csv') {
            return CsvHelper::stream(
                "profit-loss_{$fromDate}_to_{$toDate}",
                ['Section', 'Line', 'Amount (BDT)'],
                [
                    ['Revenue', 'Sales Subtotal', round($salesSubtotal, 2)],
                    ['Revenue', 'Discount', round($salesDiscount, 2)],
                    ['Revenue', 'Net Revenue', round($salesSubtotal - $salesDiscount, 2)],
                    ['COGS', 'Gross COGS', round($cogs, 2)],
                    ['COGS', 'Restocked Returns', round($restockValue, 2)],
                    ['COGS', 'Net COGS', round($netCogs, 2)],
                    ['Profit', 'Gross Profit', round($grossProfit, 2)],
                    ['Profit', 'Gross Margin %', round($grossMarginPercent, 2)],
                    ['Expense', 'Shop Expenses', round($operatingExpenses, 2)],
                    ['Expense', 'Payroll', round($payroll, 2)],
                    ['Expense', 'Damaged Returns Loss', round($damagedValue, 2)],
                    ['Expense', 'Stock Wastage Loss', round($stockWastageLoss, 2)],
                    ['Expense', 'Damaged Goods Loss', round($damagedGoodsLoss, 2)],
                    ['Expense', 'Total Operating Expenses', round($totalOpex, 2)],
                    ['Income', 'Other Income', round($otherIncome, 2)],
                    ['Profit', 'Net Profit', round($netProfit, 2)],
                    ['Profit', 'Net Margin %', round($netMarginPercent, 2)],
                ]
            );
        }

        return view('reports.profit_loss', compact(
            'shop', 'fromDate', 'toDate', 'salesTotal', 'salesSubtotal', 'salesDiscount',
            'cogs', 'netCogs', 'restockValue', 'damagedValue', 'grossProfit',
            'operatingExpenses', 'payroll', 'otherIncome', 'damagedGoodsLoss',
            'stockWastageLoss', 'totalOpex', 'netProfit', 'grossMarginPercent', 'netMarginPercent'
        ));
    }

    // 11. Family / Partner Ledger Report (পারিবারিক খতিয়ান রিপোর্ট)
    public function familyReport(Request $request)
    {
        $shop = $this->getShopInfo();

        $fromDate = $request->input('from_date', now()->startOfYear()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());

        $partners = Partner::orderBy('name')->get();
        $selectedPartnerId = $request->input('partner_id');
        $statementType = $request->input('statement_type', 'all'); // all | drawings | rations

        $transactions = collect();
        $rations = collect();
        $selectedPartner = null;

        if ($selectedPartnerId) {
            $selectedPartner = Partner::findOrFail($selectedPartnerId);

            if ($statementType !== 'rations') {
                $transactions = $this->dateRange(PartnerTransaction::with('account'), 'transaction_date', $fromDate, $toDate)
                    ->where('partner_id', $selectedPartner->id)
                    ->when($statementType === 'drawings', fn ($q) => $q->where('type', '!=', 'capital_injection'))
                    ->orderBy('transaction_date')
                    ->orderBy('id')
                    ->get();
            }

            if ($statementType !== 'drawings') {
                $rations = $this->dateRange(PartnerRation::with('items.product'), 'ration_date', $fromDate, $toDate)
                    ->where('partner_id', $selectedPartner->id)
                    ->orderBy('ration_date')
                    ->get();
            }
        }

        $totalInjected = (float) $transactions->where('type', 'capital_injection')->sum('amount');
        $totalDrawn = (float) $transactions->where('type', '!=', 'capital_injection')->sum('amount');
        $totalRations = (float) $rations->sum('total_cost');

        if ($request->input('export') === 'csv' && $selectedPartner) {
            $rows = [];

            foreach ($transactions as $t) {
                $rows[] = [
                    'Movement',
                    $t->voucher_no,
                    $t->transaction_date->format('Y-m-d'),
                    str_replace('_', ' ', ucfirst($t->type)),
                    $t->purpose ?? '',
                    (float) $t->amount,
                ];
            }

            foreach ($rations as $r) {
                $rows[] = [
                    'Home Groceries',
                    $r->ration_no,
                    $r->ration_date->format('Y-m-d'),
                    $r->items->count().' items',
                    $r->notes ?? '',
                    (float) $r->total_cost,
                ];
            }

            return CsvHelper::stream(
                "family-statement_{$selectedPartner->name}_{$fromDate}_to_{$toDate}",
                ['Record', 'Reference', 'Date', 'Type', 'Details', 'Amount (BDT)'],
                $rows
            );
        }

        return view('reports.family', compact(
            'shop', 'partners', 'selectedPartner', 'transactions', 'rations',
            'fromDate', 'toDate', 'statementType',
            'totalInjected', 'totalDrawn', 'totalRations'
        ));
    }
}
