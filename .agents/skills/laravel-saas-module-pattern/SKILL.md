---
name: laravel-saas-module-pattern
description: "Canonical pattern for a feature module in this Laravel 12 + tyro-dashboard grocery POS SaaS — migration, model with branch isolation, controller, routes, tyro Blade views, privilege wiring, seeder, ledger posting, exports and verification. Use when creating or refactoring a module, or when touching auth/RBAC, branch isolation, account postings, reports or CSV exports in this repo."
license: MIT
metadata:
  author: grocery-shop
  parityWith: grocery-pos-saas
---

# Laravel SaaS Module Pattern (grocery-shop)

Canonical way to add or change a feature module in this repo. The **expense**, **sale** and
**stock wastage** modules are the reference implementations. Match them exactly.

This app is the Laravel port of `C:\laragon\www\grocery-pos-saas` (Next.js 16 + Prisma).
When adding a feature, mirror that project's **schema and behaviour**, not its framework code.

## 1. Stack (verify, do not assume)

| Piece | Installed |
|---|---|
| Framework | Laravel 12.x, PHP ^8.2 |
| Dashboard shell | `hasinhayder/tyro-dashboard` v1.20 (Blade UI + RBAC screens) |
| RBAC core | `hasinhayder/tyro` v1.13 (`HasTyroRoles`) |
| Login/OTP pages | `hasinhayder/tyro-login` |
| DB | MySQL (`.env`), SQLite `:memory:` for tests |
| Tests | Pest 3, `php artisan make:test --pest` |
| Format | Pint (`vendor/bin/pint --dirty --format agent`) |

Confirm versions with `composer show --direct` before relying on a package API.

## 2. Module file checklist (do all ten)

1. **Migration** — `php artisan make:migration create_<thing>s_table`.
   Money `decimal(12,2)`; enums via `$table->enum(...)`; `foreignId(...)->constrained(...)`.
2. **Model** — `app/Models/<Thing>.php`. `$fillable` + `$casts` arrays (not `casts()`),
   `scopeActive()` where a `status` column exists. Add `use BelongsToBranch` **only if** the row
   belongs to one branch (see §5).
3. **Controller** — `app/Http/Controllers/<Thing>Controller.php`, thin, 7 REST actions,
   inline `$request->validate([...])`.
4. **Routes** — `routes/web.php`, `Route::middleware(['auth'])->group(...)` +
   `Route::resource('<things>', <Thing>Controller::class)`. Literal paths before wildcards.
5. **Views** — `resources/views/<things>/{index,create,edit,show}.blade.php`.
6. **Sidebar** — add an entry to `config/tyro-dashboard.php` → `resources` with
   `group` / `title` / `url` / `privilege` / `icon`.
7. **Privilege middleware map** — add the URL prefix → privilege slug in
   `app/Http/Middleware/CheckModulePrivilege.php`.
8. **Privilege seed** — add the slug to the `$privileges` array **and** to the right roles in
   `database/seeders/Module1Seeder.php`.
9. **Demo data** — extend `database/seeders/ModuleNSeeder.php` (registered in `DatabaseSeeder`).
10. **Tests** — `tests/Feature/<Thing>Test.php` with `uses(RefreshDatabase::class)`.

## 3. Auth guard

Session auth only. `config/auth.php` default guard is `web` (Eloquent user provider).

Three middleware are appended **once** in `bootstrap/app.php` and never re-registered per route:

```php
$middleware->web(append: [
    \App\Http\Middleware\EnforceSubscription::class, // licence lock
    \App\Http\Middleware\SetActiveBranch::class,     // resolve active branch
    \App\Http\Middleware\CheckModulePrivilege::class,// URL-prefix privilege gate
]);
```

Every module route group is simply `['auth']`. Do **not** add permission middleware per route —
the prefix map in `CheckModulePrivilege` is the single enforcement point.

## 4. RBAC

Roles (seeded): `super-admin`, `admin`, `owner`, `manager`, `cashier`, `vendor`.

Users get these helpers from `HasTyroRoles` plus `App\Models\User`:

