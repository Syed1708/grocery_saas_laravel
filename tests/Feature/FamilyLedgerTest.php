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

beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-FAM', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->cash = Account::create([
        'branch_id' => $this->branch->id, 'name' => 'Counter Cash', 'type' => 'cash',
        'opening_balance' => 10000, 'current_balance' => 10000, 'status' => 'active',
    ]);

    $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $privilege = Privilege::firstOrCreate(
        ['slug' => 'family.ledger'],
        ['name' => 'Family Ledger']
    );
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $this->user->assignRole($role);

    $this->partner = Partner::create([
        'name' => 'Karim', 'relationship' => 'brother',
        'opening_capital' => 5000, 'current_balance' => 5000, 'status' => 'active',
    ]);
});

test('a capital injection increases the account and the partner equity', function () {
    $this->actingAs($this->user)
        ->post(route('partners.transactions.store', $this->partner), [
            'type' => 'capital_injection',
            'amount' => 2000,
            'transaction_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'voucher_no' => 'VCH-IN-1',
        ])->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(12000.00)
        ->and((float) $this->partner->fresh()->current_balance)->toBe(7000.00);
});

test('a drawing decreases the account and the partner equity', function () {
    $this->actingAs($this->user)
        ->post(route('partners.transactions.store', $this->partner), [
            'type' => 'cash_drawing',
            'amount' => 1500,
            'transaction_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'voucher_no' => 'VCH-OUT-1',
        ])->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(8500.00)
        ->and((float) $this->partner->fresh()->current_balance)->toBe(3500.00);
});

test('deleting a movement reverses the account effect', function () {
    $this->actingAs($this->user)
        ->post(route('partners.transactions.store', $this->partner), [
            'type' => 'cash_drawing',
            'amount' => 1000,
            'transaction_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'voucher_no' => 'VCH-OUT-2',
        ]);

    expect((float) $this->cash->fresh()->current_balance)->toBe(9000.00);

    $transaction = PartnerTransaction::where('voucher_no', 'VCH-OUT-2')->firstOrFail();

    $this->actingAs($this->user)
        ->delete(route('partners.transactions.destroy', $transaction))
        ->assertRedirect();

    expect((float) $this->cash->fresh()->current_balance)->toBe(10000.00)
        ->and((float) $this->partner->fresh()->current_balance)->toBe(5000.00);
});

test('home groceries deduct stock at purchase cost and reduce equity', function () {
    $unit = Unit::create(['name' => 'Piece', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $category = Category::create(['name' => 'Rice', 'slug' => 'rice-fam', 'status' => 'active']);

    $product = Product::create([
        'name' => 'Rice 5kg', 'barcode' => 'BC-FAM-1', 'sku' => 'SKU-FAM-1',
        'category_id' => $category->id, 'unit_id' => $unit->id,
        'purchase_price' => 400, 'selling_price' => 450, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $product->id, 'branch_id' => $this->branch->id, 'quantity' => 10,
    ]);

    $this->actingAs($this->user)
        ->post(route('partners.rations.store', $this->partner), [
            'ration_date' => now()->toDateString(),
            'ration_no' => 'RAT-TEST-1',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

    // 2 x 400 cost = 800 deducted from equity
    expect((float) $this->partner->fresh()->current_balance)->toBe(4200.00)
        ->and((float) ProductStock::where('product_id', $product->id)->first()->quantity)->toBe(8.00);

    $ration = PartnerRation::where('ration_no', 'RAT-TEST-1')->firstOrFail();

    $this->actingAs($this->user)
        ->delete(route('partners.rations.destroy', $ration))
        ->assertRedirect();

    expect((float) ProductStock::where('product_id', $product->id)->first()->quantity)->toBe(10.00)
        ->and((float) $this->partner->fresh()->current_balance)->toBe(5000.00);
});

test('home groceries are refused when branch stock is insufficient', function () {
    $unit = Unit::create(['name' => 'Piece', 'short_code' => 'pc2', 'allow_decimal' => false, 'status' => 'active']);
    $category = Category::create(['name' => 'Oil', 'slug' => 'oil-fam', 'status' => 'active']);

    $product = Product::create([
        'name' => 'Oil', 'barcode' => 'BC-FAM-2', 'sku' => 'SKU-FAM-2',
        'category_id' => $category->id, 'unit_id' => $unit->id,
        'purchase_price' => 200, 'selling_price' => 220, 'alert_quantity' => 1, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $product->id, 'branch_id' => $this->branch->id, 'quantity' => 1,
    ]);

    $this->actingAs($this->user)
        ->post(route('partners.rations.store', $this->partner), [
            'ration_date' => now()->toDateString(),
            'ration_no' => 'RAT-TEST-2',
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ])
        ->assertSessionHasErrors('items');

    expect((float) ProductStock::where('product_id', $product->id)->first()->quantity)->toBe(1.00)
        ->and(PartnerRation::where('ration_no', 'RAT-TEST-2')->exists())->toBeFalse();
});

test('partner pages render for an authorised user', function () {
    $this->actingAs($this->user)->get(route('partners.index'))->assertOk();
    $this->actingAs($this->user)->get(route('partners.show', $this->partner))->assertOk();
    $this->actingAs($this->user)->get(route('reports.family'))->assertOk();
    $this->actingAs($this->user)->get(route('reports.profit-loss'))->assertOk();
});
