<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Competitor gaps batch 6: automatic multibuy offers at the till. Additive; behind RA_MULTIBUY.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_multibuy_offers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->string('name', 80);
            $t->string('kind', 12); // free = buy X get Y free (cheapest free); bundle = X for a set price
            $t->unsignedSmallInteger('buy_qty'); $t->unsignedSmallInteger('free_qty')->default(0); $t->unsignedBigInteger('bundle_pence')->default(0);
            $t->unsignedBigInteger('ra_product_id')->nullable(); $t->string('category', 100)->nullable();
            $t->date('starts_on')->nullable(); $t->date('ends_on')->nullable();
            $t->boolean('stack_with_codes')->default(false); $t->boolean('active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
            $t->index(['ra_shop_id', 'active']);
        });
        Schema::create('ra_sale_multibuys', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_sale_id'); $t->unsignedBigInteger('ra_multibuy_offer_id');
            $t->string('name', 80); $t->unsignedInteger('groups'); $t->unsignedBigInteger('discount_pence'); $t->timestamps();
            $t->unique(['ra_sale_id', 'ra_multibuy_offer_id']);
            $t->index(['ra_shop_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_sale_multibuys');
        Schema::dropIfExists('ra_multibuy_offers');
    }
};
