<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trade website: bulk repair bookings from an approved trade account. Additive, nullable columns. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_public_repair_requests')) return;
        Schema::table('ra_public_repair_requests', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_public_repair_requests', 'trade_buyer_id')) $t->unsignedBigInteger('trade_buyer_id')->nullable();
            if (!Schema::hasColumn('ra_public_repair_requests', 'batch_reference')) $t->string('batch_reference', 24)->nullable();
            if (!Schema::hasColumn('ra_public_repair_requests', 'device_identifier')) $t->string('device_identifier', 40)->nullable();
        });
        Schema::table('ra_public_repair_requests', function (Blueprint $t) {
            $t->index(['ra_shop_id', 'trade_buyer_id'], 'ra_prr_trade_buyer_idx');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_public_repair_requests')) return;
        Schema::table('ra_public_repair_requests', function (Blueprint $t) {
            $t->dropIndex('ra_prr_trade_buyer_idx');
            $t->dropColumn(['trade_buyer_id', 'batch_reference', 'device_identifier']);
        });
    }
};
