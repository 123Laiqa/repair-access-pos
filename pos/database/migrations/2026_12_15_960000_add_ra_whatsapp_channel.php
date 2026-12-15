<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_sms_settings', function (Blueprint $t) {
            $t->string('channel', 12)->default('sms'); // sms | whatsapp
            $t->boolean('whatsapp_fallback_sms')->default(true);
        });
        Schema::table('ra_sms_outbox', function (Blueprint $t) {
            $t->string('channel', 12)->default('sms');
            $t->string('delivery_status', 20)->nullable(); // delivered | read | failed, from the provider's status updates
        });
        Schema::create('ra_whatsapp_opt_outs', function (Blueprint $t) {
            $t->id();
            $t->string('phone_e164', 20)->unique();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_whatsapp_opt_outs');
        Schema::table('ra_sms_outbox', fn (Blueprint $t) => $t->dropColumn(['channel', 'delivery_status']));
        Schema::table('ra_sms_settings', fn (Blueprint $t) => $t->dropColumn(['channel', 'whatsapp_fallback_sms']));
    }
};
