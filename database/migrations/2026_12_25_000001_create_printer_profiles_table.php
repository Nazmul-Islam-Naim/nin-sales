<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->enum('paper', ['mm58', 'mm80', 'a4', 'custom'])->default('mm80');
            $table->unsignedSmallInteger('width_mm')->nullable();
            $table->decimal('font_size_pt', 4, 1)->default(10);
            $table->decimal('margin_mm', 4, 1)->default(2);
            $table->boolean('show_logo')->default(true);
            $table->string('footer_text', 255)->nullable();
            $table->unsignedTinyInteger('copies')->default(1);
            $table->json('visible_fields')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        // A fresh install must be able to print.
        DB::table('printer_profiles')->insert([
            'name' => 'Counter 80mm', 'paper' => 'mm80', 'font_size_pt' => 10, 'margin_mm' => 2, 'show_logo' => true, 'copies' => 1,
            'visible_fields' => json_encode(['previous_due', 'notes']), 'is_default' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_profiles');
    }
};
