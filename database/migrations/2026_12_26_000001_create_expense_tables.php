<?php

use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 80)->nullable();
            $table->string('name_en', 80)->unique();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no', 30)->unique();
            $table->foreignId('expense_category_id')->constrained('expense_categories'); // covered by the composite index below
            $table->foreignId('account_id')->index()->constrained('accounts');
            $table->decimal('amount', 14, 2);
            $table->date('expense_date')->index();
            $table->string('receipt_path', 255)->nullable();
            $table->unsignedBigInteger('recurring_expense_id')->nullable(); // table comes with spec REQ-021
            $table->unsignedBigInteger('delivery_id')->nullable()->unique(); // NULLs never collide; table comes with spec 019
            $table->string('note', 255)->nullable();
            $table->enum('status', ['active', 'void'])->default('active');
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['expense_category_id', 'expense_date']);
            $table->index(['recurring_expense_id', 'expense_date']);
        });

        (new ExpenseCategorySeeder)->run(); // a deployed install works after `migrate` alone
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
