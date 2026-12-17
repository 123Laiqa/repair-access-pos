<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Dot's 17 Dec brief: device catalogue details, reference price sources and rows, and the shop's
// Device Buying & Selling workspace (sell drafts, rules, logged runs with undo). Additive only.
// Seeds the proposed sources as "proposed" with no allowed uses; nothing is used until a Super Admin approves.
return new class extends Migration {
    private const FEATURE = 'device-pricing';

    public function up(): void
    {
        Schema::table('ra_master_catalogue', function (Blueprint $t) {
            $t->json('storage_options')->nullable();
            $t->json('colours')->nullable();
            $t->unsignedSmallInteger('release_year')->nullable();
            $t->timestamp('specs_checked_at')->nullable();
            $t->unsignedBigInteger('specs_checked_by')->nullable();
        });

        Schema::create('ra_reference_sources', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->string('name', 120);
            $t->string('url', 255)->nullable();
            $t->string('price_type', 20);
            $t->string('region', 8)->default('GB');
            $t->string('currency', 3)->default('GBP');
            $t->string('status', 12)->default('proposed');
            $t->json('allowed_uses')->nullable();
            $t->text('licence_note')->nullable();
            $t->unsignedBigInteger('licence_checked_by')->nullable();
            $t->timestamp('licence_checked_at')->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ra_reference_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id')->constrained('ra_reference_sources');
            $t->unsignedBigInteger('master_model_id')->nullable();
            $t->string('raw_brand', 100)->nullable();
            $t->string('raw_model', 150);
            $t->unsignedSmallInteger('storage_gb')->nullable();
            $t->string('grade', 40);
            $t->string('region', 8);
            $t->string('currency', 3);
            $t->string('price_type', 20);
            $t->unsignedBigInteger('price_pence');
            $t->string('link', 255)->nullable();
            $t->timestamp('observed_at');
            $t->string('entered_via', 10);
            $t->unsignedBigInteger('entered_by')->nullable();
            $t->string('match_status', 12);
            $t->string('review_status', 12)->default('pending');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['source_id', 'master_model_id', 'storage_gb', 'grade'], 'ra_ref_price_lookup');
            $t->index(['review_status', 'id'], 'ra_ref_price_review');
        });

        // A selling price saved before there is stock. Never listed anywhere by itself.
        Schema::create('ra_device_sell_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('device_id')->constrained('ra_catalog_devices');
            // 0 = any storage, '' = any colour, so the unique key also works on MySQL (NULLs never collide).
            $t->unsignedSmallInteger('storage_gb')->default(0);
            $t->string('colour', 80)->default('');
            $t->string('grade', 40);
            $t->unsignedBigInteger('price_pence');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'device_id', 'storage_gb', 'colour', 'grade'], 'ra_device_sell_price_key');
        });

        Schema::create('ra_device_price_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('side', 4);
            $t->foreignId('source_id')->constrained('ra_reference_sources');
            $t->json('brands')->nullable();
            $t->json('model_ids')->nullable();
            $t->string('adjust_type', 8)->default('percent');
            $t->integer('adjust_value')->default(0);
            $t->boolean('recurring')->default(false);
            $t->unsignedInteger('max_change_bps')->default(1000);
            $t->boolean('active')->default(true);
            $t->string('paused_reason', 160)->nullable();
            $t->timestamp('last_run_at')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['ra_shop_id', 'active']);
        });

        Schema::create('ra_device_price_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('rule_id')->nullable();
            $t->string('side', 4);
            $t->string('mode', 10);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->char('fingerprint', 64)->nullable();
            $t->unsignedInteger('applied_count')->default(0);
            $t->unsignedInteger('skipped_count')->default(0);
            $t->unsignedInteger('failed_count')->default(0);
            $t->longText('changes');
            $t->longText('skipped')->nullable();
            $t->timestamp('undone_at')->nullable();
            $t->unsignedBigInteger('undone_by')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'id']);
        });

        $now = now();
        foreach ([
            ['cex-cash', 'CeX (cash)', 'buyback_cash'],
            ['cex-voucher', 'CeX (voucher)', 'buyback_voucher'],
            ['mazuma-mobile', 'Mazuma Mobile', 'buyback_cash'],
            ['phone-warehouse', 'Phone Warehouse (name and site to confirm)', 'buyback_cash'],
            ['back-market', 'Back Market', 'retail_sale'],
            ['big-phone-warehouse', 'Big Phone Warehouse (name and site to confirm)', 'retail_sale'],
        ] as [$key, $name, $type]) {
            DB::table('ra_reference_sources')->insertOrIgnore(['key' => $key, 'name' => $name, 'price_type' => $type,
                'status' => 'proposed', 'allowed_uses' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        }

        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => self::FEATURE]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            if (Schema::hasTable('ra_feature_preferences')) DB::table('ra_feature_preferences')->where('feature', self::FEATURE)->delete();
            DB::table('ra_feature_entitlements')->where('feature', self::FEATURE)->delete();
        }
        Schema::dropIfExists('ra_device_price_runs');
        Schema::dropIfExists('ra_device_price_rules');
        Schema::dropIfExists('ra_device_sell_prices');
        Schema::dropIfExists('ra_reference_prices');
        Schema::dropIfExists('ra_reference_sources');
        Schema::table('ra_master_catalogue', function (Blueprint $t) {
            $t->dropColumn(['storage_options', 'colours', 'release_year', 'specs_checked_at', 'specs_checked_by']);
        });
    }
};
