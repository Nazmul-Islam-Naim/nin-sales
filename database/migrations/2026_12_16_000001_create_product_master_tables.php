<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories');
            $table->string('name_bn', 100)->nullable();
            $table->string('name_en', 100)->unique(); // soft-deleted rows keep their name; the service reports the clash
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 50)->unique();
            $table->string('name_bn', 150)->nullable()->index();
            $table->string('name_en', 150)->index();
            $table->foreignId('category_id')->constrained('categories');
            $table->foreignId('brand_id')->nullable()->constrained('brands');
            $table->unsignedBigInteger('vat_category_id')->nullable(); // FK added by spec 024
            $table->decimal('avg_cost', 14, 4)->default(0);
            $table->decimal('min_stock', 14, 3)->default(0);
            $table->boolean('track_expiry')->default(false);
            $table->boolean('show_on_website')->default(true);
            $table->string('image_path')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->string('unit_name', 30);
            $table->decimal('qty_in_base', 14, 3)->default(1);
            $table->boolean('is_base')->default(false);
            $table->decimal('mrp', 14, 2);
            $table->decimal('wholesale_price', 14, 2);
            $table->string('barcode', 50)->nullable()->unique();
            $table->timestamps();
            $table->unique(['product_id', 'unit_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('products');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
