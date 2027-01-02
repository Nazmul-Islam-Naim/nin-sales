<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// spec: 024-vat-and-tax-mode. The seeded rates are starting data only: a VAT consultant confirms them before a mode is switched on.
return new class extends Migration
{
    private const SEED = ['Standard' => '15.00', 'Trading stage' => '5.00', 'Wholesale' => '1.50', 'Zero' => '0.00', 'Exempt' => null];

    public function up(): void
    {
        Schema::create('vat_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->boolean('is_exempt')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('vat_rate_histories', function (Blueprint $table) { // insert-only
            $table->id();
            $table->foreignId('vat_category_id')->constrained('vat_categories')->restrictOnDelete();
            $table->decimal('rate', 5, 2);
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users'); // null = seeded
            $table->timestamp('created_at')->nullable();
            $table->unique(['vat_category_id', 'effective_from']);
        });
        foreach (self::SEED as $name => $rate) {
            $id = DB::table('vat_categories')->insertGetId(['name' => $name, 'is_exempt' => $rate === null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            if ($rate !== null) {
                DB::table('vat_rate_histories')->insert(['vat_category_id' => $id, 'rate' => $rate, 'effective_from' => '2000-01-01', 'created_at' => now()]);
            }
        }

        Schema::table('products', fn (Blueprint $t) => $t->foreign('vat_category_id')->references('id')->on('vat_categories')->restrictOnDelete());
        Schema::table('retailers', fn (Blueprint $t) => $t->string('bin', 20)->nullable());
        Schema::table('purchases', fn (Blueprint $t) => $t->enum('vat_mode_snapshot', ['off', 'registered', 'turnover'])->default('off'));
        Schema::table('supplier_returns', fn (Blueprint $t) => $t->decimal('vat_total', 14, 2)->default(0));
        Schema::table('supplier_return_items', fn (Blueprint $t) => $t->decimal('vat_amount', 14, 2)->default(0));
    }

    public function down(): void
    {
        Schema::table('supplier_return_items', fn (Blueprint $t) => $t->dropColumn('vat_amount'));
        Schema::table('supplier_returns', fn (Blueprint $t) => $t->dropColumn('vat_total'));
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('vat_mode_snapshot'));
        Schema::table('retailers', fn (Blueprint $t) => $t->dropColumn('bin'));
        Schema::table('products', fn (Blueprint $t) => $t->dropForeign(['vat_category_id']));
        Schema::dropIfExists('vat_rate_histories');
        Schema::dropIfExists('vat_categories');
    }
};