```php
$user->hasRole('manager');
$user->hasPrivilege('products.manage');
$user->isAdmin();      // admin | super-admin | owner  -> sees all branches
$user->isSuperAdmin(); // platform vendor
$user->isCashier();
```

Privilege slug convention: `<module>.<verb>` — `products.view`, `purchases.return`,
`inventory.transfer`, `family.ledger`, `reports.view`.

**A new privilege must be added in three places** or it will silently not work:
`Module1Seeder` (definition + role assignment), `CheckModulePrivilege` (URL prefix map),
`config/tyro-dashboard.php` (sidebar visibility).

`admin`/`super-admin`/`owner`/`vendor` hold **all** privileges and bypass the prefix check.

## 5. Branch / shop isolation

Branch isolation is automatic via `App\Traits\BelongsToBranch`:

```php
class Sale extends Model
{
    use HasFactory, BelongsToBranch;   // adds BranchScope + auto branch_id on create
}
```

`BranchScope` rules:

- **Non-admin** with a `branch_id` → locked to that branch, always.
- **Admin / owner / super-admin** → filtered by `session('active_branch_id')`.
- For `User` models the scope also allows `branch_id = NULL` (owners) through.

Use the trait for: sales, purchases, expenses, incomes, payments, payroll, accounts,
cheques, loans, cash registers, owner transactions, partners, wastage.
Do **not** use it for global masters: products, categories, brands, units, suppliers,
customers, partners (shop-level), purchase orders.

Resolve the active branch the same way everywhere:

```php
$branchId = session('active_branch_id')
    ?? Branch::where('is_main', true)->value('id')
    ?? Branch::first()?->id;
```

Cashiers are pinned by `SetActiveBranch` and cannot switch branches
(`BranchController::switch` aborts unless `isAdmin()`).

## 6. Validation

Inline only — there are no Form Requests in this project.

```php
$validated = $request->validate([
    'category_id'    => 'required|exists:expense_categories,id',
    'voucher_no'     => 'required|string|unique:expenses,voucher_no',        // create
    'voucher_no'     => 'required|string|unique:expenses,voucher_no,' . $expense->id, // update
    'amount'         => 'required|numeric|gt:0',
    'payment_method' => 'required|string|' . PaymentMethods::rule(),
    'items'          => 'required|array|min:1',
    'items.*.product_id' => 'required|exists:products,id',
    'items.*.quantity'   => 'required|numeric|gt:0',
]);
```

- Money: `numeric|min:0` (or `gt:0` when zero is meaningless).
- Enums: `in:a,b,c` — **payment methods must never be hardcoded**, use `PaymentMethods::rule()`.
- Foreign ids always `exists:<table>,id`.
- Throw `ValidationException::withMessages(['items' => '...'])` for business-rule failures
  (insufficient stock, over-payment, reconciliation mismatch).

## 7. Queries

```php
$query = Expense::with(['category', 'user', 'branch']);

if ($request->filled('category_id')) {
    $query->where('category_id', $request->category_id);
}

$expenses = $query->latest('expense_date')->paginate(15)->withQueryString();

// Aggregate from the whole filtered set, not the page:
$total = (float) (clone $query)->sum('amount');
```

- Always `with([...])` for relations rendered in the table — no N+1.
- Always `paginate(...)->withQueryString()` on list screens.
- `clone $query` before every aggregate (`sum`, `count`) or you mutate the builder.
- Never `->get()` a full table on a list screen.

### Date ranges (important trap)

`date` casts store `YYYY-MM-DD 00:00:00`. A bare
`whereBetween('sale_date', [$from, $to])` with date-only strings **silently drops the entire
end date** — today's records never appear. Use `whereDate`, e.g. `ReportController::dateRange()`:

```php
$query->whereDate($column, '>=', $fromDate)->whereDate($column, '<=', $toDate);
```

## 8. Accounts ledger (money must never drift)

`App\Helpers\LedgerHelper` posts every money movement. Call it **inside** the caller's
`DB::transaction` — it never opens its own.

```php
LedgerHelper::postIn('cash', 500.00, 'sale', 'Sale', $sale->id, $sale->invoice_no, 'POS sale');
LedgerHelper::postOut('cash', 150.00, 'expense', 'Expense', $expense->id, $voucher, 'rent');
LedgerHelper::reverse('Sale', $sale->id);   // undo every row for that reference
```

