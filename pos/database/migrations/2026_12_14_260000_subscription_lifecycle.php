<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brief 14 Dec (03:39): 30 free days, £20 collected on day 8 in advance for days 31–60, refund on cancellation within
 * the first 30 days, renewals collected 10 days early and retried every 5 days, 30 days' notice after the trial.
 * Existing plans keep their schedule ('monthly_v1'); new direct shops get 'advance_v2'. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_shop_plans', function (Blueprint $t) {
            $t->string('schedule', 20)->default('monthly_v1');
            $t->date('started_on')->nullable();
            $t->date('next_period_start')->nullable();    // the service period the next collection pays for
            $t->timestamp('cancel_requested_at')->nullable();
            $t->date('cancel_effective_on')->nullable();  // no service period starting on or after this date is collected
            $t->date('access_until')->nullable();
            $t->string('pending_plan', 30)->nullable();   // core plan change, from pending_plan_from
            $t->date('pending_plan_from')->nullable();
        });
        Schema::table('ra_shop_plan_charges', function (Blueprint $t) {
            $t->date('collect_on')->nullable();
            $t->date('period_end')->nullable();
            $t->string('refund_status', 12)->nullable();  // pending | succeeded | failed
            $t->string('refund_ref', 120)->nullable();
            $t->unsignedInteger('refund_pence')->nullable();
            $t->timestamp('refunded_at')->nullable();
        });
        Schema::table('ra_platform_subscriptions', function (Blueprint $t) {
            $t->timestamp('cancel_requested_at')->nullable();
            $t->date('cancel_effective_on')->nullable();
            $t->unsignedBigInteger('cancel_requested_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ra_platform_subscriptions', fn (Blueprint $t) => $t->dropColumn(['cancel_requested_at', 'cancel_effective_on', 'cancel_requested_by']));
        Schema::table('ra_shop_plan_charges', fn (Blueprint $t) => $t->dropColumn(['collect_on', 'period_end', 'refund_status', 'refund_ref', 'refund_pence', 'refunded_at']));
        Schema::table('ra_shop_plans', fn (Blueprint $t) => $t->dropColumn(['schedule', 'started_on', 'next_period_start', 'cancel_requested_at', 'cancel_effective_on',
            'access_until', 'pending_plan', 'pending_plan_from']));
    }
};
