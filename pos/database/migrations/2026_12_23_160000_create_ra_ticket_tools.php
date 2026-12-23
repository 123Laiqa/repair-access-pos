<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The shop's own ticket statuses, rush jobs, pins, timers, private comments and the price calculator settings. Additive; both switches stay off.
return new class extends Migration
{
    private const FEATURES = ['ticket-tools', 'repair-calculator'];

    public function up(): void
    {
        Schema::create('ra_ticket_statuses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('stage', 30); // the built-in repair stage this status belongs to
            $t->string('name', 40);
            $t->string('colour', 12);
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_main')->default(false); // the one shown when only the stage is known
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['ra_shop_id', 'position']);
        });
        Schema::create('ra_repair_extras', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_repair_id')->primary();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('ra_ticket_status_id')->nullable();
            $t->boolean('rush')->default(false);
            $t->dateTime('pinned_at')->nullable();
            $t->string('task_type', 20)->nullable();
            $t->timestamps();
        });
        Schema::create('ra_repair_times', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_repair_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->dateTime('started_at');
            $t->dateTime('stopped_at')->nullable();
            $t->index(['user_id', 'stopped_at']);
        });
        Schema::create('ra_repair_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_repair_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('body', 1000);
            $t->timestamps();
        });
        Schema::create('ra_repair_calculator_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->unsignedInteger('hour_pence')->default(3000);
            $t->unsignedInteger('markup_bps')->default(5000);
            $t->unsignedInteger('least_pence')->default(0);
            $t->boolean('add_vat')->default(false);
            $t->string('rounding', 8)->default('none');
            $t->timestamps();
        });
        if (Schema::hasTable('ra_feature_entitlements')) {
            foreach (self::FEATURES as $f) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => $f]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->whereIn('feature', self::FEATURES)->delete();
            DB::table('ra_feature_entitlements')->whereIn('feature', self::FEATURES)->delete();
        }
        foreach (['ra_repair_calculator_settings', 'ra_repair_comments', 'ra_repair_times', 'ra_repair_extras', 'ra_ticket_statuses'] as $t) Schema::dropIfExists($t);
    }
};
