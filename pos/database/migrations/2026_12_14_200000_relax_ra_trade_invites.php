<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trade POS invites, brief update 14 Dec: an email alone is enough, and an invite can be a link the trader shares
// (for example on WhatsApp) with no email at all; the owner completes what is missing during sign-up.
// Additive: the three columns become optional and a channel column records how the invite goes out.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_trade_invites')) return;
        Schema::table('ra_trade_invites', function (Blueprint $t) {
            $t->string('shop_name', 160)->nullable()->change();
            $t->string('owner_name', 100)->nullable()->change();
            $t->string('email', 190)->nullable()->change();
        });
        if (!Schema::hasColumn('ra_trade_invites', 'channel')) {
            Schema::table('ra_trade_invites', fn (Blueprint $t) => $t->string('channel', 12)->default('email'));   // email | share
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_trade_invites')) return;
        if (Schema::hasColumn('ra_trade_invites', 'channel')) Schema::table('ra_trade_invites', fn (Blueprint $t) => $t->dropColumn('channel'));
        // Columns stay nullable on rollback: making them required again would fail on share-link invites.
    }
};
