<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Device diagnostics import: preview, match by IMEI/serial, then attach to a repair. Switch off by default.
return new class extends Migration
{
    private const FEATURES = ['repair-diagnostics'];

    public function up(): void
    {
        Schema::create('ra_diagnostic_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('uploaded_by');
            $t->char('report_sha256', 64);
            $t->string('source_name', 80)->nullable();
            $t->string('device_identifier', 120)->nullable(); // normalised IMEI or serial
            $t->string('device_model', 130)->nullable();
            $t->timestamp('tested_at')->nullable();
            $t->json('results');
            $t->unsignedSmallInteger('passed')->default(0);
            $t->unsignedSmallInteger('failed')->default(0);
            $t->unsignedSmallInteger('other')->default(0);
            $t->string('status', 16)->default('previewed'); // previewed, attached, discarded
            $t->unsignedBigInteger('matched_repair_id')->nullable();
            $t->unsignedBigInteger('attached_repair_id')->nullable();
            $t->boolean('identifier_mismatch_confirmed')->default(false);
            $t->unsignedBigInteger('attached_by')->nullable();
            $t->timestamp('attached_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'report_sha256']);
            $t->index(['ra_shop_id', 'attached_repair_id']);
            $t->index(['ra_shop_id', 'device_identifier']);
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
        Schema::dropIfExists('ra_diagnostic_imports');
    }
};
