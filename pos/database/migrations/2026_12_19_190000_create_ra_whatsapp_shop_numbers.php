<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Each shop's own WhatsApp Business number (Meta embedded sign-up) and the POS WhatsApp inbox. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_whatsapp_numbers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->string('waba_id', 40);
            $t->string('phone_number_id', 40)->unique();
            $t->string('display_phone', 40)->nullable();
            $t->string('status', 16)->default('connected'); // connected, disconnected
            $t->text('token_encrypted')->nullable();
            $t->unsignedBigInteger('connected_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_whatsapp_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->string('phone_e164', 20);
            $t->string('direction', 3); // in, out
            $t->text('body');
            $t->string('wa_message_id', 120)->nullable()->unique();
            $t->string('status', 16)->default('received'); // received, sent, failed
            $t->string('error', 200)->nullable();
            $t->unsignedBigInteger('sent_by')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'phone_e164', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_whatsapp_messages');
        Schema::dropIfExists('ra_whatsapp_numbers');
    }
};
