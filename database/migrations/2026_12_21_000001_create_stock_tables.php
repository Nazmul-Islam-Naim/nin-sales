<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->foreignId('purchase_item_id')->nullable()->constrained('purchase_items');
            $table->timestamps();
            $table->index(['product_id', 'expiry_date']);
            $table->unique(['product_id', 'expiry_date', 'purchase_item_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('stock_lot_id')->nullable()->constrained('stock_lots');
            $table->enum('type', ['opening', 'purchase', 'sale', 'sale_void', 'return_in', 'supplier_return', 'damage', 'adjustment', 'purchase_void']);
            $table->decimal('quantity', 14, 3);
            $table->string('ref_type', 40)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at')->nullable(); // insert-only: no updated_at
            $table->index(['product_id', 'created_at']);
            $table->index(['ref_type', 'ref_id']);
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->date('count_date');
            $table->foreignId('product_id')->constrained('products');
            $table->decimal('system_qty', 14, 3);
            $table->decimal('counted_qty', 14, 3);
            $table->decimal('difference', 14, 3);
            $table->string('reason', 255)->nullable();
            $table->boolean('adjusted')->default(false);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['product_id', 'count_date']);
        });

        Schema::create('damages', function (Blueprint $table) {
            $table->id();
            $table->date('damage_date');
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('stock_lot_id')->nullable()->constrained('stock_lots');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->enum('reason', ['broken', 'expired', 'lost', 'other']);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('credit_note_id')->nullable(); // FK added by spec 014
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('damages');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_lots');
    }
};
