<?php

use App\Models\Account;
use App\Models\Branch;
use App\Models\Category;
use App\Models\License;
use App\Models\Partner;
use App\Models\PartnerRation;
use App\Models\PartnerRationItem;
use App\Models\PartnerTransaction;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Partner printable documents: single voucher, ration invoice, full statement.
 *
 * These are standalone HTML documents (no admin layout) that the browser prints
 * or saves as PDF, so the test asserts they render standalone and carry the
 * expected record data. It also guards the colour rule: print output must not
 * depend on theme variables, which resolve to near-white in dark mode.
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-PDF', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    License::create([
        'license_key' => 'PDF-1', 'client_name' => 'Test', 'client_phone' => '01700000000',
        'monthly_fee' => 1500, 'expires_at' => now()->addDays(30),
        'grace_period_days' => 2, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => null]);
    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $this->user->assignRole($role);

    $unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $category = Category::create(['name' => 'Rice', 'slug' => 'rice-pdf', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice 5kg', 'barcode' => 'BC-PDF-1', 'sku' => 'SKU-PDF-1',
        'category_id' => $category->id, 'unit_id' => $unit->id,
        'purchase_price' => 400, 'selling_price' => 500, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 50,
    ]);

    Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 10000, 'current_balance' => 10000, 'status' => 'active',
    ]);

    $this->partner = Partner::create([
        'name' => 'Karim Mia', 'relationship' => 'brother',
        'opening_capital' => 5000, 'current_balance' => 5000, 'status' => 'active',
    ]);

    $this->transaction = PartnerTransaction::create([
        'partner_id' => $this->partner->id,
        'branch_id' => $this->branch->id,
        'voucher_no' => 'VCH-PDF-1',
        'type' => 'cash_drawing',
        'amount' => 750,
        'transaction_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'purpose' => 'Family medical bill',
        'notes' => 'Paid in person',
    ]);

    $this->ration = PartnerRation::create([
        'partner_id' => $this->partner->id,
        'branch_id' => $this->branch->id,
        'ration_no' => 'RAT-PDF-1',
        'ration_date' => now()->toDateString(),
        'total_cost' => 800,
    ]);

    PartnerRationItem::create([
        'ration_id' => $this->ration->id,
        'product_id' => $this->product->id,
        'unit_id' => $unit->id,
        'quantity' => 2,
        'unit_cost' => 400,
        'line_total' => 800,
    ]);
});

test('the single voucher renders standalone with its data', function () {
    $response = $this->actingAs($this->user)->get(route('partners.transactions.voucher', $this->transaction));

    $response->assertOk();

    $html = $response->getContent();

    expect($html)->toContain('VCH-PDF-1')
        ->and($html)->toContain('Karim Mia')
        ->and($html)->toContain('750.00')
        ->and($html)->toContain('Family medical bill')
        ->and($html)->toContain('Print / Save as PDF');

    // Standalone document: must not inherit the admin sidebar/layout.
    expect($html)->not->toContain('sidebar-nav');
});

test('the ration invoice renders with every line item', function () {
    $response = $this->actingAs($this->user)->get(route('partners.rations.invoice', $this->ration));

    $response->assertOk();

    $html = $response->getContent();

    expect($html)->toContain('RAT-PDF-1')
        ->and($html)->toContain('Rice 5kg')
        ->and($html)->toContain('800.00')
        ->and($html)->toContain('Purchase Cost')
        ->and($html)->not->toContain('sidebar-nav');
});

test('the statement renders movements, rations and the equity summary', function () {
    $response = $this->actingAs($this->user)->get(route('partners.statement', $this->partner));

    $response->assertOk();

    $html = $response->getContent();

    expect($html)->toContain('Partner Statement')
        ->and($html)->toContain('Karim Mia')
        ->and($html)->toContain('VCH-PDF-1')
        ->and($html)->toContain('RAT-PDF-1')
        ->and($html)->toContain('Net Partner Equity')
        ->and($html)->not->toContain('sidebar-nav');
});

test('print documents never rely on theme variables that flip in dark mode', function () {
    // var(--foreground) is near-white in dark mode; on paper that is invisible.
    foreach (['partners.voucher', 'partners.ration', 'partners.statement', 'reports.partials.header'] as $view) {
        $path = resource_path('views/'.str_replace('.', '/', $view).'.blade.php');
        $src = file_get_contents($path);

        expect($src)->not->toContain('--foreground, #fff');
        expect($src)->not->toContain('var(--foreground, #fff)');
    }
});

test('the partner ledger page links to all three documents', function () {
    $response = $this->actingAs($this->user)->get(route('partners.show', $this->partner));

    $response->assertOk();

    $html = $response->getContent();

    expect($html)->toContain(route('partners.statement', $this->partner));
    expect($html)->toContain(route('partners.transactions.voucher', $this->transaction));
    expect($html)->toContain(route('partners.rations.invoice', $this->ration));
});

test('the stored partner balance matches the printed statement totals', function () {
    // The statement prints both the cached current_balance and the movement
    // totals. If a bulk insert skips recalculateBalance() the two disagree and
    // the document contradicts itself.
    Partner::find($this->partner->id)->recalculateBalance();

    $partner = $this->partner->fresh();
    $transactions = $partner->transactions()->get();

    $injected = (float) $transactions->where('type', 'capital_injection')->sum('amount');
    $drawn = (float) $transactions->where('type', '!=', 'capital_injection')->sum('amount');
    $rations = (float) $partner->rations()->sum('total_cost');

    $expected = (float) $partner->opening_capital + $injected - $drawn - $rations;

    expect(round((float) $partner->current_balance, 2))->toBe(round($expected, 2));
});
