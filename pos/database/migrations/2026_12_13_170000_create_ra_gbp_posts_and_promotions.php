<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SEO A3b: promotions approved by the owner and Google Business Profile posts (updates, offers, events).
// Approved posts wait with google_state not_connected until part B can send them. Checkout does not apply promotions yet.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_seo_promotions')) Schema::create('ra_seo_promotions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->string('rec_key', 60)->nullable();
            $t->string('title', 58);
            $t->string('offer_kind', 10);              // percent, amount, extra
            $t->unsignedInteger('value')->nullable();  // percent, or pence for amount
            $t->string('applies_to', 160);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('terms', 500)->nullable();
            $t->string('status', 12)->default('pending'); // pending, approved, rejected
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        if (!Schema::hasTable('ra_gbp_posts')) Schema::create('ra_gbp_posts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('type', 8);                     // update, offer, event
            $t->string('title', 58)->nullable();
            $t->text('body');                          // Google allows 1500 characters
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('coupon', 40)->nullable();
            $t->string('terms', 500)->nullable();
            $t->string('cta_type', 12)->nullable();    // LEARN_MORE, BOOK, ORDER, SHOP
            $t->string('cta_url', 255)->nullable();
            $t->unsignedBigInteger('ra_seo_promotion_id')->nullable();
            $t->unsignedBigInteger('media_id')->nullable();
            $t->string('status', 12)->default('pending'); // pending, approved, rejected
            $t->string('google_state', 16)->default('not_connected');
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_gbp_posts');
        Schema::dropIfExists('ra_seo_promotions');
    }
};
