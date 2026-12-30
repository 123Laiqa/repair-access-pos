<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone traders: their own makes, models, grades and places, the lowest number to keep and the trade price of each kind of phone,
 * what an order to a supplier says besides its lines, and what came off or was added on a supplier return. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_unit_details', 'spot')) Schema::table('ra_unit_details', fn (Blueprint $t) => $t->string('spot', 60)->nullable()); // the shop's own name for where it is
        foreach (['less_pence', 'plus_pence'] as $c) if (!Schema::hasColumn('ra_phone_returns', $c)) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->unsignedBigInteger($c)->nullable());
        if (!Schema::hasTable('ra_phone_kinds')) Schema::create('ra_phone_kinds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('scope', 8);           // low: make, model and size. trade: with type and grade too
            $t->char('kind', 20);
            $t->string('name', 250);
            $t->unsignedInteger('low_quantity')->nullable();
            $t->unsignedBigInteger('trade_pence')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'scope', 'kind'], 'ra_phone_kinds_unique');
        });
        if (!Schema::hasTable('ra_phone_order_papers')) Schema::create('ra_phone_order_papers', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_purchase_order_id')->primary();
            $t->unsignedBigInteger('ra_shop_id')->index('ra_phone_order_papers_shop_idx');
            $t->string('type', 40)->nullable();
            $t->date('ordered_on')->nullable();
            $t->char('currency', 3)->nullable();
            $t->unsignedBigInteger('rate_micro')->nullable();
            $t->unsignedBigInteger('discount_pence')->default(0);
            $t->string('vat', 8)->default('none');
            $t->string('delivery_note', 400)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        // Last, because its presence says that all of the above is there.
        if (!Schema::hasTable('ra_phone_names')) Schema::create('ra_phone_names', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('of', 8);              // make, model, grade or place
            $t->string('make', 80)->default('');
            $t->string('name', 80);
            $t->boolean('sells')->default(true); // a place phones can be sold from
            $t->boolean('off')->default(false);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'of', 'make', 'name'], 'ra_phone_names_unique');
        });
    }

    public function down(): void
    {
        foreach (['ra_phone_names', 'ra_phone_order_papers', 'ra_phone_kinds'] as $n) Schema::dropIfExists($n);
        foreach (['less_pence', 'plus_pence'] as $c) if (Schema::hasColumn('ra_phone_returns', $c)) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->dropColumn($c));
        if (Schema::hasColumn('ra_unit_details', 'spot')) Schema::table('ra_unit_details', fn (Blueprint $t) => $t->dropColumn('spot'));
    }
};
