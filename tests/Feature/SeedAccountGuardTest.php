<?php

use App\Models\User;
use Database\Seeders\Module1Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/**
 * Demo-account production guard.
 *
 * The five documented logins all share the password "password123" and are
 * seeded by Module1Seeder, which `composer setup` runs via `db:seed --force`.
 * Nothing previously stopped that from happening on a live server, so a
 * deployed install could ship with a published super-admin login.
 *
 * These tests pin the rule: demo accounts only in local/development/testing
 * (or an explicit SEED_DEMO_ACCOUNTS opt-in); anywhere else the seeder either
 * uses operator-supplied credentials or refuses outright.
 */

/** Run the seeder directly: the artisan wrapper prompts in non-local envs. */
function runModule1Seeder(): void
{
    (new Module1Seeder)->run();
}

beforeEach(function () {
    $this->originalEnv = app()->environment();
});

afterEach(function () {
    app()->detectEnvironment(fn () => $this->originalEnv);
});

test('demo accounts are seeded in local and testing', function () {
    expect(app()->environment())->toBe('testing');

    runModule1Seeder();

    foreach ([
        'vendor@grocery.test',
        'superadmin@grocery.test',
        'admin@madina.test',
        'manager@madina.test',
        'cashier@madina.test',
    ] as $email) {
        expect(User::where('email', $email)->exists())->toBeTrue("{$email} was not seeded");
    }
});

test('the published password is never used outside local and testing', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['seeding.demo_accounts' => false]);

    expect(fn () => runModule1Seeder())
        ->toThrow(RuntimeException::class, 'Refusing to create demo accounts');

    expect(User::where('email', 'superadmin@grocery.test')->exists())->toBeFalse()
        ->and(User::count())->toBe(0);
});

test('an explicit admin is created from credentials outside local and testing', function () {
    app()->detectEnvironment(fn () => 'production');

    config([
        'seeding.demo_accounts' => false,
        'seeding.admin.email' => 'owner@myshop.test',
        'seeding.admin.password' => 'a-very-strong-secret',
        'seeding.admin.name' => 'Shop Owner',
    ]);

    runModule1Seeder();

    $admin = User::where('email', 'owner@myshop.test')->first();

    expect($admin)->not->toBeNull()
        ->and(Hash::check('a-very-strong-secret', $admin->password))->toBeTrue()
        ->and($admin->hasRole('super-admin'))->toBeTrue();

    // The published demo logins must not have been created.
    expect(User::where('email', 'superadmin@grocery.test')->exists())->toBeFalse();
});

test('a production re-seed leaves existing accounts alone', function () {
    $existing = User::factory()->create(['email' => 'real@shop.test']);

    app()->detectEnvironment(fn () => 'production');
    config(['seeding.demo_accounts' => false]);

    runModule1Seeder();

    expect(User::count())->toBe(1)
        ->and(User::where('email', 'superadmin@grocery.test')->exists())->toBeFalse()
        ->and(User::find($existing->id))->not->toBeNull();
});

test('an explicit demo opt-in still seeds the accounts outside local', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['seeding.demo_accounts' => true]);

    runModule1Seeder();

    expect(User::where('email', 'superadmin@grocery.test')->exists())->toBeTrue();
});
