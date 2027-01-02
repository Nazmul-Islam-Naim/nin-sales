<?php

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// spec: 031-credit-approval
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retailer_id')->constrained('retailers');
            $table->foreignId('requested_by')->constrained('users');
            $table->decimal('total', 14, 2);
            $table->decimal('credit_amount', 14, 2);
            $table->decimal('due_before', 14, 2);
            $table->decimal('credit_limit', 14, 2);
            $table->decimal('due_after', 14, 2);
            $table->string('note', 255)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'used', 'cancelled'])->default('pending');
            $table->date('valid_on');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
            $table->timestamps();
            $table->index(['status', 'valid_on']);
        });

        // RoleSeeder never touches roles the owner already has, so an installed shop's Manager gets the key here. A fresh install has no roles yet.
        $manager = DB::table('roles')->where('name', 'Manager')->where('is_system', true)->whereNull('deleted_at')->value('id');
        if ($manager) {
            [$bn, $en] = PermissionSeeder::KEYS['credit.approve'];
            DB::table('permissions')->updateOrInsert(['key' => 'credit.approve'], ['module' => 'credit', 'label_bn' => $bn, 'label_en' => $en]);
            DB::table('role_permission')->updateOrInsert(['role_id' => $manager, 'permission_id' => DB::table('permissions')->where('key', 'credit.approve')->value('id')]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_approvals');
    }
};
