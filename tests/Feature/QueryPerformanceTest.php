<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-Q', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    $this->unit = Unit::create(['name' => 'Pc', 'short_code' => 'pc', 'allow_decimal' => false, 'status' => 'active']);
    $this->category = Category::create(['name' => 'Misc', 'slug' => 'misc-q', 'status' => 'active']);
});

function makeProduct(int $i): Product
{
    $product = Product::create([
        'name' => "Product {$i}",
        'barcode' => "BC-Q-{$i}",
        'sku' => "SKU-Q-{$i}",
        'category_id' => test()->category->id,
        'unit_id' => test()->unit->id,
        'purchase_price' => 10,
        'selling_price' => 15,
        'alert_quantity' => 2,
        'status' => 'active',
    ]);

    ProductStock::create([
        'product_id' => $product->id,
        'branch_id' => test()->branch->id,
        'quantity' => 50,
    ]);

    return $product;
}

test('currentStock reads from an eager loaded relation without extra queries', function () {
    makeProduct(1);
    makeProduct(2);
    makeProduct(3);

    DB::enableQueryLog();

    $products = Product::with([
        'unit:id,short_code,name',
        'category:id,name',
        'stocks' => fn ($q) => $q->where('branch_id', $this->branch->id),
    ])->active()->get();

    // Simulate the POS grid calling currentStock() repeatedly per product.
    foreach ($products as $p) {
        $p->currentStock();
        $p->currentStock();
    }

    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // 1 products + 1 units + 1 categories + 1 stocks = 4, independent of row count.
    expect($queries)->toBe(4);
    expect($products->first()->currentStock())->toBe(50.0);
});

test('currentStock falls back to a query when the relation is not loaded', function () {
    $product = makeProduct(9);

    $fresh = Product::find($product->id);

    expect($fresh->relationLoaded('stocks'))->toBeFalse();
    expect($fresh->currentStock())->toBe(50.0);
});

test('parity columns exist and are fillable', function () {
    $product = makeProduct(20);
    $product->update([
        'description' => 'A sample product',
        'bulk_unit_name' => 'Carton',
        'conversion_factor' => 12,
    ]);

    $fresh = $product->fresh();
    expect($fresh->description)->toBe('A sample product')
        ->and($fresh->bulk_unit_name)->toBe('Carton')
        ->and((float) $fresh->conversion_factor)->toBe(12.0);

    $this->category->update(['image' => 'categories/misc.png']);
    expect($this->category->fresh()->image)->toBe('categories/misc.png');
});
