<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Research tools for shops (19 Dec, Taswar): each shop keeps its own Meta/TikTok app keys and account connection.
// Rows with no shop are Super Admin's. Additive: a nullable column on each table, and app keys unique per shop.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_research_apps') && !Schema::hasColumn('ra_research_apps', 'ra_shop_id')) {
            Schema::table('ra_research_apps', function (Blueprint $t) {
                $t->dropUnique('ra_research_apps_provider_unique');
            });
            Schema::table('ra_research_apps', function (Blueprint $t) {
                $t->unsignedBigInteger('ra_shop_id')->nullable()->after('provider');
                $t->index(['provider', 'ra_shop_id']);
            });
        }
        foreach (['ra_research_connections', 'ra_research_log'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'ra_shop_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('ra_shop_id')->nullable()->index());
            }
        }
    }

    public function down(): void
    {
        foreach (['ra_research_log', 'ra_research_connections'] as $table) {
            if (Schema::hasColumn($table, 'ra_shop_id')) Schema::table($table, fn (Blueprint $t) => $t->dropColumn('ra_shop_id'));
        }
        if (Schema::hasColumn('ra_research_apps', 'ra_shop_id')) {
            Schema::table('ra_research_apps', function (Blueprint $t) {
                $t->dropIndex(['provider', 'ra_shop_id']);
                $t->dropColumn('ra_shop_id');
            });
            Schema::table('ra_research_apps', fn (Blueprint $t) => $t->unique('provider'));
        }
    }
};
