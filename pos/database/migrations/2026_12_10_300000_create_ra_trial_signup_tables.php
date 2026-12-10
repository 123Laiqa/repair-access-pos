<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Free-trial signup journey and the plan record of each trial shop. Additive and reversible. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_trial_signups')) Schema::create('ra_trial_signups', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->string('email')->index();
            $t->string('owner_name', 100);
            $t->string('phone', 40)->nullable();
            $t->string('shop_name', 160);
            $t->string('business_mode', 10)->default('retail');
            $t->string('slug', 40);
            $t->string('password_hash');
            $t->string('status', 24)->default('pending_verification'); // pending_verification|verified|payment_ready|provisioned
            $t->string('verify_token_hash', 64)->nullable()->unique();
            $t->timestamp('verify_expires_at')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('terms_version', 20);
            $t->timestamp('terms_accepted_at')->nullable(); // nullable: MySQL strict mode rejects a NOT NULL timestamp without a default; always set by the app
            $t->unsignedInteger('monthly_pence');
            $t->date('first_charge_on')->nullable();
            $t->string('payment_gateway', 20)->nullable();
            $t->string('payment_ref', 120)->nullable()->index();
            $t->string('payment_method_ref', 120)->nullable();
            $t->string('payment_method_label', 60)->nullable();
            $t->timestamp('payment_confirmed_at')->nullable();
            $t->unsignedBigInteger('ra_shop_id')->nullable()->unique();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamp('provisioned_at')->nullable();
            $t->timestamp('welcome_sent_at')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_trial_events')) Schema::create('ra_trial_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_trial_signup_id')->index();
            $t->string('event_key', 160)->unique(); // provider/session id: a repeated event is ignored
            $t->string('type', 40);
            $t->timestamp('created_at')->nullable();
        });
        if (!Schema::hasTable('ra_shop_plans')) Schema::create('ra_shop_plans', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('plan', 30)->default('pos_monthly');
            $t->string('status', 20)->default('trialing');
            $t->unsignedInteger('monthly_pence');
            $t->date('trial_ends_on');
            $t->date('first_charge_on');
            $t->string('payment_gateway', 20);
            $t->string('payment_mode', 10)->default('test'); // test|simulated; live is refused in this release
            $t->string('payment_method_ref', 120)->nullable();
            $t->string('payment_method_label', 60)->nullable();
            $t->string('terms_version', 20);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_plans');
        Schema::dropIfExists('ra_trial_events');
        Schema::dropIfExists('ra_trial_signups');
    }
};
