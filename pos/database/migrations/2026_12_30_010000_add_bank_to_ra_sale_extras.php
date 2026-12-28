<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which of the shop's bank accounts a bulk sale was paid into. Empty means not chosen. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_sale_extras', 'bank_account_id')) Schema::table('ra_sale_extras', function (Blueprint $t) {
            $t->unsignedBigInteger('bank_account_id')->nullable()->index('ra_sale_extras_bank_idx');
            $t->unsignedBigInteger('bank_pence')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_sale_extras', 'bank_account_id')) Schema::table('ra_sale_extras', function (Blueprint $t) {
            $t->dropIndex('ra_sale_extras_bank_idx');
            $t->dropColumn(['bank_account_id', 'bank_pence']);
        });
    }
};
