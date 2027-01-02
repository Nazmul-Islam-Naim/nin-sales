<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 033-mobile-banking-and-cheques
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->enum('type', ['cash', 'bank', 'mobile'])->change();
        });
        foreach (['payments', 'supplier_payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('reference', 40)->nullable()->index();
            });
        }

        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->enum('direction', ['received', 'issued']);
            $table->foreignId('retailer_id')->nullable()->constrained('retailers');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->decimal('amount', 14, 2);
            $table->string('cheque_no', 30)->index();
            $table->string('bank_name', 100);
            $table->date('cheque_date');
            $table->foreignId('account_id')->nullable()->constrained('accounts');
            $table->enum('status', ['pending', 'cleared', 'bounced', 'cancelled'])->default('pending');
            $table->date('cleared_on')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments');
            $table->foreignId('supplier_payment_id')->nullable()->constrained('supplier_payments');
            $table->string('reason', 255)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['direction', 'status', 'cheque_date']);
        });
    }

    /** accounts.type keeps "mobile": narrowing it would fail on rows that use it. */
    public function down(): void
    {
        Schema::dropIfExists('cheques');
        foreach (['payments', 'supplier_payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['reference']);
                $table->dropColumn('reference');
            });
        }
    }
};
