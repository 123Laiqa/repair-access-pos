<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One-go list 4b (19 Dec call): separate mobile and WhatsApp numbers on customers, and WhatsApp promotions
// that the shop owner approves before each send. Additive only; rollback drops the new tables and columns.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_customers', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_customers', 'mobile')) $t->string('mobile', 40)->nullable();
            if (!Schema::hasColumn('ra_customers', 'whatsapp')) $t->string('whatsapp', 40)->nullable();
        });
        Schema::create('ra_whatsapp_promos', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id');
            $t->string('kind', 20); // promotion | discount | giveaway
            $t->string('title', 120); $t->string('offer', 600);
            $t->string('discount_code', 40)->nullable(); $t->unsignedBigInteger('ra_giveaway_id')->nullable();
            $t->string('status', 20)->default('draft'); // draft | approved | sending | sent | cancelled
            $t->unsignedInteger('audience')->default(0); $t->unsignedInteger('sent')->default(0);
            $t->unsignedInteger('skipped')->default(0); $t->unsignedInteger('failed')->default(0);
            $t->char('approved_hash', 64)->nullable();
            $t->unsignedBigInteger('created_by'); $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable(); $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        Schema::create('ra_whatsapp_promo_recipients', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_whatsapp_promo_id'); $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_customer_id'); $t->string('to_e164', 20);
            $t->string('status', 20)->default('pending'); // pending | sent | skipped | failed
            $t->string('wa_message_id', 120)->nullable(); $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->unique(['ra_whatsapp_promo_id', 'ra_customer_id'], 'ra_wa_promo_recipient_unique');
            $t->index(['ra_whatsapp_promo_id', 'status'], 'ra_wa_promo_recipient_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_whatsapp_promo_recipients');
        Schema::dropIfExists('ra_whatsapp_promos');
        Schema::table('ra_customers', function (Blueprint $t) {
            foreach (['mobile', 'whatsapp'] as $c) if (Schema::hasColumn('ra_customers', $c)) $t->dropColumn($c);
        });
    }
};
