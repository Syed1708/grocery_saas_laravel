<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\License;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class Module1Seeder extends Seeder
{
    public function run(): void
    {
        // ========================================================
        // 1. ROLES DEFINITION (5 Core Roles)
        // ========================================================
        $roles = [
            'super-admin' => 'Platform Super Admin (সফটওয়্যার ভেন্ডর / ফুল অ্যাক্সেস)',
            'admin' => 'Business Admin / Store Owner (দোকানের মালিক)',
            'owner' => 'Store Owner / Proprietor (প্রতিষ্ঠানের মালিক)',
            'manager' => 'Branch Manager (শাখা ম্যানেজার)',
            'cashier' => 'POS Cashier (কাউন্টার ক্যাশিয়ার)',
            'vendor' => 'Store Vendor (দোকানের ভেন্ডর)',
        ];

        $roleModels = [];
        foreach ($roles as $slug => $name) {
            $roleModels[$slug] = Role::firstOrCreate(
                ['slug' => $slug],
                ['name' => $name]
            );
        }

        // ========================================================
        // 2. PRIVILEGES DEFINITION
        // ========================================================
        $privileges = [
            // Branches
            'branches.manage' => 'Manage Store Branches & Outlets',
            'branches.switch' => 'Switch Between Active Branches',

            // POS & Sales
            'pos.access' => 'Access POS Counter Screen',
            'pos.sell' => 'Complete Sales & Issue Invoices',
            'pos.discount' => 'Apply Manual Discount at POS',
            'pos.due' => 'Collect Due from Customers (বাকি আদায়)',
            'sales.view' => 'View Sales List & Invoices',
            'sales.return' => 'Process Return of Sold Items',

            // Products & Stock
            'products.view' => 'View Products List',
            'products.manage' => 'Create and Manage Products',

            // Purchases & Suppliers
            'purchases.manage' => 'Manage Supplier Stock and Purchases',

            // Accounts & Expenses
            'expenses.manage' => 'Record and Review Expenses',
            'accounts.manage' => 'Manage Cash, Bank and MFS Accounts',

            // Staff & Payroll
            'staff.manage' => 'Manage Staff Profiles & Departments',
            'payroll.manage' => 'Manage Monthly Payroll & Advances',

            // Reports & Settings
            'reports.view' => 'View Financial and Sales Reports',
            'settings.manage' => 'Configure Store Settings and Units',
            'settings.managesubscription' => 'Manage Software License & Subscription',
            'users.manage' => 'Manage Staff Accounts and Roles',

            // Inventory Movement & Family Ledger
            'inventory.transfer' => 'Transfer Stock Between Branches',
            'inventory.wastage' => 'Record Stock Wastage and Damage',
            'purchases.return' => 'Return Stock to Suppliers',
            'purchases.order' => 'Raise and Convert Purchase Orders',
            'family.ledger' => 'Access Family / Partner Ledger',
        ];

        foreach ($privileges as $slug => $name) {
            Privilege::firstOrCreate(
                ['slug' => $slug],
                ['name' => $name]
            );
        }

        // ========================================================
        // 3. ASSIGN PRIVILEGES TO ROLES
        // ========================================================
        $allPrivileges = Privilege::all();

        // Super Admin, Admin, Owner & Vendor get ALL privileges
        $roleModels['super-admin']->privileges()->sync($allPrivileges->pluck('id'));
        $roleModels['admin']->privileges()->sync($allPrivileges->pluck('id'));
        $roleModels['owner']->privileges()->sync($allPrivileges->pluck('id'));
        $roleModels['vendor']->privileges()->sync($allPrivileges->pluck('id'));

        // Manager gets branch operations privileges
        // Manager gets full branch, catalog, purchase, account, staff & report operations
        $managerPrivs = Privilege::whereIn('slug', [
            'branches.manage', 'branches.switch',
            'pos.access', 'pos.sell', 'pos.discount', 'pos.due',
            'sales.view', 'sales.return',
            'products.view', 'products.manage',
            'purchases.manage', 'purchases.return', 'purchases.order',
            'expenses.manage',
            'accounts.manage',
            'staff.manage',
            'payroll.manage',
            'reports.view',
            'inventory.transfer', 'inventory.wastage',
        ])->pluck('id');
        $roleModels['manager']->privileges()->sync($managerPrivs);

        // Cashier gets POS counter and due collection privileges only
        $cashierPrivs = Privilege::whereIn('slug', [
            'pos.access', 'pos.sell', 'pos.due', 'sales.view',
        ])->pluck('id');
        $roleModels['cashier']->privileges()->sync($cashierPrivs);

        // ========================================================
        // 4. BRANCHES SETUP
        // ========================================================
        $mainBranch = Branch::firstOrCreate(
            ['code' => 'BR-01'],
            [
                'name' => 'মেসার্স মদিনা জেনারেল স্টোর (কাওরান বাজার মেইন শাখা)',
                'phone' => '01711111111',
                'email' => 'kawran@madina.test',
                'address' => 'দোকান নং ১২, কাওরান বাজার, ঢাকা-১২১৫',
                'is_main' => true,
                'status' => 'active',
            ]
        );

        $branch2 = Branch::firstOrCreate(
            ['code' => 'BR-02'],
            [
                'name' => 'মেসার্স মদিনা জেনারেল স্টোর (ধানমন্ডি শাখা)',
                'phone' => '01722222222',
                'email' => 'dhanmondi@madina.test',
                'address' => 'রোড ৪/এ, সাত মসজিদ রোড, ধানমন্ডি, ঢাকা',
                'is_main' => false,
                'status' => 'active',
            ]
        );

        // ========================================================
        // 5. USER ACCOUNTS
        // ========================================================
        //
        // The five demo accounts below all share the password "password123".
        // They are documented in the README as local-development logins, but
        // nothing stopped `composer setup` (which runs `db:seed --force`) from
        // creating them on a live server — handing out a super-admin login
        // whose password is published.
        //
        // So: seed them only where that is the point, and require explicit
        // credentials everywhere else.
        if ($this->shouldSeedDemoAccounts()) {
            $this->seedDemoAccounts($roleModels, $mainBranch);
        } elseif (User::query()->exists()) {
            // A production re-seed should never touch existing logins.
            $this->command?->warn('Module1Seeder: demo accounts skipped (APP_ENV='.app()->environment().') and users already exist.');
        } else {
            $this->seedInitialAdmin($roleModels);
        }

        // ========================================================
        // 6. ACTIVE MONTHLY LICENSE (৳1,500/Month)
        // ========================================================
        License::firstOrCreate(
            ['license_key' => 'POS-BD-MADINA-2026'],
            [
                'client_name' => 'মেসার্স মদিনা জেনারেল স্টোর',
                'client_phone' => '01711111111',
                'monthly_fee' => 1500.00,
                'expires_at' => now()->addDays(30),
                'grace_period_days' => 2,
                'bkash_number' => '01711223344',
                'nagad_number' => '01811223344',
                'support_phone' => '01911223344',
                'support_whatsapp' => '8801911223344',
                'status' => 'active',
            ]
        );
    }

    /**
     * Demo accounts share one published password, so they belong only where
     * that is intentional: local dev, the test suite, and any environment
     * explicitly opting in via SEED_DEMO_ACCOUNTS=true (e.g. a demo server).
     */
    private function shouldSeedDemoAccounts(): bool
    {
        if (app()->environment(['local', 'development', 'testing'])) {
            return true;
        }

        return filter_var(config('seeding.demo_accounts'), FILTER_VALIDATE_BOOL);
    }

    /**
     * @param  array<string, Role>  $roleModels
     */
    private function seedDemoAccounts(array $roleModels, Branch $mainBranch): void
    {
        // Platform / software vendor admin
        $vendor = User::firstOrCreate(
            ['email' => 'vendor@grocery.test'],
            [
                'name' => 'Ventor Admin (ভেন্ডর অ্যাডমিন)',
                'phone' => '01700000000',
                'password' => Hash::make('password123'),
                'branch_id' => null,
            ]
        );
        if (! $vendor->hasRole('vendor')) {
            $vendor->assignRole($roleModels['vendor']);
        }

        $superAdmin = User::firstOrCreate(
            ['email' => 'superadmin@grocery.test'],
            [
                'name' => 'Super Admin',
                'phone' => '01700000000',
                'password' => Hash::make('password123'),
                'branch_id' => null,
            ]
        );
        if (! $superAdmin->hasRole('super-admin')) {
            $superAdmin->assignRole($roleModels['super-admin']);
        }

        // Store owner / business admin
        $admin = User::firstOrCreate(
            ['email' => 'admin@madina.test'],
            [
                'name' => 'মোঃ রফিকুল ইসলাম (মালিক)',
                'phone' => '01711111111',
                'password' => Hash::make('password123'),
                'branch_id' => null,
            ]
        );
        if (! $admin->hasRole('admin')) {
            $admin->assignRole($roleModels['admin']);
        }

        // Branch manager
        $manager = User::firstOrCreate(
            ['email' => 'manager@madina.test'],
            [
                'name' => 'তারেক মাহমুদ (ম্যানেজার)',
                'phone' => '01733333333',
                'password' => Hash::make('password123'),
                'branch_id' => $mainBranch->id,
            ]
        );
        if (! $manager->hasRole('manager')) {
            $manager->assignRole($roleModels['manager']);
        }

        // POS cashier
        $cashier = User::firstOrCreate(
            ['email' => 'cashier@madina.test'],
            [
                'name' => 'সুমন আহমেদ (ক্যাশিয়ার)',
                'phone' => '01811111111',
                'password' => Hash::make('password123'),
                'branch_id' => $mainBranch->id,
            ]
        );
        if (! $cashier->hasRole('cashier')) {
            $cashier->assignRole($roleModels['cashier']);
        }
    }

    /**
     * Outside local/testing, refuse to invent a password. The operator must
     * supply one, so a deployed install never ships with a published login.
     *
     * @param  array<string, Role>  $roleModels
     */
    private function seedInitialAdmin(array $roleModels): void
    {
        $email = config('seeding.admin.email');
        $password = config('seeding.admin.password');

        if (blank($email) || blank($password)) {
            throw new RuntimeException(
                'Refusing to create demo accounts (password: password123) in "'.app()->environment().'". '
                .'Set SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD to create the first admin, '
                .'or set SEED_DEMO_ACCOUNTS=true if this really is a demo environment.'
            );
        }

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => config('seeding.admin.name'),
                'phone' => config('seeding.admin.phone'),
                'password' => Hash::make($password),
                'branch_id' => null,
            ]
        );

        $admin->assignRole($roleModels['super-admin']);
    }
}
