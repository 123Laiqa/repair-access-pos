<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone traders: bank details and terms changed for one sale only, a return agreed in another currency, less given back than was paid,
 * and accessories on a return. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['own_bank', 'own_terms'] as $c) if (!Schema::hasColumn('ra_sale_extras', $c)) Schema::table('ra_sale_extras', fn (Blueprint $t) => $t->text($c)->nullable()); // empty text prints nothing, null prints the shop's usual words
        if (!Schema::hasColumn('ra_phone_returns', 'currency')) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->char('currency', 3)->nullable());
        foreach (['rate_micro', 'currency_minor'] as $c) if (!Schema::hasColumn('ra_phone_returns', $c)) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->unsignedBigInteger($c)->nullable());
        if (!Schema::hasColumn('ra_phone_returns', 'other_count')) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->unsignedInteger('other_count')->nullable());
        if (!Schema::hasColumn('ra_phone_return_units', 'given_pence')) Schema::table('ra_phone_return_units', fn (Blueprint $t) => $t->unsignedBigInteger('given_pence')->nullable()); // when it is less than the price they paid
        // Last, because its presence says that all of the above is there.
        if (!Schema::hasTable('ra_phone_return_items')) Schema::create('ra_phone_return_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_phone_return_id')->index('ra_phone_return_items_return_idx');
            $t->unsignedBigInteger('ra_product_id');
            $t->string('name', 180);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('pence');            // for all of them
            $t->unsignedBigInteger('given_pence')->nullable();
            $t->unsignedBigInteger('ra_sale_id')->nullable();
            $t->unsignedBigInteger('ra_sale_return_id')->nullable();
            $t->string('place', 20)->nullable();        // in_stock or damaged
            $t->timestamps();
            $t->index('ra_shop_id', 'ra_phone_return_items_shop_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_phone_return_items');
        if (Schema::hasColumn('ra_phone_return_units', 'given_pence')) Schema::table('ra_phone_return_units', fn (Blueprint $t) => $t->dropColumn('given_pence'));
        foreach (['currency', 'rate_micro', 'currency_minor', 'other_count'] as $c) if (Schema::hasColumn('ra_phone_returns', $c)) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->dropColumn($c));
        foreach (['own_bank', 'own_terms'] as $c) if (Schema::hasColumn('ra_sale_extras', $c)) Schema::table('ra_sale_extras', fn (Blueprint $t) => $t->dropColumn($c));
    }
};
