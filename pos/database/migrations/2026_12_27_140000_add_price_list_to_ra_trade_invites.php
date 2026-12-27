<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The price level a trader picks while inviting a shop, given to the shop's link when it accepts. Only adds an empty column. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_trade_invites') && !Schema::hasColumn('ra_trade_invites', 'price_list_id')) Schema::table('ra_trade_invites', fn (Blueprint $t) => $t->unsignedBigInteger('price_list_id')->nullable());
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_trade_invites', 'price_list_id')) Schema::table('ra_trade_invites', fn (Blueprint $t) => $t->dropColumn('price_list_id'));
    }
};
