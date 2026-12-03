<?php

use App\Models\Branch;
use App\Models\License;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::create([
        'name' => 'Main', 'code' => 'BR-UI', 'is_main' => true, 'status' => 'active',
    ]);

    session(['active_branch_id' => $this->branch->id]);

    License::create([
        'license_key' => 'TEST-UI-1',
        'client_name' => 'Test Shop',
        'client_phone' => '01700000000',
        'monthly_fee' => 1500,
        'expires_at' => now()->addDays(30),
        'grace_period_days' => 2,
        'status' => 'active',
    ]);
});

test('admin sidebar renders with grouped resources and no debug output', function () {
    $admin = User::factory()->create(['branch_id' => null]);

    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $admin->assignRole($role);

    $response = $this->actingAs($admin)->get(route('tyro-dashboard.index'));

    $response->assertOk();

    $html = $response->getContent();

    // Grouped sections from config must render.
    expect($html)->toContain('Inventory Movement');
    expect($html)->toContain('Family Ledger');
    expect($html)->toContain('Administration');
    expect($html)->toContain('Users');

    // The debug artefacts must never reach the browser.
    expect($html)->not->toContain('Sidebar Debugger');
    expect($html)->not->toContain('resourcesByGroup');
});

test('cashier user sidebar renders its own layout without leaking privileges', function () {
    $cashier = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'cashier'], ['name' => 'Cashier']);
    $privilege = Privilege::firstOrCreate(['slug' => 'pos.access'], ['name' => 'POS']);
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $cashier->assignRole($role);

    $response = $this->actingAs($cashier)->get(route('tyro-dashboard.index'));

    $response->assertOk();

    $html = $response->getContent();

    expect($html)->not->toContain('Sidebar Debugger');
    expect($html)->not->toContain('resourcesByGroup');

    // Staff must not see the admin-only RBAC section.
    expect($html)->not->toContain('Administration');
});

test('a staff user cannot reach a module they lack the privilege for', function () {
    $cashier = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'cashier'], ['name' => 'Cashier']);
    $privilege = Privilege::firstOrCreate(['slug' => 'pos.access'], ['name' => 'POS']);
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $cashier->assignRole($role);

    // No products.view -> redirected away by CheckModulePrivilege
    $this->actingAs($cashier)->get('/products')->assertRedirect(route('tyro-dashboard.index'));
});

test('granting the privilege lets the same staff user in', function () {
    $manager = User::factory()->create(['branch_id' => $this->branch->id]);

    $role = Role::firstOrCreate(['slug' => 'manager'], ['name' => 'Manager']);
    $privilege = Privilege::firstOrCreate(['slug' => 'products.view'], ['name' => 'Products view']);
    $role->privileges()->syncWithoutDetaching([$privilege->id]);
    $manager->assignRole($role);

    $this->actingAs($manager)->get('/products')->assertOk();
});

test('accounting fund transfer and stock transfer are distinct pages', function () {
    $admin = User::factory()->create(['branch_id' => null]);
    $role = Role::firstOrCreate(['slug' => 'owner'], ['name' => 'Owner']);
    $admin->assignRole($role);

    expect(route('transfers.create', [], false))->toBe('/transfers/create');
    expect(route('stock-transfers.index', [], false))->toBe('/stock-transfers');

    // The accounting create page must render, not be hijacked by stock transfers.
    $this->actingAs($admin)->get(route('transfers.create'))->assertOk();
    $this->actingAs($admin)->get(route('stock-transfers.index'))->assertOk();
});
