<?php

use App\Helpers\CsvHelper;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('csv cells are escaped and formula injection is neutralised', function () {
    expect(CsvHelper::cell('=SUM(A1)'))->toBe("'=SUM(A1)")
        ->and(CsvHelper::cell('+123'))->toBe("'+123")
        ->and(CsvHelper::cell('-5'))->toBe("'-5")
        ->and(CsvHelper::cell('@cmd'))->toBe("'@cmd")
        ->and(CsvHelper::cell(null))->toBe('')
        ->and(CsvHelper::cell(12.5))->toBe('12.5')
        ->and(CsvHelper::cell('plain'))->toBe('plain');
});

test('report csv export streams a csv attachment containing the header row', function () {
    $branch = Branch::create(['name' => 'Main', 'code' => 'BR-CSV', 'is_main' => true, 'status' => 'active']);
    session(['active_branch_id' => $branch->id]);

    $user = User::factory()->create(['branch_id' => $branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $privilege = Privilege::firstOrCreate(
        ['slug' => 'reports.view'],
        ['name' => 'Reports']
    );
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $user->assignRole($role);

    $customer = Customer::create([
        'name' => 'Rahim', 'phone' => '01700000001', 'status' => 'active',
    ]);

    Sale::create([
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'invoice_no' => 'INV-CSV-1',
        'sale_date' => now()->toDateString(),
        'subtotal' => 500,
        'discount' => 0,
        'vat_percent' => 0,
        'vat_amount' => 0,
        'grand_total' => 500,
        'paid_amount' => 500,
        'due_amount' => 0,
        'payment_method' => 'cash',
        'payment_status' => 'paid',
    ]);

    $response = $this->actingAs($user)->get(route('reports.sales', ['export' => 'csv']));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $content = $response->streamedContent();

    expect($content)->toContain('Invoice')
        ->and($content)->toContain('INV-CSV-1');

    // UTF-8 BOM present for Bangla/Excel compatibility
    expect(substr($content, 0, 3))->toBe("\xEF\xBB\xBF");
});

test('a report range includes sales on the end date itself', function () {
    $branch = Branch::create(['name' => 'Main', 'code' => 'BR-END', 'is_main' => true, 'status' => 'active']);
    session(['active_branch_id' => $branch->id]);

    $user = User::factory()->create(['branch_id' => $branch->id]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $privilege = Privilege::firstOrCreate(
        ['slug' => 'reports.view'],
        ['name' => 'Reports']
    );
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $user->assignRole($role);

    $today = now()->toDateString();

    Sale::create([
        'branch_id' => $branch->id,
        'user_id' => $user->id,
        'invoice_no' => 'INV-TODAY-1',
        'sale_date' => $today,
        'subtotal' => 100,
        'discount' => 0,
        'vat_percent' => 0,
        'vat_amount' => 0,
        'grand_total' => 100,
        'paid_amount' => 100,
        'due_amount' => 0,
        'payment_method' => 'cash',
        'payment_status' => 'paid',
    ]);

    // A from=to=today range must still find today's sale.
    $response = $this->actingAs($user)->get(route('reports.sales', [
        'from_date' => $today,
        'to_date' => $today,
        'export' => 'csv',
    ]));

    $response->assertOk();
    expect($response->streamedContent())->toContain('INV-TODAY-1');
});
