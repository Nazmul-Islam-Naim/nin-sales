<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_trips', function (Blueprint $table) {
            $table->id();
            $table->string('trip_no', 30)->unique();
            $table->date('trip_date')->index();
            $table->foreignId('driver_user_id')->nullable()->constrained('users');
            $table->string('driver_name', 100)->nullable();
            $table->string('vehicle_name', 60)->nullable();
            $table->string('vehicle_no', 30)->nullable();
            $table->enum('status', ['planned', 'on_the_way', 'completed'])->default('planned');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained('invoices');
            $table->enum('method', ['own', 'courier', 'pickup'])->default('own');
            $table->foreignId('trip_id')->nullable()->constrained('delivery_trips');
            $table->string('courier_name', 100)->nullable();
            $table->string('tracking_no', 60)->nullable();
            $table->decimal('courier_fee', 14, 2)->default(0);
            $table->enum('status', ['pending', 'packed', 'on_the_way', 'delivered', 'cancelled'])->default('pending')->index();
            $table->string('cancel_reason', 255)->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index('trip_id');
        });

        Schema::create('delivery_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('changed_by')->constrained('users');
            $table->dateTime('changed_at');
            $table->index('delivery_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_status_logs');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('delivery_trips');
    }
};
