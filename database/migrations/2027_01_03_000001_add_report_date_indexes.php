<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// spec: 027-reports, 028-dashboard (date-range reads over all retailers)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->index('invoice_date'));
        Schema::table('credit_notes', fn (Blueprint $t) => $t->index('note_date'));
        Schema::table('damages', fn (Blueprint $t) => $t->index('damage_date'));
        Schema::table('payments', fn (Blueprint $t) => $t->index('paid_on'));
        Schema::table('deliveries', fn (Blueprint $t) => $t->index(['status', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropIndex(['invoice_date']));
        Schema::table('credit_notes', fn (Blueprint $t) => $t->dropIndex(['note_date']));
        Schema::table('damages', fn (Blueprint $t) => $t->dropIndex(['damage_date']));
        Schema::table('payments', fn (Blueprint $t) => $t->dropIndex(['paid_on']));
        Schema::table('deliveries', fn (Blueprint $t) => $t->dropIndex(['status', 'created_at']));
    }
};
