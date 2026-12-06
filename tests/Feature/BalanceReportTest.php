<?php

use App\Models\Branch;
use App\Models\Department;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\License;
use App\Models\Payroll;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StaffProfile;
use App\Models\Supplier;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Daily Financial & Balance Sheet regression tests.
 *
 * The report previously produced a large negative "In Hand" every time, for
 * two independent reasons:
 *
 * 1. Payroll fell back to payrolls.created_at when salary_date was absent from
 *    its candidate list. A whole payroll history created in one instant was
 *    charged to whichever day the report covered.
 * 2. Receipts counted only cash + mixed sales while subtracting every
 *    purchase/expense/salary, so any shop taking cards or bKash showed a
 *    structural deficit.
 *
 * These tests pin both behaviours.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-BAL', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    License::create([
        'license_key' => 'BAL-1', 'client_name' => 'Test', 'client_phone' => '01700000000',
        'monthly_fee' => 1500, 'expires_at' => now()->addDays(30),
        'grace_period_days' => 2, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);
    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $this->user->assignRole($role);

    $this->supplier = Supplier::create([
        'name' => 'Dealer', 'phone' => '01811111111',
        'opening_due' => 0, 'current_due' => 0, 'status' => 'active',
    ]);

    $this->expenseCategory = ExpenseCategory::create([
        'name' => 'Rent', 'code' => 'RENT-BAL', 'status' => 'active',
    ]);

    $this->department = Department::create(['name' => 'Sales', 'code' => 'DEP-BAL', 'status' => 'active']);

    $this->staff = StaffProfile::create([
        'branch_id' => $this->branch->id, 'department_id' => $this->department->id,
        'name' => 'Rahim', 'phone' => '01911111111', 'designation' => 'Cashier',
        'joining_date' => now()->toDateString(), 'basic_salary' => 15000, 'status' => 'active',
    ]);
});

function makeBalanceSale(int $branchId, int $userId, string $method, float $paid, string $date): Sale
{
    return Sale::create([
        'branch_id' => $branchId,
        'user_id' => $userId,
        'invoice_no' => 'INV-BAL-'.uniqid(),
        'sale_date' => $date,
        'subtotal' => $paid,
        'discount' => 0,
        'vat_percent' => 0,
        'vat_amount' => 0,
        'grand_total' => $paid,
        'paid_amount' => $paid,
        'due_amount' => 0,
        'payment_method' => $method,
        'payment_status' => 'paid',
    ]);
}

function makeBalancePayroll(int $branchId, ?int $staffId, float $net, string $salaryDate): Payroll
{
    return Payroll::create([
        'branch_id' => $branchId,
        'staff_id' => $staffId,
        'month' => (string) now()->format('m'),
        'year' => (int) now()->format('Y'),
        'salary_date' => $salaryDate,
        'basic_salary' => $net,
        'allowance' => 0,
        'overtime_amount' => 0,
        'advance_deduction' => 0,
        'penalty_deduction' => 0,
        'net_salary' => $net,
        'payment_method' => 'cash',
        'payment_status' => 'paid',
        'payslip_no' => 'PS-BAL-'.uniqid(),
    ]);
}

