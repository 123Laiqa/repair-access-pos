<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Buy and sell price sheet: which of a shop's conditions is which of the five, and the ready words a Super Admin approves.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_trade_conditions', 'standard')) {
            Schema::table('ra_trade_conditions', function (Blueprint $t) {
                $t->string('standard', 12)->nullable();
                $t->unique(['ra_shop_id', 'standard'], 'ra_trade_cond_shop_standard_uq');
            });
        }
        if (!Schema::hasTable('ra_condition_words')) {
            Schema::create('ra_condition_words', function (Blueprint $t) {
                $t->id();
                $t->string('standard', 12)->unique();
                $t->text('short');
                $t->text('detailed');
                $t->timestamp('approved_at')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_condition_words');
        if (Schema::hasColumn('ra_trade_conditions', 'standard')) {
            // The shop key needs an index of its own before the shared one goes (MySQL, MariaDB); the name key already is one.
            Schema::table('ra_trade_conditions', fn (Blueprint $t) => $t->dropUnique('ra_trade_cond_shop_standard_uq'));
            Schema::table('ra_trade_conditions', fn (Blueprint $t) => $t->dropColumn('standard'));
        }
    }
};
