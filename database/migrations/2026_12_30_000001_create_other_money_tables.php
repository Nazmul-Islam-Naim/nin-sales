<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 021-other-income-and-owner-money
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('other_incomes', function (Blueprint $table) {
            $table->id();
            $table->string('income_no', 30)->unique();
            $table->string('title', 120);
            $this->common($table, 'income_date');
        });

        Schema::create('owner_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('txn_no', 30)->unique();
            $table->enum('type', ['capital', 'withdrawal']);
            $this->common($table, 'txn_date');
        });
    }

    private function common(Blueprint $table, string $dateColumn): void
    {
        $table->foreignId('account_id')->constrained('accounts');
        $table->decimal('amount', 14, 2);
        $table->date($dateColumn)->index();
        $table->string('note', 255)->nullable();
        $table->enum('status', ['active', 'void'])->default('active')->index();
        $table->string('void_reason', 255)->nullable();
        $table->foreignId('voided_by')->nullable()->constrained('users');
        $table->timestamp('voided_at')->nullable();
        $table->foreignId('created_by')->constrained('users');
        $table->string('idempotency_token', 64)->nullable()->unique();
        $table->timestamps();
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_transactions');
        Schema::dropIfExists('other_incomes');
    }
};
