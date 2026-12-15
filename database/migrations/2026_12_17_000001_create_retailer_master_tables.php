<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Generic named counters (spec 007: retailer code). Rows are locked inside the caller's transaction.
        Schema::create('counters', function (Blueprint $table) {
            $table->string('name', 50)->primary();
            $table->unsignedBigInteger('value')->default(0);
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique(); // soft-deleted rows keep their name; the service reports the clash
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('retailers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('shop_name', 150)->index();
            $table->string('owner_name', 100)->nullable();
            $table->string('phone', 20)->unique(); // normalised 01XXXXXXXXX
            $table->string('address', 255)->nullable();
            $table->foreignId('area_id')->nullable()->constrained('areas')->index();
            $table->decimal('credit_limit', 14, 2)->default(0);
            $table->decimal('opening_due', 14, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retailers');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('counters');
    }
};
