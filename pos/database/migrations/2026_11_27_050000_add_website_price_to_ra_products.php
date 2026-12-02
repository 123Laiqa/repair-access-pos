<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_products', function (Blueprint $table) {
            $table->unsignedInteger('website_price_pence')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ra_products', function (Blueprint $table) {
            $table->dropColumn('website_price_pence');
        });
    }
};
