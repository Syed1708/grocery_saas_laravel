<?php

use App\Models\Branch;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\License;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Expense report (/reports/expenses).
 *
 * Expenses existed only as CRUD; the blueprint has a reporting view. These
 * tests pin the arithmetic (totals, per-channel split, category shares) and
 * the filters, because a report that quietly miscounts money is worse than
 * no report.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-EXP', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    License::create([
        'license_key' => 'EXP-1', 'client_name' => 'Test', 'client_phone' => '01700000000',
        'monthly_fee' => 1500, 'expires_at' => now()->addDays(30),
        'grace_period_days' => 2, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);
    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $this->user->assignRole($role);

    $this->rent = ExpenseCategory::create(['name' => 'Rent', 'code' => 'RENT-EXP', 'status' => 'active']);
    $this->utility = ExpenseCategory::create(['name' => 'Utility', 'code' => 'UTIL-EXP', 'status' => 'active']);
});

function makeExpense(int $branchId, int $categoryId, string $voucher, float $amount, string $method, string $date): Expense
{
    return Expense::create([
        'branch_id' => $branchId,
        'category_id' => $categoryId,
        'voucher_no' => $voucher,
        'expense_date' => $date,
        'amount' => $amount,
        'payment_method' => $method,
    ]);
}

test('the expense report renders with totals and the per-channel split', function () {
    $today = now()->toDateString();

    makeExpense($this->branch->id, $this->rent->id, 'EXP-A', 1000, 'cash', $today);
    makeExpense($this->branch->id, $this->utility->id, 'EXP-B', 500, 'bank', $today);
    makeExpense($this->branch->id, $this->utility->id, 'EXP-C', 250, 'bkash', $today);

    $response = $this->actingAs($this->user)->get(route('reports.expenses', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    $response->assertViewHas('totalExpense', fn ($v) => abs($v - 1750.0) < 0.01);
    $response->assertViewHas('totalVouchers', fn ($v) => $v === 3);
    $response->assertViewHas('cashExpense', fn ($v) => abs($v - 1000.0) < 0.01);
    $response->assertViewHas('bankExpense', fn ($v) => abs($v - 500.0) < 0.01);
    // bKash/Nagad/Rocket are the remainder of the total.
    $response->assertViewHas('walletExpense', fn ($v) => abs($v - 250.0) < 0.01);
});

test('category stats carry the correct share of the total', function () {
    $today = now()->toDateString();

    makeExpense($this->branch->id, $this->rent->id, 'EXP-R1', 750, 'cash', $today);
    makeExpense($this->branch->id, $this->rent->id, 'EXP-R2', 250, 'cash', $today);
    makeExpense($this->branch->id, $this->utility->id, 'EXP-U1', 1000, 'cash', $today);

    $response = $this->actingAs($this->user)->get(route('reports.expenses', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    $response->assertViewHas('categoryStats', function ($stats) {
        $rent = $stats->firstWhere('name', 'Rent');
        $utility = $stats->firstWhere('name', 'Utility');

        return $rent !== null
            && abs($rent['total'] - 1000.0) < 0.01
            && $rent['vouchers'] === 2
            && abs($rent['percent'] - 50.0) < 0.05
            && $utility !== null
            && abs($utility['total'] - 1000.0) < 0.01
            && abs($utility['percent'] - 50.0) < 0.05;
    });
});

test('the category filter narrows every total', function () {
    $today = now()->toDateString();

    makeExpense($this->branch->id, $this->rent->id, 'EXP-R', 900, 'cash', $today);
    makeExpense($this->branch->id, $this->utility->id, 'EXP-U', 100, 'cash', $today);

    $response = $this->actingAs($this->user)->get(route('reports.expenses', [
        'from_date' => $today,
        'to_date' => $today,
        'category_id' => $this->rent->id,
    ]));

    $response->assertOk();

    // Totals must reflect the filter, not the whole set.
    $response->assertViewHas('totalExpense', fn ($v) => abs($v - 900.0) < 0.01);
    $response->assertViewHas('totalVouchers', fn ($v) => $v === 1);
});

test('the payment-method filter narrows every total', function () {
    $today = now()->toDateString();

    makeExpense($this->branch->id, $this->rent->id, 'EXP-C', 400, 'cash', $today);
    makeExpense($this->branch->id, $this->rent->id, 'EXP-B', 600, 'bank', $today);

    $response = $this->actingAs($this->user)->get(route('reports.expenses', [
        'from_date' => $today,
        'to_date' => $today,
        'payment_method' => 'bank',
    ]));

    $response->assertOk();

    $response->assertViewHas('totalExpense', fn ($v) => abs($v - 600.0) < 0.01);
    $response->assertViewHas('cashExpense', fn ($v) => abs($v) < 0.01);
    $response->assertViewHas('bankExpense', fn ($v) => abs($v - 600.0) < 0.01);
});

test('the search filter matches voucher, reference and note', function () {
    $today = now()->toDateString();

    makeExpense($this->branch->id, $this->rent->id, 'EXP-ALPHA', 300, 'cash', $today);
    makeExpense($this->branch->id, $this->rent->id, 'EXP-BETA', 700, 'cash', $today);

    $response = $this->actingAs($this->user)->get(route('reports.expenses', [
        'from_date' => $today,
        'to_date' => $today,
        'search' => 'ALPHA',
    ]));

    $response->assertOk();

    $response->assertViewHas('totalExpense', fn ($v) => abs($v - 300.0) < 0.01);
});

test('the date range excludes expenses outside it', function () {
    $today = now()->toDateString();
    $lastMonth = now()->subMonthNoOverflow()->toDateString();

    makeExpense($this->branch->id, $this->rent->id, 'EXP-IN', 200, 'cash', $today);
    makeExpense($this->branch->id, $this->rent->id, 'EXP-OUT', 800, 'cash', $lastMonth);

    $response = $this->actingAs($this->user)->get(route('reports.expenses', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    $response->assertViewHas('totalExpense', fn ($v) => abs($v - 200.0) < 0.01);
});

test('csv export covers the whole filtered set, not just the page', function () {
    $today = now()->toDateString();

    // 30 rows: more than one 25-row page.
    for ($i = 1; $i <= 30; $i++) {
        makeExpense(
            $this->branch->id,
            $this->rent->id,
            'EXP-CSV-'.$i,
            10.0 * $i,
            'cash',
            $today
        );
    }

    $csv = $this->actingAs($this->user)->get(route('reports.expenses', [
        'from_date' => $today,
        'to_date' => $today,
        'export' => 'csv',
    ]))->streamedContent();

    $lines = array_values(array_filter(explode("\n", trim($csv))));

    // 1 header + 30 rows.
    expect($lines)->toHaveCount(31);
    expect($csv)->toContain('EXP-CSV-1')
        ->and($csv)->toContain('EXP-CSV-30');
});

test('the expense report is linked from the reports hub', function () {
    $this->actingAs($this->user)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertSee(route('reports.expenses', absolute: false), false);
});
