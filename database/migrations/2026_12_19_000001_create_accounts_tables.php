<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // counters table comes from the spec 007 migration.
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique(); // soft-deleted rows keep their name; the service checks case-insensitively
            $table->enum('type', ['cash', 'bank'])->index();
            $table->string('bank_name', 100)->nullable();
            $table->string('account_no', 40)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('account_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_no', 30)->unique();
            $table->foreignId('from_account_id')->index()->constrained('accounts');
            $table->foreignId('to_account_id')->index()->constrained('accounts');
            $table->decimal('amount', 14, 2);
            $table->date('transfer_date')->index();
            $table->enum('status', ['active', 'void'])->default('active')->index();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        // SQLite cannot add a CHECK after create; TransferService validates from <> to everywhere.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE account_transfers ADD CONSTRAINT account_transfers_distinct CHECK (from_account_id <> to_account_id)');
        }

        // Exactly one protected Cash account; idempotent.
        if (! DB::table('accounts')->where('type', 'cash')->exists()) {
            DB::table('accounts')->insert([
                'name' => 'Cash', 'type' => 'cash', 'opening_balance' => 0,
                'is_default' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_transfers');
        Schema::dropIfExists('accounts');
    }
};
