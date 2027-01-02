<?php

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// spec: 034-bank-reconciliation
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->json('statement_format')->nullable();
        });
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->string('file_name', 150);
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedInteger('line_count');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_id')->constrained('bank_statements')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts');
            $table->date('line_date');
            $table->string('description', 255)->default('');
            $table->string('reference', 100)->default('');
            $table->decimal('amount_in', 14, 2)->default(0);
            $table->decimal('amount_out', 14, 2)->default(0);
            $table->decimal('balance', 14, 2)->nullable();
            $table->unsignedInteger('position'); // oldest first inside one file
            $table->char('fingerprint', 64);
            $table->timestamps();
            $table->unique(['account_id', 'fingerprint']);
            $table->index(['account_id', 'line_date']);
        });
        Schema::create('bank_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_line_id')->constrained('bank_statement_lines')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts');
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->decimal('amount', 14, 2);
            $table->foreignId('matched_by')->constrained('users');
            $table->timestamps();
            $table->unique(['account_id', 'source_type', 'source_id']); // one entry, one bank line
        });

        // Installed shops get the key here, as in spec 032. A fresh install has no roles yet.
        $roles = DB::table('roles')->whereIn('name', ['Manager', 'Accountant'])->where('is_system', true)->whereNull('deleted_at')->pluck('id');
        if ($roles->isNotEmpty()) {
            [$bn, $en] = PermissionSeeder::KEYS['account.reconcile'];
            DB::table('permissions')->updateOrInsert(['key' => 'account.reconcile'], ['module' => 'account', 'label_bn' => $bn, 'label_en' => $en]);
            $key = DB::table('permissions')->where('key', 'account.reconcile')->value('id');
            $roles->each(fn ($id) => DB::table('role_permission')->updateOrInsert(['role_id' => $id, 'permission_id' => $key]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_matches');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('statement_format'));
    }
};
