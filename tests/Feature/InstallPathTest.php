<?php

use App\Models\Branch;
use App\Models\License;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/**
 * Install-path guard.
 *
 * `composer setup` used to run `migrate` without `db:seed`, so a fresh install
 * came up with zero users, zero roles and zero privileges — nobody could log
 * in. These tests assert the documented setup produces a usable system, so the
 * installer can never silently regress to an unusable state.
 */
test('the seeder creates a loginable system', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBeGreaterThan(0);
    expect(DB::table('roles')->count())->toBeGreaterThan(0);
    expect(DB::table('privileges')->count())->toBeGreaterThan(0);
    expect(Branch::count())->toBeGreaterThan(0);
    expect(License::count())->toBeGreaterThan(0);
});

test('each documented seed account has a working role and password', function (string $email, string $role) {
    $this->seed(DatabaseSeeder::class);

    $user = User::where('email', $email)->first();

    expect($user)->not->toBeNull("seeded user {$email} is missing");
    expect($user->hasRole($role))->toBeTrue("{$email} does not hold the {$role} role");
    expect(Hash::check('password123', $user->password))->toBeTrue("{$email} password does not verify");
})->with([
    ['superadmin@grocery.test', 'super-admin'],
    ['vendor@grocery.test', 'vendor'],
    ['admin@madina.test', 'admin'],
    ['manager@madina.test', 'manager'],
    ['cashier@madina.test', 'cashier'],
]);

test('the owner role referenced across the app is actually seeded', function () {
    // BranchScope, SetActiveBranch, BranchController, CheckModulePrivilege and
    // config/tyro-dashboard.php all reference 'owner'. If the seeder never
    // creates it, those code paths silently never match.
    $this->seed(DatabaseSeeder::class);

    expect(DB::table('roles')->where('slug', 'owner')->exists())->toBeTrue();
});

test('a seeded admin can reach the dashboard', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'admin@madina.test')->firstOrFail();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/products')
        ->assertOk();
});

test('the seeder is idempotent', function () {
    $this->seed(DatabaseSeeder::class);
    $first = [
        'users' => User::count(),
        'branches' => Branch::count(),
        'roles' => DB::table('roles')->count(),
    ];

    $this->seed(DatabaseSeeder::class);
    $second = [
        'users' => User::count(),
        'branches' => Branch::count(),
        'roles' => DB::table('roles')->count(),
    ];

    expect($second)->toBe($first, 're-seeding duplicated rows');
});
