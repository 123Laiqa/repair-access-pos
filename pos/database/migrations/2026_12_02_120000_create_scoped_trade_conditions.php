<?php

use App\Services\RaTradeConditions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_trade_conditions')) {
            Schema::create('ra_trade_conditions',function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->string('name',80);
                $t->char('name_key',64);
                $t->json('bullets');
                $t->boolean('active')->default(true);
                $t->string('scope_mode',12);
                $t->boolean('legacy_seeded')->default(false);
                $t->unsignedInteger('revision')->default(1);
                $t->timestamps();
                $t->unique(['ra_shop_id','name_key'],'ra_trade_cond_shop_name_uq');
            });
        }
        if (!Schema::hasTable('ra_trade_condition_scopes')) {
            Schema::create('ra_trade_condition_scopes',function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->foreignId('trade_condition_id')->constrained('ra_trade_conditions')->cascadeOnDelete();
                $t->string('scope_kind',10);
                $t->unsignedBigInteger('scope_id');
                $t->unique(['ra_shop_id','trade_condition_id','scope_kind','scope_id'],'ra_trade_cond_scope_uq');
                $t->index(['ra_shop_id','scope_kind','scope_id'],'ra_trade_cond_scope_target');
            });
        }
        foreach (['trade_condition_id','condition_variant_key','condition_review','condition_replacement_id'] as $column) {
            if (!Schema::hasColumn('ra_sell_valuations',$column)) {
                Schema::table('ra_sell_valuations',function (Blueprint $t) use ($column) {
                    if ($column==='condition_variant_key') $t->char($column,64)->nullable();
                    elseif ($column==='condition_review') $t->string($column,16)->nullable();
                    else $t->unsignedBigInteger($column)->nullable();
                });
            }
        }
        if (!Schema::hasIndex('ra_sell_valuations','ra_sell_shop_condition_variant_uq')) {
            Schema::table('ra_sell_valuations', fn(Blueprint $t)=>$t->unique(['ra_shop_id','condition_variant_key'],'ra_sell_shop_condition_variant_uq'));
        }
        if (!Schema::hasColumn('ra_catalog_buy_intakes','trade_valuation_id')) {
            Schema::table('ra_catalog_buy_intakes',fn(Blueprint $t)=>$t->unsignedBigInteger('trade_valuation_id')->nullable());
        }
        if (!Schema::hasColumn('ra_catalog_buy_intakes','trade_condition_name')) {
            Schema::table('ra_catalog_buy_intakes',fn(Blueprint $t)=>$t->string('trade_condition_name',80)->nullable());
        }
        app(RaTradeConditions::class)->backfillLegacy();
    }

    public function down(): void
    {
        if (DB::table('ra_trade_conditions')->where('legacy_seeded',false)->exists()
            || DB::table('ra_sell_valuations')->whereNotNull('condition_review')->exists()
            || DB::table('ra_catalog_buy_intakes')->whereNotNull('trade_valuation_id')->exists()) {
            throw new RuntimeException('Trade-in condition records are in use. Preserve the records and use a reviewed forward or restore procedure.');
        }
        // A scoped condition can be used by newly entered prices even when originally seeded.
        if (DB::table('ra_sell_valuations')->whereNotNull('trade_condition_id')->where('grade','')->exists()) {
            throw new RuntimeException('A condition-based valuation is in use. Restore or migrate it explicitly.');
        }
        Schema::table('ra_catalog_buy_intakes',fn(Blueprint $t)=>$t->dropColumn(['trade_valuation_id','trade_condition_name']));
        Schema::table('ra_sell_valuations',fn(Blueprint $t)=>$t->dropUnique('ra_sell_shop_condition_variant_uq'));
        Schema::table('ra_sell_valuations',fn(Blueprint $t)=>$t->dropColumn(['trade_condition_id','condition_variant_key','condition_review','condition_replacement_id']));
        Schema::dropIfExists('ra_trade_condition_scopes');
        Schema::dropIfExists('ra_trade_conditions');
    }
};
