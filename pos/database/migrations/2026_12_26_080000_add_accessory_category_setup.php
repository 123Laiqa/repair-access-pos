<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Accessories on the one price page: what a category goes with, and the shop's own order. Empty = the shop has not set it up here yet. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_catalog_categories', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_catalog_categories', 'goes_with')) $t->string('goes_with', 10)->nullable();
            if (!Schema::hasColumn('ra_catalog_categories', 'page_sort')) $t->unsignedInteger('page_sort')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['goes_with', 'page_sort'] as $c) if (Schema::hasColumn('ra_catalog_categories', $c)) Schema::table('ra_catalog_categories', fn (Blueprint $t) => $t->dropColumn($c));
    }
};