Rules:
- `reference_type` is the model name (`Sale`, `Purchase`, `Expense`, `Payroll`, `PartnerTransaction`).
- Editing = `reverse()` then re-post. Deleting = `reverse()` before delete.
- Never auto-create an account. A missing account throws a `ValidationException`.
- `mixed` payments are skipped here; POS posts each split line separately.
- Directories post `type` from the accounts enum (`sale`, `purchase`, `expense`, `income`,
  `payroll`, `deposit`, `loan_disbursement`, …).

`AccountTransaction` rows are the audit trail; `Account.current_balance` is the running total.

## 9. Payment methods

Single source of truth — `App\Helpers\PaymentMethods` (`cash`, `bank`, `bkash`, `nagad`, `rocket`).

```php
PaymentMethods::rule();          // "in:cash,bank,bkash,nagad,rocket"
PaymentMethods::options();       // value => label, for <select>
PaymentMethods::label($value);
PaymentMethods::accountTypeFor($value);   // accounts.type to fund it
```

Never write `in:cash,bank,bkash,nagad` inline again.

## 10. UI (preserve tyro look)

Every page extends the admin layout:

```blade
@extends('tyro-dashboard::layouts.admin')
@section('title', 'Daily Expenses')
@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<span>Expenses</span>
@endsection
@section('content') ... @endsection
```

Reusable pieces — do not hand-roll equivalents:

| Piece | Use |
|---|---|
| `.card`, `.card-body` | every panel |
| `.table`, `.table-container` | lists |
| `.btn .btn-primary` / `.btn-secondary` / `.btn-danger` | actions |
| `.badge .badge-success` / `-danger` / `-secondary` | status pills |
| `.form-group`, `.form-label`, `.form-input`, `.form-select` | forms |
| `.page-header`, `.page-title`, `.page-description` | page top |
| `.empty-state` | no rows |
| `.pagination` | `{{ $rows->links() }}` |
| `<x-store-switcher />` | topbar branch switch (auto in layout) |
| `<x-global-loader />` | auto in layout; `window.Loader`, `window.Toast` |
| `reports.partials.header` + `print-styles` + `#printable-report` + `no-print` | printable reports |

Reports print with `window.print()` and PDF = browser "Save as PDF" against
`reports/partials/print-styles.blade.php`. There is no dompdf dependency.

## 11. CSV exports

`App\Helpers\CsvHelper::stream($filename, $headers, $rows)` → `StreamedResponse`.
It writes a UTF-8 BOM (Bangla/Excel) and neutralises formula injection (`= + - @`).

```php
if ($request->input('export') === 'csv') {
    return CsvHelper::stream("sales_{$from}_{$to}", ['Invoice', ...], $rows);
}
```

**Export the whole filtered set with a separate un-paginated query** — never just the page.
Blade button: `<a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-secondary">⬇ CSV</a>`.

## 11b. Print / PDF documents

Two document shapes. Pick by whether the page needs the admin chrome.

**A. Record or report page that lives inside the app** — print it in place.

```blade
@include('reports.partials.print-styles')          {{-- once, at top of content --}}

<div class="page-header no-print">… buttons …</div>

<div id="printable-report" class="card">           {{-- exactly one per page --}}
    @include('reports.partials.header', ['reportTitle' => 'Sales Report'])
    … body …
    @include('reports.partials.footer')            {{-- signature block + footer --}}
</div>
```

`print-styles` hides everything except `#printable-report`. That id is the contract:
a view with a `window.print()` button and no `#printable-report` prints the sidebar,
breadcrumbs and buttons along with the document.

**B. Single-record document** — a bare HTML page (`<!DOCTYPE html>`, no `@extends`).
Partner voucher/invoice/statement, thermal receipt, payslip and barcode sheet use this.
Share `resources/views/<module>/partials/doc-styles.blade.php`; wrap the body in `.doc`.

### Colour rule — the dark-mode trap

