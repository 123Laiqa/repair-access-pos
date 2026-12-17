<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The exact trial terms and schedule each signup accepted (Dot, 17 Dec 2026: "dates already accepted must not silently
 * change"). A JSON snapshot on the signup, copied to the shop's plan. Additive and reversible; older rows stay null and
 * keep following the configured schedule.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach (['ra_trial_signups', 'ra_shop_plans'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'accepted_terms')) {
                Schema::table($table, fn (Blueprint $t) => $t->text('accepted_terms')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['ra_trial_signups', 'ra_shop_plans'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'accepted_terms')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('accepted_terms'));
            }
        }
    }
};
