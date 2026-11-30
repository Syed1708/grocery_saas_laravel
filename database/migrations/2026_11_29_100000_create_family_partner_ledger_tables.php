<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ==========================================================
        // FAMILY BUSINESS & PARTNER EQUITY LEDGER
        // Parity with grocery-pos-saas Partner / PartnerTransaction /
        // PartnerRation / PartnerRationItem (single-shop variant).
        // ==========================================================

        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('relationship', ['father', 'uncle', 'brother', 'self', 'other'])->default('other');
            $table->string('phone', 20)->nullable();
            $table->string('nid_number', 50)->nullable();
            $table->decimal('equity_percent', 5, 2)->default(0.00);   // e.g. 33.33%
            $table->decimal('opening_capital', 12, 2)->default(0.00); // Initial capital injected
            $table->decimal('current_balance', 12, 2)->default(0.00); // Net equity / running balance
            $table->decimal('monthly_allowance', 10, 2)->default(0.00);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique('name');
        });

        Schema::create('partner_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('voucher_no', 100)->unique();             // e.g. VCH-DRW-2601
            $table->enum('type', [
                'cash_drawing',        // Cash taken from the drawer for personal use
                'bank_drawing',        // Bank transfer for personal use
                'capital_injection',   // Partner deposited personal money into the business
                'household_expense',   // Personal rent/utility/medical paid from the shop account
                'profit_distribution', // Monthly allowance / dividend paid out
            ]);
            $table->decimal('amount', 12, 2);
            $table->date('transaction_date');
            $table->string('payment_method', 50)->default('cash');
            $table->string('purpose')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('partner_rations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('ration_no', 100)->unique();              // e.g. RAT-2601
            $table->date('ration_date');
            $table->decimal('total_cost', 12, 2)->default(0.00);     // Valued strictly at purchase cost
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('partner_ration_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ration_id')->constrained('partner_rations')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 12, 2);                     // Product purchase cost at the moment of taking
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_ration_items');
        Schema::dropIfExists('partner_rations');
        Schema::dropIfExists('partner_transactions');
        Schema::dropIfExists('partners');
    }
};
