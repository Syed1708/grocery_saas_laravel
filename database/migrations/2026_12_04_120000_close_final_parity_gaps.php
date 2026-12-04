<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Closes the last column gaps found by the Prisma parity audit.
 *
 * `account_transactions.trx_code` and `loans.account_id` are not optional
 * niceties: LoanController already writes both, so creating or repaying a loan
 * currently fails with "Unknown column". This migration makes those working.
 *
 * The users.* columns mirror the blueprint schema but are intentionally left
 * unused by the app (session auth + tyro, not JWT).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('account_transactions', 'trx_code')) {
                $table->string('trx_code', 100)->nullable()->after('voucher_no');
            }
        });

        Schema::table('loans', function (Blueprint $table) {
            if (! Schema::hasColumn('loans', 'account_id')) {
                $table->foreignId('account_id')->nullable()->after('branch_id')
                    ->constrained('accounts')->nullOnDelete();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'profile_image')) {
                $table->string('profile_image')->nullable()->after('supervisor_pin');
            }
            if (! Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('profile_image');
            }
            if (! Schema::hasColumn('users', 'token_version')) {
                $table->integer('token_version')->default(0)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('account_transactions', function (Blueprint $table) {
            $table->dropColumn('trx_code');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('account_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['profile_image', 'is_active', 'token_version']);
        });
    }
};
