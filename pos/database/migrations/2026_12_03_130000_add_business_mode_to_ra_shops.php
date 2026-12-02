<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shops', 'business_mode')) {
            Schema::table('ra_shops', function (Blueprint $table) {
                // retail = sells to the public; trade = sells to other businesses; both = trade and retail.
                $table->string('business_mode', 10)->default('retail');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shops', 'business_mode')) {
            Schema::table('ra_shops', fn (Blueprint $table) => $table->dropColumn('business_mode'));
        }
    }
};
