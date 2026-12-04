<?php

use App\Models\Account;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Partner;
use App\Models\PartnerRation;
use App\Models\PartnerTransaction;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Partner ledger rules from the blueprint (partner-actions.ts):
 *
 *  - a drawing (anything except CAPITAL_INJECTION) must not exceed the funding
 *    account's balance: "অপর্যাপ্ত ব্যালেন্স"
 *  - a ration must not take more stock than the branch holds, and the stock
 *    decrement must be atomic (updateMany with gte)
 *  - partner balance = opening + injections - drawings - rations
 */
beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-PT', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $privilege = Privilege::firstOrCreate(
        ['slug' => 'family.ledger'],
        ['name' => 'Family Ledger']
    );
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $this->user->assignRole($role);

    // Deliberately tiny so an over-drawing is obvious.
    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Cash', 'type' => 'cash',
        'opening_balance' => 500, 'current_balance' => 500, 'status' => 'active',
    ]);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-pt', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Rice', 'barcode' => 'BC-PT-1', 'sku' => 'SKU-PT-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 40, 'selling_price' => 60, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'quantity' => 10,
    ]);

    $this->partner = Partner::create([
        'name' => 'Karim', 'relationship' => 'brother',
        'opening_capital' => 1000, 'current_balance' => 1000, 'status' => 'active',
    ]);
});

test('a drawing larger than the account balance is refused', function () {
    $this->actingAs($this->user)->post(route('partners.transactions.store', $this->partner), [
        'type' => 'cash_drawing',
        'amount' => 5000,          // account only has 500
        'transaction_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'voucher_no' => 'VCH-PT-1',
    ]);

    // Nothing must be written and the account must not go negative.
    expect((float) $this->cash->fresh()->current_balance)->toBe(500.0)
        ->and(PartnerTransaction::where('voucher_no', 'VCH-PT-1')->exists())->toBeFalse();
});

test('a drawing within the account balance is allowed', function () {
    $this->actingAs($this->user)->post(route('partners.transactions.store', $this->partner), [
        'type' => 'cash_drawing',
        'amount' => 300,
        'transaction_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'voucher_no' => 'VCH-PT-2',
    ])->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(200.0);
});

test('a capital injection is not limited by the account balance', function () {
    $this->actingAs($this->user)->post(route('partners.transactions.store', $this->partner), [
        'type' => 'capital_injection',
        'amount' => 10000,
        'transaction_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'voucher_no' => 'VCH-PT-3',
    ])->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(10500.0);
});

test('a ration larger than branch stock is refused', function () {
    $this->actingAs($this->user)->post(route('partners.rations.store', $this->partner), [
        'ration_date' => now()->toDateString(),
        'ration_no' => 'RAT-PT-1',
        'items' => [['product_id' => $this->product->id, 'quantity' => 50]],
    ])->assertSessionHasErrors('items');

    expect((float) ProductStock::where('product_id', $this->product->id)
        ->where('branch_id', $this->branch->id)->value('quantity'))->toBe(10.0)
        ->and(PartnerRation::where('ration_no', 'RAT-PT-1')->exists())->toBeFalse();
});

test('partner balance follows opening + injections - drawings - rations', function () {
    // Drawing 200 of cash, ration 2 x 40 = 80.
    $this->actingAs($this->user)->post(route('partners.transactions.store', $this->partner), [
        'type' => 'cash_drawing',
        'amount' => 200,
        'transaction_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'voucher_no' => 'VCH-PT-4',
    ])->assertRedirect();

    $this->actingAs($this->user)->post(route('partners.rations.store', $this->partner), [
        'ration_date' => now()->toDateString(),
        'ration_no' => 'RAT-PT-2',
        'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
    ])->assertRedirect();

    expect((float) $this->partner->fresh()->current_balance)->toBe(720.0); // 1000 - 200 - 80
});
