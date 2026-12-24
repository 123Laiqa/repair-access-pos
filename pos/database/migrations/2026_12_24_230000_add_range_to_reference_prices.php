<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One source can give a lowest and a highest price as well as the usual one (price_pence).
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ra_reference_prices', 'low_pence')) return;
        Schema::table('ra_reference_prices', function (Blueprint $t) {
            $t->unsignedBigInteger('low_pence')->nullable();
            $t->unsignedBigInteger('high_pence')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_reference_prices', 'low_pence')) Schema::table('ra_reference_prices', fn (Blueprint $t) => $t->dropColumn(['low_pence', 'high_pence']));
    }
};
