<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial starts on delivery (owner's request, 18 Dec 2026). A plan can wait for its shop to be delivered: while
 * awaiting_delivery is true, nothing is collected and no trial countdown runs. A Super Admin sets the delivered date,
 * which becomes the first day of the trial. Additive only; existing plans are not held (default false).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_plans') || Schema::hasColumn('ra_shop_plans', 'awaiting_delivery')) return;
        Schema::table('ra_shop_plans', function (Blueprint $t) {
            $t->boolean('awaiting_delivery')->default(false);
            $t->date('delivered_on')->nullable();             // day 1 of the trial
            $t->timestamp('delivered_at')->nullable();        // when a Super Admin recorded it
            $t->unsignedBigInteger('delivered_by')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_shop_plans') || !Schema::hasColumn('ra_shop_plans', 'awaiting_delivery')) return;
        Schema::table('ra_shop_plans', fn (Blueprint $t) => $t->dropColumn(['awaiting_delivery', 'delivered_on', 'delivered_at', 'delivered_by']));
    }
};
