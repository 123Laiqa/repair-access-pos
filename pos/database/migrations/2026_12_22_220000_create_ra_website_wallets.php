<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The shop's own choice of Apple Pay and Google Pay on its website payment page, and the Stripe setting that carries it. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_website_wallets')) return;
        Schema::create('ra_website_wallets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('mode', 10);
            $t->string('config_id', 100);
            $t->string('key_print', 64); // which Stripe account key the setting was made with; never the key itself
            $t->boolean('apple_pay');
            $t->boolean('google_pay');
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_website_wallets');
    }
};
