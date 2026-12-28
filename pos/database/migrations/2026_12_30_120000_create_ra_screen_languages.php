<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The language each person sees on the phone pages, and the language of a customer's invoices. Nothing saved means English. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_screen_languages')) Schema::create('ra_screen_languages', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->primary();
            $t->string('language', 5);
            $t->timestamps();
        });
        if (Schema::hasTable('ra_trade_accounts') && !Schema::hasColumn('ra_trade_accounts', 'language')) Schema::table('ra_trade_accounts', fn (Blueprint $t) => $t->string('language', 5)->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_screen_languages');
        if (Schema::hasTable('ra_trade_accounts') && Schema::hasColumn('ra_trade_accounts', 'language')) Schema::table('ra_trade_accounts', fn (Blueprint $t) => $t->dropColumn('language'));
    }
};
