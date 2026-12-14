<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Staging brief 14 Dec (03:08): invite an existing POS shop as a supplier-only link, optional sponsored transfer
// (Super Admin permission per trader, off by default, plus the owner's separate opt-in), and the owner's switch back
// to direct Repair Access management. Additive; existing links become kind 'invited' (shops a trader set up).
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_trade_invite_terms') && !Schema::hasColumn('ra_trade_invite_terms', 'sponsored_transfers_allowed')) {
            Schema::table('ra_trade_invite_terms', fn (Blueprint $t) => $t->boolean('sponsored_transfers_allowed')->default(false));
        }
        if (Schema::hasTable('ra_trade_invites') && !Schema::hasColumn('ra_trade_invites', 'kind')) {
            Schema::table('ra_trade_invites', function (Blueprint $t) {
                $t->string('kind', 12)->default('new');                  // new | existing
                $t->unsignedBigInteger('target_shop_id')->nullable();    // the existing shop, for kind existing
                $t->boolean('sponsor_offered')->default(false);          // existing shop may opt in to sponsorship
                $t->index('target_shop_id');
            });
        }
        if (Schema::hasTable('ra_trade_shop_links') && !Schema::hasColumn('ra_trade_shop_links', 'kind')) {
            Schema::table('ra_trade_shop_links', function (Blueprint $t) {
                $t->string('kind', 12)->default('invited');              // invited | sponsored (trader till control) | supplier (none)
                $t->timestamp('sponsored_at')->nullable();
                $t->timestamp('direct_since')->nullable();               // owner switched back to direct management
                $t->unsignedBigInteger('direct_by')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_trade_shop_links') && Schema::hasColumn('ra_trade_shop_links', 'kind')) {
            Schema::table('ra_trade_shop_links', fn (Blueprint $t) => $t->dropColumn(['kind', 'sponsored_at', 'direct_since', 'direct_by']));
        }
        if (Schema::hasTable('ra_trade_invites') && Schema::hasColumn('ra_trade_invites', 'kind')) {
            Schema::table('ra_trade_invites', function (Blueprint $t) {
                $t->dropIndex(['target_shop_id']);
                $t->dropColumn(['kind', 'target_shop_id', 'sponsor_offered']);
            });
        }
        if (Schema::hasTable('ra_trade_invite_terms') && Schema::hasColumn('ra_trade_invite_terms', 'sponsored_transfers_allowed')) {
            Schema::table('ra_trade_invite_terms', fn (Blueprint $t) => $t->dropColumn('sponsored_transfers_allowed'));
        }
    }
};
