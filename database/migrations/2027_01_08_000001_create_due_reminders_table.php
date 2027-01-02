<?php

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// spec: 032-due-reminders
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('due_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retailer_id')->constrained('retailers');
            $table->enum('channel', ['whatsapp', 'sms']);
            $table->string('phone', 20);
            $table->string('message', 500);
            $table->decimal('due_amount', 14, 2);
            $table->unsignedTinyInteger('parts')->default(1);
            $table->enum('status', ['opened', 'sending', 'sent', 'failed', 'unknown']);
            $table->string('response', 255)->nullable();
            $table->foreignId('sent_by')->constrained('users');
            $table->timestamps();
            $table->index(['retailer_id', 'created_at']);
        });

        // An installed shop's Manager gets the key here, as in spec 031. A fresh install has no roles yet.
        $manager = DB::table('roles')->where('name', 'Manager')->where('is_system', true)->whereNull('deleted_at')->value('id');
        if ($manager) {
            [$bn, $en] = PermissionSeeder::KEYS['reminder.send'];
            DB::table('permissions')->updateOrInsert(['key' => 'reminder.send'], ['module' => 'reminder', 'label_bn' => $bn, 'label_en' => $en]);
            DB::table('role_permission')->updateOrInsert(['role_id' => $manager, 'permission_id' => DB::table('permissions')->where('key', 'reminder.send')->value('id')]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('due_reminders');
    }
};
