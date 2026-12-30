<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Accessories by type, length and power (30 Dec 2026). Adds two tables and two empty columns; nothing a shop has is changed. */
return new class extends Migration
{
    public function up(): void
    {
        // A type or a length the shop named or took out of its table. col_key is '' for a type, or the column's key in a cable or charger table.
        if (!Schema::hasTable('ra_accessory_columns')) Schema::create('ra_accessory_columns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('category_id');
            $t->string('col_key', 60)->default('');
            $t->string('name', 60)->nullable();
            $t->boolean('is_on')->default(true);
            $t->boolean('for_tablets')->default(false);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'category_id', 'col_key'], 'ra_acol_unique');
        });
        // One press of "Sort them": where every item was before, so it can be undone.
        if (!Schema::hasTable('ra_accessory_sorts')) Schema::create('ra_accessory_sorts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedInteger('items')->default(0);
            $t->longText('was');
            $t->timestamp('undone_at')->nullable();
            $t->timestamps();
        });
        // The line and column the shop chose for a cable or a plug charger. Empty: read from its name.
        Schema::table('ra_catalog_product_details', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_catalog_product_details', 'box_row')) $t->string('box_row', 60)->nullable();
            if (!Schema::hasColumn('ra_catalog_product_details', 'box_col')) $t->string('box_col', 60)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['box_row', 'box_col'] as $c) if (Schema::hasColumn('ra_catalog_product_details', $c)) Schema::table('ra_catalog_product_details', fn (Blueprint $t) => $t->dropColumn($c));
        foreach (['ra_accessory_sorts', 'ra_accessory_columns'] as $t) Schema::dropIfExists($t);
    }
};
