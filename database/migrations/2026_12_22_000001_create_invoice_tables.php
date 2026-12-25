<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Own counter table (the old `counters` table stays for purchases). '' = no fiscal year, because unique indexes ignore NULL.
        Schema::create('number_counters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('fiscal_year', 9)->default('');
            $table->unsignedInteger('last_value')->default(0);
            $table->unique(['name', 'fiscal_year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 30)->unique();
            $table->string('fiscal_year', 9)->nullable();
            $table->unsignedInteger('serial');
            $table->foreignId('retailer_id')->constrained('retailers');
            $table->dateTime('invoice_date');
            $table->enum('source', ['order', 'pos'])->default('order');
            $table->decimal('subtotal', 14, 2);
            $table->enum('discount_type', ['amount', 'percent'])->nullable();
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('due_before', 14, 2)->default(0);
            $table->decimal('credit_limit_snapshot', 14, 2)->default(0);
            $table->boolean('over_limit')->default(false);
            $table->enum('vat_mode_snapshot', ['off', 'registered', 'turnover'])->default('off');
            $table->boolean('prices_include_vat')->default(false);
            $table->enum('status', ['active', 'void'])->default('active');
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->unsignedInteger('print_count')->default(0);
            $table->string('note', 255)->nullable();
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['fiscal_year', 'serial']);
            $table->index(['retailer_id', 'invoice_date']);
            $table->index('status');
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->index()->constrained('invoices');
            $table->foreignId('product_unit_id')->index()->constrained('product_units');
            $table->foreignId('stock_lot_id')->nullable()->constrained('stock_lots');
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->decimal('list_price', 14, 2);
            $table->enum('price_source', ['default', 'manual']);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('mrp', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->string('vat_category_name', 60)->nullable();
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('cost_at_sale', 14, 4);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('number_counters');
    }
};
