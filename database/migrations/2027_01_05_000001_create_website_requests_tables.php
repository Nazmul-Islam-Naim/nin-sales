<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 029-public-catalog-website
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 12)->unique(); // random: a running number would tell visitors how many requests come in
            $table->enum('type', ['order', 'quotation'])->default('order');
            $table->string('name', 100);
            $table->string('phone', 20)->index();
            $table->string('shop_name', 150)->nullable();
            $table->string('address', 300)->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('status', 20)->default('new')->index();
            $table->uuid('submit_token')->unique();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('website_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_request_id')->constrained('website_requests')->cascadeOnDelete();
            // A request never blocks editing a product: the snapshot below keeps the line readable.
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            $table->string('product_name', 150);
            $table->string('unit_name', 30);
            $table->decimal('qty', 14, 3);
            $table->decimal('mrp', 14, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_request_items');
        Schema::dropIfExists('website_requests');
    }
};
