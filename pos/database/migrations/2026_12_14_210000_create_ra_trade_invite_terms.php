<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Staging addendum 14 Dec: Super Admin decides, per trader, whether it may invite shops and at what core POS
// monthly price (free, discounted, standard or custom), and may override the price on one invite. The offer is
// kept on the invite and, once accepted, on the shop's trader link. Recording only: no plan row, no billing.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_trade_invite_terms')) Schema::create('ra_trade_invite_terms', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id')->unique();
            $t->boolean('invites_allowed')->default(true);
            $t->unsignedInteger('default_monthly_pence')->default(0);   // 0 = free
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (Schema::hasTable('ra_trade_invites') && !Schema::hasColumn('ra_trade_invites', 'offer_monthly_pence')) {
            Schema::table('ra_trade_invites', function (Blueprint $t) {
                $t->unsignedInteger('offer_monthly_pence')->nullable();   // null on older invites = free
                $t->string('offer_source', 12)->nullable();                // default | override
                $t->unsignedBigInteger('offer_set_by')->nullable();
                $t->timestamp('offer_set_at')->nullable();
            });
        }
        if (Schema::hasTable('ra_trade_shop_links') && !Schema::hasColumn('ra_trade_shop_links', 'core_monthly_pence')) {
            Schema::table('ra_trade_shop_links', function (Blueprint $t) {
                $t->unsignedInteger('core_monthly_pence')->nullable();    // the price the owner accepted
                $t->timestamp('core_terms_accepted_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_trade_shop_links') && Schema::hasColumn('ra_trade_shop_links', 'core_monthly_pence')) {
            Schema::table('ra_trade_shop_links', fn (Blueprint $t) => $t->dropColumn(['core_monthly_pence', 'core_terms_accepted_at']));
        }
        if (Schema::hasTable('ra_trade_invites') && Schema::hasColumn('ra_trade_invites', 'offer_monthly_pence')) {
            Schema::table('ra_trade_invites', fn (Blueprint $t) => $t->dropColumn(['offer_monthly_pence', 'offer_source', 'offer_set_by', 'offer_set_at']));
        }
        Schema::dropIfExists('ra_trade_invite_terms');
    }
};
