<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 022-staff-and-salary
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users');
            $table->string('name', 100);
            $table->string('phone', 20)->nullable();
            $table->string('designation', 60)->nullable();
            $table->decimal('monthly_salary', 14, 2);
            $table->date('joined_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->string('entry_no', 30)->unique();
            $table->foreignId('staff_id')->constrained('staff'); // covered by the composite index below
            $table->enum('type', ['salary', 'advance', 'bonus', 'deduction']);
            $table->char('for_month', 7); // YYYY-MM
            $table->decimal('amount', 14, 2);
            $table->foreignId('account_id')->nullable()->constrained('accounts'); // null only for a deduction
            $table->date('paid_on')->index();
            $table->enum('status', ['active', 'reversed'])->default('active');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('reversed_by')->nullable()->constrained('users');
            $table->timestamp('reversed_at')->nullable();
            $table->string('reverse_reason', 255)->nullable();
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['staff_id', 'for_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_payments');
        Schema::dropIfExists('staff');
    }
};
