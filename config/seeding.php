<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo accounts
    |--------------------------------------------------------------------------
    |
    | The seeders create five documented logins that all share the password
    | "password123". They are meant for local development and the test suite.
    |
    | Module1Seeder seeds them when the app runs in local/development/testing,
    | or when this flag is explicitly enabled — useful for a throwaway demo
    | server. Leaving it off anywhere else prevents a deployed install from
    | shipping with a published super-admin login.
    |
    */

    'demo_accounts' => env('SEED_DEMO_ACCOUNTS', false),

    /*
    |--------------------------------------------------------------------------
    | Initial admin (non-demo environments)
    |--------------------------------------------------------------------------
    |
    | Outside local/development/testing the seeder refuses to invent a password.
    | Set these to have it create the first super-admin on a fresh install
    | instead of failing with instructions.
    |
    */

    'admin' => [
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
        'name' => env('SEED_ADMIN_NAME', 'Administrator'),
        'phone' => env('SEED_ADMIN_PHONE', '01700000000'),
    ],

];