**Never colour printable text with a theme variable.** The admin theme sets
`--foreground` to a near-white `oklch(0.985 0 0)` in dark mode, so a printed document
that inherits it is **white text on white paper**. This shipped once in
`reports/partials/header.blade.php` (every report header was invisible in dark mode).

- Theme-var colours are fine on screen; a bare document has no theme at all, so `var(--x)`
  resolves to nothing there.
- Inside `#printable-report`, `print-styles` forces `color: #000000 !important` on the
  element and every descendant. `!important` in a stylesheet beats a non-important inline
  `style="color: var(--foreground)"`, which is why the override is broad rather than a list
  of tag names.
- Shared header/footer partials use **literal** colours (`#0f172a`, `#475569`) so they are
  correct in both modes without relying on the override.

### Print buttons

- Inside the app: `<button onclick="window.print()" class="btn btn-primary">🖨️ Print / Save as PDF</button>`
  on the `.page-header.no-print` row.
- Single-record documents: a `.doc-toolbar` with *Back* + *Print / Save as PDF*, hidden by
  `@media print`.
- List pages: put the PDF link beside Delete as a small button, `target="_blank"`, so the
  user keeps the ledger open:
  `<a href="{{ route('partners.transactions.voucher', $t) }}" target="_blank" class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;">🖨️ PDF</a>`

### Route ordering

Printable routes take a literal suffix on a record (`/partners/transactions/{t}/voucher`,
`/partners/rations/{r}/invoice`) or a sub-path on a resource (`/partners/{p}/statement`).
Register them **before** the bare `/partners/{partner}` wildcard, or it swallows them.

`tests/Feature/PrintDocumentGuardTest.php` enforces all of this statically: every printing
view must use the shared stylesheet or be a bare document, must expose `#printable-report`,
and bare documents must not reference theme variables.

## 11c. Reports hub

`GET /reports` (`reports.index` → `ReportController@index`) is the landing page for every
report, mirroring the blueprint's `reports/overview`. It adds two things a bare sidebar
list cannot:

1. **A live KPI strip** — today's sales total / invoice count / collected, total customer
   due, and low-stock count. These reuse the report queries, not new ones, so they cannot
   drift from the reports themselves.
2. **A card grid** of every report with badge, one-line description and a live metric.

Add a report in **three** places, or the hub will not show it:

1. A route inside the `reports.` group in `routes/web.php`.
2. An entry in `ReportController::reportCards()` (title / description / route / badge /
   metric / colour / icon).
3. A `config/tyro-dashboard.php` sidebar entry.

Traps specific to this page:

- **Branch scope is not uniform.** `Sale`, `Purchase` and `Expense` carry the global
  `BranchScope`, so their aggregates follow the active branch automatically. `Customer`
  and `Supplier` deliberately do **not** — a customer can owe the business from any
  counter, so their `current_due` sum is the whole book. `Product`/`ProductStock` are
  unscoped too: low stock must join `product_stocks` on the active branch explicitly
  (see `lowStockCount()`), and it uses the same `0 < qty <= alert_quantity` rule as the
  stock report so the two always agree.
- **Route names on cards are unchecked by PHP.** A renamed report route silently 500s the
  hub. `ReportsHubTest` asserts every card's `route()` resolves and returns 200.
- Use `Str::plural()` for counts — a bare `{{ $n }} invoices` reads as "1 invoices".

## 11d. Filterable report pattern (expenses)

`reports.expenses` is the reference for a *filterable* report: date range + category +
payment method + free text. The shape to copy:

```php
// A closure that rebuilds the filtered query. Every aggregate calls it, so the
// totals can never drift from the rows.
$base = function () use (...) {
    $query = $this->dateRange(Expense::query(), 'expense_date', $fromDate, $toDate);
    if (filled($categoryId))     { $query->where('category_id', $categoryId); }
    if (filled($paymentMethod))  { $query->where('payment_method', $paymentMethod); }
    if (filled($search))         { /* where(... orWhere ...) */ }
    return $query;
};

$rows        = $base()->with(...)->paginate(25)->withQueryString();
$total       = (float) $base()->sum('amount');       // whole filtered set
$byMethod    = $base()->select(...)->groupBy(...)->pluck(...);
$categoryTot = $base()->select(...)->groupBy('category_id')->get();
```

