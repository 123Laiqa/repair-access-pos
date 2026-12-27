<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A screen type the shop gave its own name still finds its trade prices.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_price_columns') && !Schema::hasColumn('ra_price_columns', 'screen_type')) Schema::table('ra_price_columns', fn (Blueprint $t) => $t->string('screen_type', 40)->nullable());
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_price_columns', 'screen_type')) Schema::table('ra_price_columns', fn (Blueprint $t) => $t->dropColumn('screen_type'));
    }
};
