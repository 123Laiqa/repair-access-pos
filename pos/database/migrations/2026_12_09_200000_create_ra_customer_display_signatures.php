<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Paired customer displays and signature requests tied to a repair quote version. Switch off by default.
return new class extends Migration
{
    private const FEATURES = ['customer-display-signatures'];

    public function up(): void
    {
        Schema::create('ra_customer_displays', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('name', 80);
            $t->char('pairing_code_hash', 64)->nullable();
            $t->timestamp('pairing_expires_at')->nullable();
            $t->char('device_token_hash', 64)->nullable()->unique();
            $t->timestamp('paired_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_branch_id']);
        });
        Schema::create('ra_signature_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_customer_display_id');
            $t->unsignedBigInteger('ra_repair_id');
            $t->unsignedBigInteger('ra_repair_quote_version_id');
            $t->unsignedInteger('quote_version');
            $t->unsignedBigInteger('amount_pence');
            $t->char('terms_sha256', 64);              // hash of exactly what the customer is shown
            $t->string('status', 16)->default('pending'); // pending, signed, cancelled, expired
            $t->timestamp('expires_at');
            $t->mediumText('signature_png')->nullable(); // data URI, PNG only
            $t->char('signature_sha256', 64)->nullable();
            $t->string('signed_name', 160)->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->unsignedBigInteger('requested_by');
            $t->unsignedBigInteger('cancelled_by')->nullable();
            $t->timestamps();
            $t->index(['ra_customer_display_id', 'status']);
            $t->index(['ra_shop_id', 'ra_repair_id']);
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
        Schema::dropIfExists('ra_signature_requests');
        Schema::dropIfExists('ra_customer_displays');
    }
};