Rules that matter:

- **Aggregates call `$base()`, never the paginator.** A "total" that only covers the
  visible page is a lie, and the CSV export must cover the whole filtered set
  (`$base()->get()`, never the paginator).
- **`filled()` for optional filters.** An empty string from a form is not "no filter" to
  `where()`, it is `where(col, '')`.
- **Percentages guard against zero.** `$total > 0 ? round(...) : 0.0`, or an empty period
  divides by zero.
- Wallet spend is the **remainder** (`total − cash − bank`) so bKash/Nagad/Rocket stay
  counted even though they are several distinct method values.
- The view keeps the screen chrome (KPI strip, filters, category cards) in `.no-print`
  and puts the voucher table inside `#printable-report`, so Print/PDF emits the voucher
  sheet only.

## 12. Reference parity table

`grocery-pos-saas` (Prisma) → this app (Eloquent):

| Prisma model | Laravel model / table | Notes |
|---|---|---|
| Shop | `shop_settings` (key/value) | single-shop, no tenancy |
| Branch, License, Unit, ProductSection, Category, Brand, Product, ProductStock | same names | global masters |
| Supplier, Purchase, PurchaseItem, SupplierPayment | same names | branch-scoped |
| PurchaseOrder(+Item), PurchaseReturn(+Item) | `PurchaseOrder`, `PurchaseReturn` | ported |
| Customer, Sale, SaleItem, CustomerPayment, SaleReturn(+Item), Quotation(+Item) | same names | |
| Account, AccountTransaction, BankCheque, Loan, LoanInstallment | same names | |
| Expense, ExpenseCategory, OtherIncome, CompanyAsset, OwnerTransaction | same names | |
| Department, StaffProfile, SalaryAdvance, Payroll | same names | |
| CashRegister | `CashRegister` | Z-report |
| StockTransfer(+Item), StockWastage(+Item) | same names | ported |
| Partner, PartnerTransaction, PartnerRation(+Item) | same names | family ledger |
| RateLimitBucket | tyro-login throttling | not ported |

Field-level parity added later (all additive/nullable, migration
`2026_12_04_100000_add_parity_columns_to_core_tables`):

| Table | Columns |
|---|---|
| `products` | `description`, `bulk_unit_name`, `conversion_factor` |
| `categories` | `image` |
| `customers` | `type` (walk_in/permanent), `village`, `district`, `branch_id` |
| `suppliers` | `village`, `district`, `branch_id` |
| `purchases` | `chalan_image_url` |
| `purchase_items` | `billed_quantity`, `damaged_quantity`, `missing_quantity` |
| `users` | `supervisor_pin` (hashed), `custom_permissions` (json array) |

## 12b. Performance rules

The app is server-rendered Blade, so page weight is what feels slow — not PHP.
Measured on this project: config caching changed request time by ~0.05 ms, while
the POS page was firing **2 queries per product** inline.

### Measured at real volume

`php artisan db:seed --class=BigDataSeeder` produces a full-scale dataset
(36,500 sales / ~128,000 sale items / 1,000 products / 2,000 customers, two
years of history, every module populated).

**It requires an empty database.** It writes fixed codes (`SEC-1`,
`SKU-000001`, `INV-0000001`) so on a database that already holds data it
collides on unique keys and dies halfway, leaving a partial dataset. The
seeder detects existing rows and refuses before writing anything. Use a
scratch schema (create it, migrate, seed, then drop it) or
`migrate:fresh --seed=BigDataSeeder` if you mean to wipe.


Numbers from MySQL 8 at that volume (365-day report range):

| Screen | Time |
|---|---|
| Sales / customers / products / purchases / expenses lists | 9–18 ms |
| Sales report (paginate + 3 aggregates) | 18–98 ms |
| Stock report (join + paginate 50) | 7 ms |
| Customer khata | 1 ms |
| Z-closing recompute | 48 ms |
| POS catalog (1,000 products) | 77 ms |
| **P&L COGS** | **~340 ms** |
| **Daily product profit (group by)** | **~490 ms** |

