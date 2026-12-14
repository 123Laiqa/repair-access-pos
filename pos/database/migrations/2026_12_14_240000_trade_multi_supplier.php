<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staging brief 14 Dec (03:39): several traders per retail shop (at most one of them manages the till),
 * Super Admin category exclusivity per link, and a per-trader switch-back permission. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_trade_shop_links', function (Blueprint $t) {
            $t->dropUnique(['ra_shop_id']);
        });
        Schema::table('ra_trade_shop_links', function (Blueprint $t) {
            $t->unique(['trader_shop_id', 'ra_shop_id'], 'ra_tsl_trader_shop_uq');
            $t->index('ra_shop_id', 'ra_tsl_shop_idx');
            $t->string('exclusive_lines', 60)->nullable();      // JSON list of part|accessory|device, set by Super Admin
            $t->unsignedBigInteger('exclusive_set_by')->nullable();
            $t->timestamp('exclusive_set_at')->nullable();
            $t->unsignedInteger('direct_monthly_pence')->nullable(); // price shown and confirmed when switching to direct
        });
        Schema::table('ra_trade_invite_terms', function (Blueprint $t) {
            $t->boolean('direct_switch_allowed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('ra_trade_invite_terms', fn (Blueprint $t) => $t->dropColumn('direct_switch_allowed'));
        Schema::table('ra_trade_shop_links', function (Blueprint $t) {
            $t->dropUnique('ra_tsl_trader_shop_uq');
            $t->dropIndex('ra_tsl_shop_idx');
            $t->dropColumn(['exclusive_lines', 'exclusive_set_by', 'exclusive_set_at', 'direct_monthly_pence']);
        });
        // The one-trader rule comes back only when no shop has two traders; otherwise a plain index is kept (no data is removed).
        $dupes = DB::table('ra_trade_shop_links')->select('ra_shop_id')->groupBy('ra_shop_id')->havingRaw('count(*) > 1')->exists();
        Schema::table('ra_trade_shop_links', fn (Blueprint $t) => $dupes ? $t->index('ra_shop_id') : $t->unique('ra_shop_id'));
    }
};
