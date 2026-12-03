<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes on the columns the app filters and sorts by most.
 *
 * Every report does a date-range scan, and every list screen orders by a
 * business date, so these are the highest-value indexes in the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['branch_id', 'sale_date'], 'sales_branch_date_idx');
            $table->index('sale_date', 'sales_sale_date_idx');
            $table->index('payment_status', 'sales_payment_status_idx');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->index('product_id', 'sale_items_product_idx');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->index(['branch_id', 'purchase_date'], 'purchases_branch_date_idx');
            $table->index('purchase_date', 'purchases_purchase_date_idx');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->index(['branch_id', 'expense_date'], 'expenses_branch_date_idx');
        });

        Schema::table('account_transactions', function (Blueprint $table) {
            $table->index(['reference_type', 'reference_id'], 'acct_tx_reference_idx');
            $table->index(['account_id', 'transaction_date'], 'acct_tx_account_date_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('status', 'products_status_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->index('status', 'customers_status_idx');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->index('status', 'suppliers_status_idx');
        });

        Schema::table('cash_registers', function (Blueprint $table) {
            $table->index(['branch_id', 'closing_date'], 'cash_registers_branch_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('sales_branch_date_idx');
            $table->dropIndex('sales_sale_date_idx');
            $table->dropIndex('sales_payment_status_idx');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropIndex('sale_items_product_idx');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex('purchases_branch_date_idx');
            $table->dropIndex('purchases_purchase_date_idx');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex('expenses_branch_date_idx');
        });

        Schema::table('account_transactions', function (Blueprint $table) {
            $table->dropIndex('acct_tx_reference_idx');
            $table->dropIndex('acct_tx_account_date_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_status_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_status_idx');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropIndex('suppliers_status_idx');
        });

        Schema::table('cash_registers', function (Blueprint $table) {
            $table->dropIndex('cash_registers_branch_date_idx');
        });
    }
};
