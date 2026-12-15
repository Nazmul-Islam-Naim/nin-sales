<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('credit_note_no', 30)->unique();
            $table->foreignId('retailer_id')->constrained('retailers');
            $table->foreignId('invoice_id')->constrained('invoices');
            $table->date('note_date');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->enum('status', ['active', 'void'])->default('active');
            $table->string('reason', 255)->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->dateTime('voided_at')->nullable();
            $table->unsignedInteger('print_count')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['retailer_id', 'note_date']);
            $table->index('invoice_id');
            $table->index('status');
        });

        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained('credit_notes');
            $table->foreignId('invoice_item_id')->constrained('invoice_items');
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->enum('restock', ['restock', 'damage'])->default('restock');
            $table->timestamps();
            $table->index('invoice_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
    }
};
