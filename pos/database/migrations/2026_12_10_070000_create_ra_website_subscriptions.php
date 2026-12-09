<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Q-WEB-3: website renewal state per shop. Additive; shops without a row are never affected. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_website_subscriptions')) {
            Schema::create('ra_website_subscriptions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id')->unique();
                $t->string('status', 16)->default('active');      // active | past_due | suspended | cancelled
                $t->date('paid_until')->nullable();
                $t->timestamp('failed_at')->nullable();
                $t->timestamp('grace_ends_at')->nullable();
                $t->timestamp('suspended_at')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_website_subscription_events')) {
            Schema::create('ra_website_subscription_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id')->index();
                $t->string('from_status', 16)->nullable();
                $t->string('to_status', 16);
                $t->string('source', 16);                        // provider | super_admin | system
                $t->string('provider_event_id', 120)->nullable()->unique();
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_website_subscription_events');
        Schema::dropIfExists('ra_website_subscriptions');
    }
};
