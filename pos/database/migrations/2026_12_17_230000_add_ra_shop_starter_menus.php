<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which sidebar a shop uses (null keeps today's full menu) and, for trade shops, parts or devices. Additive only. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_shops') && !Schema::hasColumn('ra_shops', 'menu_style')) {
            Schema::table('ra_shops', function (Blueprint $t) {
                $t->string('menu_style', 16)->nullable();
                $t->string('trade_focus', 8)->nullable();
            });
        }
        if (Schema::hasTable('ra_trial_signups') && !Schema::hasColumn('ra_trial_signups', 'trade_focus')) {
            Schema::table('ra_trial_signups', fn (Blueprint $t) => $t->string('trade_focus', 8)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_trial_signups', 'trade_focus')) Schema::table('ra_trial_signups', fn (Blueprint $t) => $t->dropColumn('trade_focus'));
        if (Schema::hasColumn('ra_shops', 'menu_style')) Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn(['menu_style', 'trade_focus']));
    }
};
