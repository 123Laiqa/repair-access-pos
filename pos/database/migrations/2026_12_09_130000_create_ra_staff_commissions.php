<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Staff sales commissions. Additive; the staff-commissions switch stays off until a shop turns it on.
return new class extends Migration
{
    private const FEATURES = ['staff-commissions'];

    public function up(): void
    {
        Schema::create('ra_staff_commission_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('user_id')->nullable(); // null = shop default for every employee
            $t->unsignedInteger('rate_bps');                // 250 = 2.5% of the line before VAT
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['ra_shop_id', 'user_id', 'starts_at']);
        });
        Schema::create('ra_staff_commission_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('ra_sale_id');
            $t->unsignedBigInteger('ra_sale_line_id');
            $t->unsignedBigInteger('ra_sale_refund_id')->default(0); // 0 for sales; the refund for return adjustments (0, not NULL, so the unique key holds)
            $t->string('type', 12); // sale, return
            $t->bigInteger('basis_pence');      // line value before VAT (negative for returns)
            $t->unsignedInteger('rate_bps');    // rate in force when sold, kept for returns
            $t->bigInteger('commission_pence');
            $t->timestamp('earned_at');
            $t->timestamps();
            $t->unique(['ra_sale_line_id', 'type', 'ra_sale_refund_id'], 'ra_staff_comm_line_unique');
            $t->index(['ra_shop_id', 'earned_at']);
            $t->index(['ra_shop_id', 'user_id', 'earned_at']);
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
        Schema::dropIfExists('ra_staff_commission_lines');
        Schema::dropIfExists('ra_staff_commission_rules');
    }
};
