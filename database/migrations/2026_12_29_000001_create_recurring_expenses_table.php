<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 020-recurring-expense · expenses.recurring_expense_id exists since spec 017
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->foreignId('expense_category_id')->constrained('expense_categories');
            $table->foreignId('account_id')->constrained('accounts');
            $table->decimal('amount', 14, 2);
            $table->unsignedTinyInteger('day_of_month'); // 1 to 28
            $table->char('last_paid_month', 7)->nullable(); // YYYY-MM
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_expenses');
    }
};
