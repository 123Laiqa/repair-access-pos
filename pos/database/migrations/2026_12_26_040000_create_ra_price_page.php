<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One price page: separate Buy grades and Sell conditions, "Ask for quote" on Buy and Sell, and prices that wait for Go live.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ra_products', 'ra_sell_valuations'] as $table)
            if (!Schema::hasColumn($table, 'ask_quote')) Schema::table($table, fn (Blueprint $t) => $t->boolean('ask_quote')->default(false));
        // Where a condition stands on the Sell tab. Empty = not on it.
        if (!Schema::hasColumn('ra_trade_conditions', 'page_sort')) Schema::table('ra_trade_conditions', fn (Blueprint $t) => $t->unsignedSmallInteger('page_sort')->nullable());

        if (!Schema::hasTable('ra_buy_grades')) Schema::create('ra_buy_grades', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('name', 40);
            $t->char('name_key', 64);
            $t->string('standard', 12)->nullable();     // the name suggested prices come under
            $t->string('words', 500)->default('');
            $t->unsignedSmallInteger('page_sort')->nullable(); // empty = taken off the page, its prices are kept
            $t->timestamps();
            $t->unique(['ra_shop_id', 'name_key'], 'ra_buy_grades_name_uq');
        });
        // What customers read about a grade or condition for one device type, or one brand of it.
        if (!Schema::hasTable('ra_grade_words')) Schema::create('ra_grade_words', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('side', 4);                      // buy | sell
            $t->unsignedBigInteger('grade_id');         // ra_buy_grades.id | ra_trade_conditions.id
            $t->unsignedBigInteger('device_type_id');
            $t->unsignedBigInteger('device_brand_id')->default(0); // 0 = every brand of the type
            $t->string('words', 500);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'side', 'grade_id', 'device_type_id', 'device_brand_id'], 'ra_grade_words_uq');
        });
        // A repair column a shop added before any model has a price in it.
        if (!Schema::hasTable('ra_price_columns')) Schema::create('ra_price_columns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('device_brand_id');
            $t->string('name', 160);
            $t->char('name_key', 64);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'device_brand_id', 'name_key'], 'ra_price_columns_uq');
        });
        // Changed, not live yet.
        if (!Schema::hasTable('ra_price_changes')) Schema::create('ra_price_changes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('tab', 12);
            $t->char('cell_key', 64);
            $t->text('cell');                            // which price: device, repair or size + column + colour
            $t->unsignedInteger('price_pence')->nullable();
            $t->boolean('ask_quote')->default(false);
            $t->boolean('hidden')->default(false);
            $t->boolean('checked')->default(false);      // the shop said an odd price is right
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'tab', 'cell_key'], 'ra_price_changes_uq');
        });
        // One line for each shop that moved to the page, with what its names were before.
        if (!Schema::hasTable('ra_price_page_shops')) Schema::create('ra_price_page_shops', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->longText('before');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ra_price_page_shops', 'ra_price_changes', 'ra_price_columns', 'ra_grade_words', 'ra_buy_grades'] as $t) Schema::dropIfExists($t);
        if (Schema::hasColumn('ra_trade_conditions', 'page_sort')) Schema::table('ra_trade_conditions', fn (Blueprint $t) => $t->dropColumn('page_sort'));
        foreach (['ra_products', 'ra_sell_valuations'] as $table) if (Schema::hasColumn($table, 'ask_quote')) Schema::table($table, fn (Blueprint $t) => $t->dropColumn('ask_quote'));
    }
};
