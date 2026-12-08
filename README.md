# Grocery POS SaaS (Laravel + tyro-dashboard)

A multi-branch grocery point-of-sale and shop-management system: POS checkout,
sales and returns, purchases and suppliers, inventory movement, family/partner
ledger, an account ledger, and printable reports.

Built on **Laravel 12**, **PHP 8.2**, **MySQL**, and
[tyro-dashboard](https://github.com/hasinhayder/tyro-dashboard) for the admin
shell and RBAC. Ported feature-for-feature from a Next.js/Prisma reference
implementation.

---

## What is in here

| Area | Modules |
|---|---|
| Auth & access | tyro-login, 6 roles, 24 privileges, branch-scoped visibility |
| Catalog | units, sections, categories, brands, products, per-branch stock |
| Purchasing | suppliers, purchase chalans, purchase orders, purchase returns, supplier payments |
| Selling | POS terminal (split payments), sales invoices, returns, quotations, customer khata |
| Inventory | inter-branch stock transfers with damage reconciliation, stock wastage |
| Money | accounts (cash/bank/MFS), ledger transactions, cheques, loans, cash registers |
| People | departments, staff profiles, payroll, salary advances |
| Family | partners, partner drawings/injections, home-grocery rations |
| Reports | 11 reports incl. Profit & Loss, stock valuation, customer ledger, family statement — with CSV export and print-to-PDF |

---

## Requirements

- PHP 8.2+ with `pdo_mysql`
- Composer 2
- MySQL 8 (or MariaDB 10.6+)
- Node 20+ and npm

---

## Install

Create the database and point `.env` at it first:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=grocery_shop
DB_USERNAME=root
DB_PASSWORD=
```

Then:

```bash
composer setup
```

That runs `composer install` → copy `.env.example` → `key:generate` →
`migrate` → **`db:seed`** → `npm install` → `npm run build`.

To rebuild from scratch later:

```bash
composer fresh     # migrate:fresh + seed
```

> `db:seed` is part of setup on purpose. Migrations alone leave the app with
> zero users, roles and privileges, so nobody could log in. `InstallPathTest`
> guards this.

---

## Seeded logins (local development only)

| Email | Role | Password |
|---|---|---|
| `superadmin@grocery.test` | super-admin | `password123` |
| `vendor@grocery.test` | vendor (platform owner) | `password123` |
| `admin@madina.test` | admin (shop owner) | `password123` |
| `manager@madina.test` | manager (branch) | `password123` |
| `cashier@madina.test` | cashier (branch) | `password123` |

These accounts share a published password, so they are **only seeded in
`local`, `development` and `testing`**. Outside those environments
`Module1Seeder` refuses to create them:

- On a fresh non-demo install, set `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD`
  and the seeder creates one real super-admin instead.
- On a demo/preview server, set `SEED_DEMO_ACCOUNTS=true` to opt in to the
  fixtures above.
- With neither set, seeding aborts with instructions rather than shipping a
  known-password super-admin.

`SeedAccountGuardTest` pins this behaviour.

Seeding creates 2 branches, 6 roles, 24 privileges, an active licence, and
demo catalog/transaction data so the reports show something.

---

## Running

```bash
composer dev     # artisan serve + queue listener + vite, together
```

---

## Roles and visibility

Enforced twice: `CheckModulePrivilege` (URL prefix → privilege) and
`BranchScope` (row-level branch filter).

| Role | Scope |
|---|---|
| `super-admin` / `vendor` | everything, all branches (vendor bypasses the licence lock) |
| `admin` / `owner` | everything within the business, all branches, can switch branch |
| `manager` | branch operations: POS, sales, purchases, catalog, accounts, staff, reports |
| `cashier` | POS, sales view, due collection — **locked to one branch** |

Cashiers cannot switch branches; the switcher renders as a locked badge.

---

## How money is recorded

Every money movement posts an `account_transactions` row and updates the
account balance, so the drawer always reconciles against the app. Posting goes
through `App\Helpers\LedgerHelper`:

```php
LedgerHelper::postIn('cash', 500, 'sale', 'Sale', $sale->id, $sale->invoice_no);
LedgerHelper::postOut('cash', 150, 'expense', 'Expense', $expense->id, $voucher);
LedgerHelper::reverse('Sale', $sale->id);   // on edit or void
```

Guards that stop money drifting silently:

- sales, purchases, expenses, incomes, payroll, advances, supplier/customer
  payments, owner equity and partner drawings all post to the ledger
- a drawing larger than the funding account is refused
- voiding a sale that has returns is refused
- stock is billed and stocked at **net** quantity (billed − damaged − missing)
- Z-closing totals are recomputed server-side; only counted cash is trusted
- stock decrements are atomic (`WHERE quantity >= ?`)

---

## Payment methods

Single source of truth: `App\Helpers\PaymentMethods`
(`cash`, `bank`, `bkash`, `nagad`, `rocket`). Never hardcode an
`in:cash,bank,...` list — a guard test fails the build if you do.

---

## Testing

```bash
php artisan test            # full suite
vendor/bin/pint --dirty     # formatting
```

Beyond behaviour tests for the money paths and RBAC, three static guards run in
the suite:

- **SchemaIntegrityTest** — fails if a controller writes a column or enum value
  that does not exist, or references an unregistered route name
- **MoneyPathCoverageTest** — fails if a money-moving controller never reaches
  the ledger, never reverses, or hardcodes payment methods
- **PageRenderSmokeTest** — fails if any GET page returns a 500

---

## Project conventions

`.agents/skills/laravel-saas-module-pattern/SKILL.md` documents the canonical
way to add a module (migration → model → controller → routes → tyro Blade views
→ privilege wiring → seeder → tests). Read it before adding a module.

---

## Licence

Proprietary.
