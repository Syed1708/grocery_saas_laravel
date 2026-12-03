<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockTransfer;
use App\Models\StockWastage;
use App\Models\Unit;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->from = Branch::create(['name' => 'Main', 'code' => 'BR-A', 'is_main' => true, 'status' => 'active']);
    $this->to = Branch::create(['name' => 'Outlet', 'code' => 'BR-B', 'is_main' => false, 'status' => 'active']);

    session(['active_branch_id' => $this->from->id]);

    $this->user = User::factory()->create(['branch_id' => $this->from->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    foreach (['inventory.transfer', 'inventory.wastage'] as $slug) {
        $privilege = Privilege::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $role->privileges()->syncWithoutDetaching([$privilege->id]);
    }
    $this->user->assignRole($role);

    $this->unit = Unit::create(['name' => 'Kg', 'short_code' => 'kg', 'allow_decimal' => true, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Rice', 'slug' => 'rice-inv', 'status' => 'active']);

    $this->product = Product::create([
        'name' => 'Miniket Rice', 'barcode' => 'BC-INV-1', 'sku' => 'SKU-INV-1',
        'category_id' => $this->category->id, 'unit_id' => $this->unit->id,
        'purchase_price' => 60, 'selling_price' => 70, 'alert_quantity' => 5, 'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $this->product->id, 'branch_id' => $this->from->id, 'quantity' => 100,
    ]);
});

test('dispatching a transfer removes stock from the source branch', function () {
    $this->actingAs($this->user)->post(route('stock-transfers.store'), [
        'transfer_no' => 'TR-TEST-1',
        'dispatch_date' => now()->toDateString(),
        'to_branch_id' => $this->to->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 25]],
    ])->assertRedirect(route('stock-transfers.index'));

    expect((float) ProductStock::where('product_id', $this->product->id)->where('branch_id', $this->from->id)->value('quantity'))
        ->toBe(75.00);

    // Destination stock does not exist yet — it only appears on receipt.
    expect(ProductStock::where('product_id', $this->product->id)->where('branch_id', $this->to->id)->exists())
        ->toBeFalse();
});

test('receiving a transfer moves stock to the destination and completes it', function () {
    $this->actingAs($this->user)->post(route('stock-transfers.store'), [
        'transfer_no' => 'TR-TEST-2',
        'dispatch_date' => now()->toDateString(),
        'to_branch_id' => $this->to->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 25]],
    ]);

    $transfer = StockTransfer::where('transfer_no', 'TR-TEST-2')->firstOrFail();
    $item = $transfer->items()->first();

    $this->actingAs($this->user)->post(route('stock-transfers.receive', $transfer), [
        'receive_date' => now()->toDateString(),
        'items' => [[
            'id' => $item->id,
            'quantity_received' => 23,
            'transit_damage' => 2,
        ]],
    ])->assertRedirect(route('stock-transfers.show', $transfer));

    expect($transfer->fresh()->status)->toBe('completed')
        ->and((float) ProductStock::where('product_id', $this->product->id)->where('branch_id', $this->to->id)->value('quantity'))
        ->toBe(23.00);

    // Transit damage is auto-logged as a destination-branch wastage.
    // Query unscoped: the active branch is the source, so the branch scope would hide it.
    $wastage = StockWastage::withoutGlobalScopes()->where('branch_id', $this->to->id)->first();
    expect($wastage)->not->toBeNull()
        ->and((float) $wastage->total_quantity)->toBe(2.00)
        ->and((float) $wastage->total_cost)->toBe(120.00);
});

test('receipt is rejected when received plus damaged does not equal sent', function () {
    $this->actingAs($this->user)->post(route('stock-transfers.store'), [
        'transfer_no' => 'TR-TEST-3',
        'dispatch_date' => now()->toDateString(),
        'to_branch_id' => $this->to->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 10]],
    ]);

    $transfer = StockTransfer::where('transfer_no', 'TR-TEST-3')->firstOrFail();
    $item = $transfer->items()->first();

    // 5 received + 0 damaged != 10 sent
    $this->actingAs($this->user)->post(route('stock-transfers.receive', $transfer), [
        'receive_date' => now()->toDateString(),
        'items' => [[
            'id' => $item->id,
            'quantity_received' => 5,
            'transit_damage' => 0,
        ]],
    ])->assertSessionHasErrors('items');

    expect($transfer->fresh()->status)->toBe('dispatched');
});

test('cancelling a dispatched transfer returns stock to the source', function () {
    $this->actingAs($this->user)->post(route('stock-transfers.store'), [
        'transfer_no' => 'TR-TEST-4',
        'dispatch_date' => now()->toDateString(),
        'to_branch_id' => $this->to->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 40]],
    ]);

    $transfer = StockTransfer::where('transfer_no', 'TR-TEST-4')->firstOrFail();

    expect((float) ProductStock::where('product_id', $this->product->id)->where('branch_id', $this->from->id)->value('quantity'))->toBe(60.00);

    $this->actingAs($this->user)->post(route('stock-transfers.cancel', $transfer));

    expect($transfer->fresh()->status)->toBe('cancelled')
        ->and((float) ProductStock::where('product_id', $this->product->id)->where('branch_id', $this->from->id)->value('quantity'))
        ->toBe(100.00);
});

test('recording wastage deducts stock and deleting it restores stock', function () {
    $this->actingAs($this->user)->post(route('wastages.store'), [
        'wastage_no' => 'WST-TEST-1',
        'date' => now()->toDateString(),
        'reason' => 'rotten_perishable',
        'items' => [['product_id' => $this->product->id, 'quantity' => 8]],
    ])->assertRedirect(route('wastages.index'));

    expect((float) ProductStock::where('product_id', $this->product->id)->where('branch_id', $this->from->id)->value('quantity'))
        ->toBe(92.00);

    $wastage = StockWastage::where('wastage_no', 'WST-TEST-1')->firstOrFail();
    expect((float) $wastage->total_cost)->toBe(480.00); // 8 x 60

    $this->actingAs($this->user)->delete(route('wastages.destroy', $wastage));

    expect((float) ProductStock::where('product_id', $this->product->id)->where('branch_id', $this->from->id)->value('quantity'))
        ->toBe(100.00);
});

test('wastage is refused when stock is insufficient', function () {
    $this->actingAs($this->user)->post(route('wastages.store'), [
        'wastage_no' => 'WST-TEST-2',
        'date' => now()->toDateString(),
        'reason' => 'broken_damaged',
        'items' => [['product_id' => $this->product->id, 'quantity' => 500]],
    ])->assertSessionHasErrors('items');

    expect(StockWastage::where('wastage_no', 'WST-TEST-2')->exists())->toBeFalse();
});

test('inventory pages render', function () {
    $this->actingAs($this->user)->get(route('stock-transfers.index'))->assertOk();
    $this->actingAs($this->user)->get(route('stock-transfers.create'))->assertOk();
    $this->actingAs($this->user)->get(route('wastages.index'))->assertOk();
    $this->actingAs($this->user)->get(route('wastages.create'))->assertOk();
});
