<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_no', 30)->unique();
            $table->foreignId('retailer_id')->constrained('retailers');
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
            $table->decimal('amount', 14, 2);
            $table->foreignId('account_id')->constrained('accounts');
            $table->date('paid_on');
            $table->enum('status', ['active', 'reversed'])->default('active');
            $table->string('reverse_reason', 255)->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users');
            $table->dateTime('reversed_at')->nullable();
            $table->unsignedInteger('print_count')->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['retailer_id', 'paid_on']);
            $table->index(['account_id', 'paid_on']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
