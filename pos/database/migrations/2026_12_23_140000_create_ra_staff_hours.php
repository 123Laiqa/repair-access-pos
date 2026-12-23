<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Staff hours and pay records. Additive; the staff-hours switch stays off until a shop turns it on.
return new class extends Migration
{
    private const FEATURES = ['staff-hours'];

    public function up(): void
    {
        Schema::create('ra_staff_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('user_id')->constrained('users');
            $t->dateTime('started_at');
            $t->dateTime('ended_at')->nullable();
            $t->dateTime('break_started_at')->nullable();   // set while on a break
            $t->unsignedInteger('break_seconds')->default(0); // finished breaks, unpaid
            $t->unsignedBigInteger('open_user_id')->nullable()->unique('ra_staff_shifts_one_open'); // user while open, null when closed: one open shift each
            $t->string('source', 12)->default('self'); // self, pin, manual
            $t->string('note', 200)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->dateTime('removed_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'started_at']);
            $t->index(['user_id', 'started_at']);
        });
        Schema::create('ra_staff_shift_edits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_staff_shift_id')->constrained('ra_staff_shifts');
            $t->unsignedBigInteger('actor_id');
            $t->string('action', 12); // added, changed, removed
            $t->text('before')->nullable();
            $t->text('after')->nullable();
            $t->string('reason', 200);
            $t->timestamps();
        });
        Schema::create('ra_staff_pay_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('user_id')->constrained('users');
            $t->unsignedInteger('hourly_pence');
            $t->date('starts_on');
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['user_id', 'starts_on']);
        });
        Schema::create('ra_staff_pay_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->date('from_date');
            $t->date('to_date');
            $t->string('status', 12)->default('open'); // open, cancelled
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['ra_shop_id', 'from_date', 'to_date']);
        });
        Schema::create('ra_staff_pay_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_staff_pay_run_id')->constrained('ra_staff_pay_runs');
            $t->foreignId('user_id')->constrained('users');
            $t->unsignedInteger('minutes');
            $t->unsignedInteger('unpriced_minutes')->default(0); // worked with no hourly rate set
            $t->bigInteger('hours_pence');
            $t->bigInteger('commission_pence')->default(0);
            $t->bigInteger('extra_pence')->default(0);
            $t->string('extra_note', 200)->nullable();
            $t->bigInteger('total_pence');
            $t->date('paid_on')->nullable();
            $t->string('paid_method', 20)->nullable();
            $t->string('paid_reference', 80)->nullable();
            $t->unsignedBigInteger('paid_recorded_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_staff_pay_run_id', 'user_id']);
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
        foreach (['ra_staff_pay_lines', 'ra_staff_pay_runs', 'ra_staff_pay_rates', 'ra_staff_shift_edits', 'ra_staff_shifts'] as $t) Schema::dropIfExists($t);
    }
};
