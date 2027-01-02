<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 023-cash-book-and-cash-count · insert-only
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->date('count_date')->index();
            $table->decimal('system_balance', 14, 2);
            $table->decimal('counted_balance', 14, 2);
            $table->decimal('difference', 14, 2); // counted - system
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at')->nullable();

            $table->unique(['account_id', 'count_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_counts');
    }
};
