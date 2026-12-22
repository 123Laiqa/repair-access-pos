<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Message template approvals in the shop's own Meta account, and the PIN set when a new number is switched on. Additive only.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_whatsapp_numbers') || Schema::hasColumn('ra_whatsapp_numbers', 'templates')) return;
        Schema::table('ra_whatsapp_numbers', function (Blueprint $t) {
            $t->text('templates')->nullable();
            $t->dateTime('templates_checked_at')->nullable();
            $t->text('pin_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_whatsapp_numbers', 'templates')) Schema::table('ra_whatsapp_numbers', fn (Blueprint $t) => $t->dropColumn(['templates', 'templates_checked_at', 'pin_encrypted']));
    }
};
