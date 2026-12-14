<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trade POS invited shops (14 Dec 2026, staging): a trader invites a retailer, who gets the core POS free. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_trade_invites')) Schema::create('ra_trade_invites', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id');
            $t->unsignedBigInteger('invited_by');
            $t->string('shop_name', 160);
            $t->string('owner_name', 100);
            $t->string('email', 190);
            $t->string('phone', 40)->nullable();
            $t->string('address', 255)->nullable();
            $t->string('city', 100)->nullable();
            $t->string('postcode', 20)->nullable();
            $t->string('status', 20)->default('sent');          // sent|accepted|cancelled
            $t->string('token_hash', 64)->nullable()->unique();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->unsignedInteger('send_count')->default(0);
            $t->timestamp('opened_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->unsignedBigInteger('ra_shop_id')->nullable();    // the shop created on acceptance
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->index(['trader_shop_id', 'status']);
            $t->index('email');
        });
        if (!Schema::hasTable('ra_trade_shop_links')) Schema::create('ra_trade_shop_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trader_shop_id');
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('invite_id')->nullable();
            $t->boolean('pos_enabled')->default(true);
            $t->timestamp('pos_changed_at')->nullable();
            $t->unsignedBigInteger('pos_changed_by')->nullable();
            $t->timestamps();
            $t->unique('ra_shop_id');                           // one inviting trader per shop (pending a multi-trader decision)
            $t->index('trader_shop_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_trade_shop_links');
        Schema::dropIfExists('ra_trade_invites');
    }
};
