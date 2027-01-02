<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 026-excel-import
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_logs', function (Blueprint $table) {
            $table->id();
            $table->enum('import_type', ['products', 'retailers', 'suppliers', 'opening_stock', 'retailer_due', 'supplier_due'])->index();
            $table->string('file_name', 150);
            $table->integer('total_rows')->default(0);
            $table->integer('success_rows')->default(0);
            $table->integer('failed_rows')->default(0);
            $table->string('error_file_path', 255)->nullable(); // private disk
            $table->string('file_path', 255)->nullable(); // private disk
            $table->enum('status', ['previewed', 'completed', 'failed'])->default('previewed')->index();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_logs');
    }
};