The two slow ones are aggregate scans over ~128k sale-item rows. `EXPLAIN`
confirms they already use `sales_sale_date_idx` (range) and
`sale_items_sale_id_foreign` (ref) — the cost is the row count, not a missing
index. A join rewrite measured within noise of `whereHas`, so do not "optimise"
that by chaining the query shape; cache or pre-aggregate instead.

**Do not benchmark on SQLite.** SQLite reports `SCAN sale_items` because it has
no index on `sale_items.sale_id`; MySQL creates one automatically for the
foreign key. Optimising against the SQLite plan leads to changes that help
nothing in production. Always confirm with `EXPLAIN` on the real driver.


- **`Product::currentStock()`** reads the eager-loaded `stocks` relation when present.
  Always eager-load a branch-scoped relation so the grid does not query per row:

  ```php
  Product::with([
      'unit:id,short_code,name',
      'category:id,name',
      'stocks' => fn ($q) => $q->where('branch_id', $activeBranchId),
  ])->active()->select('id', 'category_id', ...)->get();
  ```

  Never call `relation()->first()` inside a Blade `@foreach` over many rows.
- **Never `->get()` on POS/list screens** — select only the columns the view uses and
  paginate.
- **Stop the browser render-blocking on third-party CSS.** The Google/Bunny font
  `<link>` in all three layouts is `media="print" onload="this.media='all'"` with a
  `<noscript>` fallback. Callers in Bangladesh often reach fonts.bunny.net slowly,
  and a blocking request there delays first paint by seconds.
- Indexes exist for the hot filters (`sales.branch_id+sale_date`,
  `purchases.branch_id+purchase_date`, `expenses.branch_id+expense_date`,
  `account_transactions.reference_type+reference_id`). Add one when introducing a
  new report that filters on a date column.

## 12c. End-date and scope traps (recap)

- **Never guess a date column from a candidate list.** Prefer the real column; only fall
  back when the schema genuinely varies. `ReportController::balanceReport()` used to probe
  `payment_date → paid_at → created_at` for payroll, so when the real column was
  `salary_date` it silently summed by `created_at`. A bulk-imported payroll history (all
  rows written in one instant) then landed entirely inside a single day's report, showing
  `৳-6,039,453.15` as "cash in hand" on a day that actually made `৳63,968.82`. Put
  `salary_date` first in the list and keep `created_at` last.
- **Compare like with like across a report.** A balance sheet that counts only **cash**
  receipts while subtracting **every** purchase, expense and salary shows a structural
  deficit for any shop that takes cards, bKash or bank transfers. Receipts must sum the
  same payment channels the payments side already subtracts.
- **`DB::table()` bypasses `BranchScope`.** Any aggregate inside a branch-scoped report
  must go through the model (`Payroll::query()`), not the query builder, or it adds up
  every branch's rows.

## 13. Verification

```bash
php artisan config:clear
php artisan migrate --no-interaction
php artisan db:seed --class=Module1Seeder --no-interaction   # idempotent
php artisan route:list --except-vendor
php artisan test --compact --filter=<Thing>Test
php artisan test --compact          # full suite (user runs)
vendor/bin/pint --dirty --format agent
```

Manual smoke: log in as `admin@madina.test` / `password123` (local seed only), open the module,
create/update/delete one row, confirm `/accounts` balances moved and the sidebar entry appears.

## 14. Traps

- **End-date bug** — see §7. Always `whereDate` for `date` columns.
- **Wildcard route order** — register `/things/create` and `/things/something/{id}` before
  `/things/{thing}` or they resolve to `show`.
- **Nested forms** are invalid HTML: put a delete `<form>` outside the edit `<form>`.
- **Branch scope hides rows** in tests/diagnostics — use `Model::withoutGlobalScopes()` when
  asserting on another branch's row.
- **`HasCrud::guessFieldConfig()`** uses Doctrine/MySQL introspection; never exercise Tyro's
  resource CRUD in SQLite tests.
- **Seeder re-runs** must key `firstOrCreate` on a stable natural key (`type` + `branch_id`,
  not a display name) or duplicates accumulate.
- `vendor` is a de-facto superuser and bypasses subscription expiry by design.
- Seed passwords are `password123` — local development only, never production.
