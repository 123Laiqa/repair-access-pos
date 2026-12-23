<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Account tools and staff roles. Additive; both switches stay off.
return new class extends Migration
{
    private const FEATURES = ['account-tools', 'staff-roles'];

    public function up(): void
    {
        Schema::create('ra_staff_profiles', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->primary();
            $t->string('phone', 40)->nullable();
            $t->timestamps();
        });
        // Roles that must use two-step sign-in on top of owner and manager, who always must.
        Schema::create('ra_two_step_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('role', 20);
            $t->unsignedBigInteger('created_by');
            $t->dateTime('created_at');
            $t->unique(['ra_shop_id', 'role'], 'ra_two_step_rules_uq');
        });
        Schema::create('ra_repair_deposits', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->string('kind', 10); // fixed (pence) or percent (hundredths of a percent)
            $t->unsignedInteger('amount');
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
        });
        Schema::create('ra_staff_roles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('name', 60);
            $t->string('base_role', 20);
            $t->text('closed'); // areas switched off
            $t->timestamps();
            $t->unique(['ra_shop_id', 'name'], 'ra_staff_roles_uq');
        });
        Schema::create('ra_staff_role_users', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->primary();
            $t->foreignId('ra_staff_role_id')->constrained('ra_staff_roles');
        });
        Schema::table('ra_staff_commission_rules', fn (Blueprint $t) => $t->string('sale_type', 20)->nullable());
        if (Schema::hasTable('ra_feature_entitlements')) foreach (self::FEATURES as $f) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => $f]);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->whereIn('feature', self::FEATURES)->delete();
            DB::table('ra_feature_entitlements')->whereIn('feature', self::FEATURES)->delete();
        }
        // Without the column a rate for one type of sale would look like a rate for everything.
        DB::table('ra_staff_commission_rules')->whereNotNull('sale_type')->delete();
        Schema::table('ra_staff_commission_rules', fn (Blueprint $t) => $t->dropColumn('sale_type'));
        foreach (['ra_staff_role_users', 'ra_staff_roles', 'ra_repair_deposits', 'ra_two_step_rules', 'ra_staff_profiles'] as $t) Schema::dropIfExists($t);
    }
};
