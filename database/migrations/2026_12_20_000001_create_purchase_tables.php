<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // counters table comes from the spec 007 migration (names: purchase, supplier_payment).
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_no', 30)->unique();
            $table->foreignId('supplier_id')->index()->constrained('suppliers');
            $table->date('purchase_date')->index();
            $table->string('supplier_invoice_no', 50)->nullable()->index();
            $table->decimal('subtotal', 14, 2);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->enum('status', ['active', 'void'])->default('active')->index();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->index()->constrained('purchases');
            $table->foreignId('product_unit_id')->constrained('product_units');
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('base_unit_cost', 14, 4);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->date('expiry_date')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_no', 30)->unique();
            $table->foreignId('supplier_id')->index()->constrained('suppliers');
            $table->foreignId('purchase_id')->nullable()->constrained('purchases');
            $table->decimal('amount', 14, 2);
            $table->foreignId('account_id')->constrained('accounts');
            $table->date('paid_on')->index();
            $table->enum('status', ['active', 'reversed'])->default('active')->index();
            $table->string('reverse_reason', 255)->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users');
            $table->timestamp('reversed_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
    }
};
