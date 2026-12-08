<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Expiring, single-use repair pickup codes. Additive; the switch stays off until a shop turns it on.
return new class extends Migration
{
    private const FEATURES = ['repair-pickup-codes'];

    public function up(): void
    {
        Schema::create('ra_repair_pickup_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id');
            $t->char('code_hash', 64);
            $t->string('collector_name', 160);
            $t->timestamp('expires_at');
            $t->string('status', 16)->default('active'); // active, used, replaced, locked
            $t->unsignedTinyInteger('failed_attempts')->default(0);
            $t->unsignedBigInteger('issued_by');
            $t->unsignedBigInteger('used_by')->nullable();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_repair_id', 'status']);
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
        Schema::dropIfExists('ra_repair_pickup_codes');
    }
};
