<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ==========================================================
        // PURCHASE ORDERS (reorder / SR demand sheet)
        // Parity with grocery-pos-saas PurchaseOrder / PurchaseOrderItem
        // ==========================================================
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 100)->unique();                // e.g. PO-202611-0001
            $table->date('order_date');
            $table->enum('status', ['draft', 'sent_to_sr', 'converted', 'cancelled'])->default('draft');
            $table->integer('total_items')->default(0);
            $table->decimal('estimated_total', 12, 2)->default(0.00);
            $table->text('notes')->nullable();

            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->decimal('current_stock', 12, 2)->default(0.00);   // Snapshot when the order was raised
            $table->timestamps();
        });

        // ==========================================================
        // PURCHASE RETURNS (stock back to supplier)
        // Parity with grocery-pos-saas PurchaseReturn / PurchaseReturnItem
        // ==========================================================
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 100)->unique();               // e.g. PR-202611-0001
            $table->date('return_date');
            $table->decimal('total_quantity', 12, 2)->default(0.00);
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->decimal('refund_amount', 12, 2)->default(0.00);
            $table->decimal('due_deduction', 12, 2)->default(0.00);
            $table->enum('settlement_type', ['due_deduction', 'cash_refund', 'partial'])->default('due_deduction');
            $table->string('payment_method', 50)->nullable()->default('cash');
            $table->text('notes')->nullable();

            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('purchase_returns')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->string('reason')->nullable();                     // expired, damaged, wrong_item, poor_quality
            $table->timestamps();
        });

        // ==========================================================
        // STOCK TRANSFERS (inter-branch movement)
        // Parity with grocery-pos-saas StockTransfer / StockTransferItem
        // ==========================================================
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_no', 100)->unique();              // e.g. TR-202611-0001
            $table->date('dispatch_date');
            $table->date('receive_date')->nullable();
            $table->enum('status', ['dispatched', 'completed', 'cancelled'])->default('dispatched');
            $table->integer('total_items')->default(0);
            $table->decimal('total_quantity', 12, 2)->default(0.00);
            $table->decimal('total_cost', 12, 2)->default(0.00);
            $table->string('driver_name')->nullable();
            $table->string('driver_phone', 20)->nullable();
            $table->string('vehicle_no', 50)->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity_sent', 12, 2);
            $table->decimal('quantity_received', 12, 2)->nullable();
            $table->decimal('transit_damage', 12, 2)->default(0.00);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_cost', 12, 2);
            $table->timestamps();
        });

        // ==========================================================
        // STOCK WASTAGE (spoilage / damage / expiry)
        // Parity with grocery-pos-saas StockWastage / StockWastageItem
        // ==========================================================
        Schema::create('stock_wastages', function (Blueprint $table) {
            $table->id();
            $table->string('wastage_no', 100)->unique();               // e.g. WST-202611-0001
            $table->date('date');
            $table->decimal('total_quantity', 12, 2)->default(0.00);
            $table->decimal('total_cost', 12, 2)->default(0.00);       // Loss valued at purchase cost
            $table->enum('reason', [
                'rotten_perishable',
                'broken_damaged',
                'expired_no_return',
                'pest_damage',
                'internal_store_use',
                'other',
            ])->default('rotten_perishable');
            $table->text('notes')->nullable();

            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_wastage_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wastage_id')->constrained('stock_wastages')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_cost', 12, 2);
            $table->enum('reason', [
                'rotten_perishable',
                'broken_damaged',
                'expired_no_return',
                'pest_damage',
                'internal_store_use',
                'other',
            ])->default('rotten_perishable');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_wastage_items');
        Schema::dropIfExists('stock_wastages');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
