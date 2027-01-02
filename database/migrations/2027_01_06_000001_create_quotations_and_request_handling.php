<?php

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// spec: 030-inbox-and-quotation
return new class extends Migration
{
    private const KEYS = ['inbox.manage', 'quotation.view', 'quotation.create'];

    public function up(): void
    {
        Schema::table('website_requests', function (Blueprint $table) {
            $table->foreignId('retailer_id')->nullable()->after('phone')->constrained('retailers');
            $table->foreignId('invoice_id')->nullable()->after('status')->constrained('invoices');
            $table->string('staff_note', 1000)->nullable()->after('invoice_id');
            $table->foreignId('handled_by')->nullable()->after('staff_note')->constrained('users');
            $table->timestamp('handled_at')->nullable()->after('handled_by');
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quotation_no', 20)->unique();
            $table->foreignId('website_request_id')->nullable()->constrained('website_requests');
            $table->foreignId('retailer_id')->constrained('retailers');
            $table->date('quotation_date')->index();
            $table->date('valid_until')->index();
            $table->decimal('subtotal', 14, 2);
            $table->enum('discount_type', ['amount', 'percent'])->nullable();
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->boolean('prices_include_vat')->default(false);
            $table->decimal('total', 14, 2);
            $table->string('note', 255)->nullable();
            $table->enum('status', ['open', 'ordered', 'cancelled'])->default('open')->index();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
            $table->string('idempotency_token', 64)->nullable()->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations');
            $table->foreignId('product_unit_id')->constrained('product_units');
            $table->decimal('quantity', 14, 3);
            $table->decimal('list_price', 14, 2);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('mrp', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
        });

        $this->grantToExistingRoles();
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::table('website_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('retailer_id');
            $table->dropConstrainedForeignId('invoice_id');
            $table->dropConstrainedForeignId('handled_by');
            $table->dropColumn(['staff_note', 'handled_at']);
        });
    }

    /** RoleSeeder never touches roles the owner already has, so an installed shop gets the new keys here. A fresh install has no roles yet. */
    private function grantToExistingRoles(): void
    {
        $roles = DB::table('roles')->whereIn('name', ['Manager', 'Sales'])->where('is_system', true)->whereNull('deleted_at')->pluck('id');
        if ($roles->isEmpty()) {
            return;
        }
        foreach (self::KEYS as $key) {
            [$bn, $en] = PermissionSeeder::KEYS[$key];
            DB::table('permissions')->updateOrInsert(['key' => $key], ['module' => explode('.', $key)[0], 'label_bn' => $bn, 'label_en' => $en]);
            $id = DB::table('permissions')->where('key', $key)->value('id');
            foreach ($roles as $role) {
                DB::table('role_permission')->updateOrInsert(['role_id' => $role, 'permission_id' => $id]);
            }
        }
    }
};
