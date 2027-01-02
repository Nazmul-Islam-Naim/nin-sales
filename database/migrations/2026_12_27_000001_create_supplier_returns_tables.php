<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 30)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('purchase_id')->constrained('purchases');
            $table->date('return_date');
            $table->decimal('total', 14, 2);
            $table->enum('status', ['active', 'void'])->default('active');
            $table->string('reason', 255)->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['supplier_id', 'return_date']);
            $table->index('purchase_id');
        });

        Schema::create('supplier_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained('supplier_returns');
            $table->foreignId('purchase_item_id')->constrained('purchase_items');
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
            $table->index('purchase_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_return_items');
        Schema::dropIfExists('supplier_returns');
    }
};
