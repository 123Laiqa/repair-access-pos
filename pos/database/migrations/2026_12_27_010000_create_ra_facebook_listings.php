<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The words, price and photos for selling a phone on Facebook, one per stock item. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_facebook_listings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_product_id');
            $t->string('title', 100);
            $t->unsignedBigInteger('price_pence');      // the till or website price when it was written
            $t->string('condition', 20)->nullable();    // new, like_new, good, fair; empty when the POS doesn't say
            $t->text('words');
            $t->json('photos')->nullable();             // ra_design_jobs ids: the shop's own photos
            $t->dateTime('page_at')->nullable();        // on the pretend Page since
            $t->dateTime('listed_at')->nullable();      // the person says they put it on Marketplace
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_facebook_listings');
    }
};
