<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Coverage guard for the money paths.
 *
 * Every controller that records a movement of real money must post it to the
 * account ledger (LedgerHelper), otherwise the cash drawer silently diverges
 * from what the app reports. The owner-equity and partner bugs were exactly
 * this: a row was written to its own table while no cash moved.
 *
 * This is a static check on the controllers, not a behaviour test, so it fails
 * fast when someone adds a new money module and forgets the ledger.
 */

/**
 * Controllers that MOVE money and therefore must call LedgerHelper.
 *
 * Deliberately excluded:
 *  - ReportController / DashboardSidebar-style read-only surfaces
 *  - masters (Unit, Category, Brand, Branch, Product, Department,
 *    ExpenseCategory, ProductSection, StaffProfile, Supplier, Customer,
 *    ShopSetting) which define data but move no cash
 *  - PosController is included: it posts each split portion.
 */
const LEDGER_CONTROLLERS = [
    'ExpenseController',
    'OtherIncomeController',
    'CustomerPaymentController',
    'SupplierPaymentController',
    'PurchaseController',
    'PurchaseReturnController',
    'SaleController',
    'SaleReturnController',
    'PayrollController',
    'SalaryAdvanceController',
    'PosController',
    'PartnerLedgerController',
    'OwnerTransactionController',
    'AccountTransferController',
    'LoanController',
];

test('every money-moving controller posts to the account ledger', function () {
    $missing = [];

    foreach (LEDGER_CONTROLLERS as $controller) {
        $path = app_path("Http/Controllers/{$controller}.php");

        expect(file_exists($path))->toBeTrue("{$controller} does not exist");

        $source = file_get_contents($path);

        // Posting via the helper or writing an AccountTransaction directly are
        // both valid; what matters is that the money reaches the ledger.
        $postsToLedger = str_contains($source, 'LedgerHelper')
            || str_contains($source, 'AccountTransaction::create');

        if (! $postsToLedger) {
            $missing[] = $controller;
        }
    }

    expect($missing)->toBe([], 'These controllers move money but never post to the ledger: '.implode(', ', $missing));
});

test('every reversible ledger reference can be reversed', function () {
    // Any controller that posts must also be able to undo it, otherwise an edit
    // or delete leaves the account permanently moved.
    $mustReverse = [
        'SaleController',
        'PurchaseController',
        'ExpenseController',
        'OtherIncomeController',
        'PurchaseReturnController',
        'PartnerLedgerController',
        'OwnerTransactionController',
    ];

    $missing = [];

    foreach ($mustReverse as $controller) {
        $source = file_get_contents(app_path("Http/Controllers/{$controller}.php"));

        if (! str_contains($source, 'LedgerHelper::reverse')) {
            $missing[] = $controller;
        }
    }

    expect($missing)->toBe([], 'These controllers post to the ledger but never reverse it: '.implode(', ', $missing));
});

test('no controller hardcodes a payment-method list', function () {
    // PaymentMethods is the single source of truth; an inline in:cash,bank list
    // silently diverges (rocket was missing from several modules).
    //
    // AccountController is excluded on purpose: its `type` is the accounts.type
    // enum (cash|bank|bkash|nagad|rocket|other), a different concept that also
    // includes `other`.
    $offenders = [];

    foreach (glob(app_path('Http/Controllers/*.php')) as $file) {
        if (basename($file) === 'AccountController.php') {
            continue;
        }

        $source = file_get_contents($file);

        if (preg_match('/in:cash,bank,bkash(,nagad)?/', $source)) {
            $offenders[] = basename($file);
        }
    }

    expect($offenders)->toBe([], 'Hardcoded payment-method lists found in: '.implode(', ', $offenders));
});
