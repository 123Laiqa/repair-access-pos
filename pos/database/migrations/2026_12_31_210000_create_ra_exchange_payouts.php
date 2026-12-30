<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where to pay a customer when the shop owes them on a Buy and Sell exchange. One short-lived row, encrypted, deleted once paid. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_exchange_payouts')) Schema::create('ra_exchange_payouts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('request_id')->unique('ra_exchange_payout_request');
            $t->text('details_encrypted');
            $t->timestamps();
            $t->index('created_at', 'ra_exchange_payout_age');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_exchange_payouts');
    }
};
