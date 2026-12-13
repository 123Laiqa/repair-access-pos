<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Charging a trial shop's saved card when its free month ends. Additive and reversible. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_trial_signups') && !Schema::hasColumn('ra_trial_signups', 'payment_customer_ref')) {
            Schema::table('ra_trial_signups', fn (Blueprint $t) => $t->string('payment_customer_ref', 120)->nullable());
        }
        if (Schema::hasTable('ra_shop_plans') && !Schema::hasColumn('ra_shop_plans', 'next_charge_on')) {
            Schema::table('ra_shop_plans', function (Blueprint $t) {
                $t->string('payment_customer_ref', 120)->nullable();
                $t->date('next_charge_on')->nullable();      // null = first_charge_on
                $t->date('past_due_since')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->unsignedBigInteger('cancelled_by')->nullable();
                $t->string('card_ref', 120)->nullable();      // pending card-update session
            });
        }
        if (!Schema::hasTable('ra_shop_plan_charges')) Schema::create('ra_shop_plan_charges', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->date('period_start');                          // the plan's charge date this payment covers
            $t->unsignedInteger('amount_pence');
            $t->string('mode', 10);                            // test|live|simulated
            $t->string('status', 20)->default('pending');      // pending|processing|succeeded|failed|requires_action|abandoned
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('provider_ref', 120)->nullable();
            $t->string('last_error', 255)->nullable();
            $t->date('next_retry_on')->nullable();
            $t->timestamp('processing_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'period_start']);         // one payment per shop per period, whatever runs twice
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_plan_charges');
        if (Schema::hasTable('ra_shop_plans') && Schema::hasColumn('ra_shop_plans', 'next_charge_on')) {
            Schema::table('ra_shop_plans', fn (Blueprint $t) => $t->dropColumn(['payment_customer_ref', 'next_charge_on', 'past_due_since', 'cancelled_at', 'cancelled_by', 'card_ref']));
        }
        if (Schema::hasTable('ra_trial_signups') && Schema::hasColumn('ra_trial_signups', 'payment_customer_ref')) {
            Schema::table('ra_trial_signups', fn (Blueprint $t) => $t->dropColumn('payment_customer_ref'));
        }
    }
};