test('receipts include every payment channel, not just cash', function () {
    $today = now()->toDateString();

    makeBalanceSale($this->branch->id, $this->user->id, 'cash', 1000, $today);
    makeBalanceSale($this->branch->id, $this->user->id, 'bkash', 2000, $today);
    makeBalanceSale($this->branch->id, $this->user->id, 'bank', 3000, $today);
    makeBalanceSale($this->branch->id, $this->user->id, 'card', 4000, $today);

    $response = $this->actingAs($this->user)->get(route('reports.balance', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    // Total receipts must equal all four channels: 10,000.
    $response->assertViewHas('totalReceipts', fn ($v) => abs($v - 10000.0) < 0.01);
    $response->assertViewHas('salesReceived', fn ($v) => abs($v - 10000.0) < 0.01);
    $response->assertViewHas('totalInHand', fn ($v) => abs($v - 10000.0) < 0.01);
})->group('balance');

test('payroll is filtered by salary_date, not created_at', function () {
    $today = now()->toDateString();

    makeBalanceSale($this->branch->id, $this->user->id, 'cash', 5000, $today);

    // Payroll for a different month, created today. It must NOT be charged
    // to today's report.
    makeBalancePayroll(
        $this->branch->id,
        $this->staff->id,
        9000,
        now()->subMonthsNoOverflow(3)->toDateString()
    );

    $response = $this->actingAs($this->user)->get(route('reports.balance', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    // No salary should land in today's window.
    $response->assertViewHas('salaryExpense', fn ($v) => abs($v) < 0.01);
    $response->assertViewHas('totalInHand', fn ($v) => abs($v - 5000.0) < 0.01);
})->group('balance');

test('payroll matching the period is still counted', function () {
    $today = now()->toDateString();

    makeBalanceSale($this->branch->id, $this->user->id, 'cash', 10000, $today);
    makeBalancePayroll($this->branch->id, $this->staff->id, 4000, $today);

    $response = $this->actingAs($this->user)->get(route('reports.balance', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    $response->assertViewHas('salaryExpense', fn ($v) => abs($v - 4000.0) < 0.01);
    $response->assertViewHas('totalInHand', fn ($v) => abs($v - 6000.0) < 0.01);
})->group('balance');

test('payroll is branch-isolated', function () {
    $other = Branch::create([
        'name' => 'Other', 'code' => 'BR-BAL-2', 'is_main' => false, 'status' => 'active',
    ]);

    $today = now()->toDateString();

    makeBalanceSale($this->branch->id, $this->user->id, 'cash', 5000, $today);

    $otherStaff = StaffProfile::create([
        'branch_id' => $other->id, 'department_id' => $this->department->id,
        'name' => 'Karim', 'phone' => '01922222222', 'designation' => 'Cashier',
        'joining_date' => now()->toDateString(), 'basic_salary' => 15000, 'status' => 'active',
    ]);

    // Payroll belonging to a different branch on the same day.
    makeBalancePayroll($other->id, $otherStaff->id, 7000, $today);

    $response = $this->actingAs($this->user)->get(route('reports.balance', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    // The other branch's salary must not reduce this branch's cash.
    $response->assertViewHas('salaryExpense', fn ($v) => abs($v) < 0.01);
    $response->assertViewHas('totalInHand', fn ($v) => abs($v - 5000.0) < 0.01);
})->group('balance');

test('a profitable day does not render a negative net movement', function () {
    $today = now()->toDateString();

    makeBalanceSale($this->branch->id, $this->user->id, 'cash', 5000, $today);
    makeBalanceSale($this->branch->id, $this->user->id, 'bkash', 7000, $today);

    Expense::create([
        'branch_id' => $this->branch->id,
        'category_id' => $this->expenseCategory->id,
        'voucher_no' => 'EXP-BAL-'.uniqid(),
        'expense_date' => $today,
        'amount' => 1500,
        'payment_method' => 'cash',
    ]);

    Purchase::create([
        'branch_id' => $this->branch->id,
        'supplier_id' => $this->supplier->id,
        'chalan_no' => 'PUR-BAL-'.uniqid(),
        'purchase_date' => $today,
        'payment_method' => 'cash',
        'payment_status' => 'paid',
        'subtotal' => 2000,
        'discount' => 0,
        'grand_total' => 2000,
        'paid_amount' => 2000,
        'due_amount' => 0,
    ]);

    $response = $this->actingAs($this->user)->get(route('reports.balance', [
        'from_date' => $today,
        'to_date' => $today,
    ]));

    $response->assertOk();

    // 12,000 in, 3,500 out => +8,500.
    $response->assertViewHas('totalInHand', fn ($v) => abs($v - 8500.0) < 0.01);
})->group('balance');
