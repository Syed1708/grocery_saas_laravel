<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Field-level parity with the grocery-pos-saas Prisma schema.
 *
 * Every column is additive and nullable so existing rows, seeders and
 * forms keep working untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'description')) {
                $table->text('description')->nullable()->after('sku');
            }
            if (! Schema::hasColumn('products', 'bulk_unit_name')) {
                $table->string('bulk_unit_name', 100)->nullable()->after('alert_quantity');
            }
            if (! Schema::hasColumn('products', 'conversion_factor')) {
                $table->decimal('conversion_factor', 12, 2)->nullable()->default(1.00)->after('bulk_unit_name');
            }
        });

        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'image')) {
                $table->string('image')->nullable()->after('description');
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'type')) {
                $table->enum('type', ['walk_in', 'permanent'])->default('permanent')->after('phone');
            }
            if (! Schema::hasColumn('customers', 'village')) {
                $table->string('village')->nullable()->after('address');
            }
            if (! Schema::hasColumn('customers', 'district')) {
                $table->string('district')->nullable()->after('village');
            }
            // Null branch = shared across branches (walk-in customers).
            if (! Schema::hasColumn('customers', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('id')
                    ->constrained('branches')->nullOnDelete();
            }
        });

        Schema::table('suppliers', function (Blueprint $table) {
            if (! Schema::hasColumn('suppliers', 'village')) {
                $table->string('village')->nullable()->after('address');
            }
            if (! Schema::hasColumn('suppliers', 'district')) {
                $table->string('district')->nullable()->after('village');
            }
            if (! Schema::hasColumn('suppliers', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('id')
                    ->constrained('branches')->nullOnDelete();
            }
        });

        Schema::table('purchases', function (Blueprint $table) {
            if (! Schema::hasColumn('purchases', 'chalan_image_url')) {
                $table->text('chalan_image_url')->nullable()->after('chalan_no');
            }
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_items', 'billed_quantity')) {
                $table->decimal('billed_quantity', 12, 2)->default(0.00)->after('quantity');
            }
            if (! Schema::hasColumn('purchase_items', 'damaged_quantity')) {
                $table->decimal('damaged_quantity', 12, 2)->default(0.00)->after('billed_quantity');
            }
            if (! Schema::hasColumn('purchase_items', 'missing_quantity')) {
                $table->decimal('missing_quantity', 12, 2)->default(0.00)->after('damaged_quantity');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'supervisor_pin')) {
                $table->string('supervisor_pin')->nullable()->after('password');
            }
            if (! Schema::hasColumn('users', 'custom_permissions')) {
                $table->json('custom_permissions')->nullable()->after('supervisor_pin');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['description', 'bulk_unit_name', 'conversion_factor']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('image');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['type', 'village', 'district']);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['village', 'district']);
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('chalan_image_url');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropColumn(['billed_quantity', 'damaged_quantity', 'missing_quantity']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['supervisor_pin', 'custom_permissions']);
        });
    }
};
