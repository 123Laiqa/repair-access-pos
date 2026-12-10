<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// DEL-2: per-channel collection/Royal Mail with fee payer, and Sell to Us by post. Both columns are nullable:
// null keeps the existing behaviour (collection on, delivery as configured, postal sell off).
return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_website_fulfilment', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_website_fulfilment', 'channel_methods')) $t->json('channel_methods')->nullable();
            if (!Schema::hasColumn('ra_website_fulfilment', 'sell_postal')) $t->json('sell_postal')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ra_website_fulfilment', function (Blueprint $t) {
            $t->dropColumn(['channel_methods', 'sell_postal']);
        });
    }
};
