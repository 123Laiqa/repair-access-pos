<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_products', function (Blueprint $table) {
            if (!Schema::hasColumn('ra_products', 'trade_price_pence')) {
                $table->unsignedBigInteger('trade_price_pence')->nullable()->after('price_pence');
            }
            if (!Schema::hasColumn('ra_products', 'app_price_pence')) {
                $table->unsignedBigInteger('app_price_pence')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ra_products', function (Blueprint $table) {
            foreach (['trade_price_pence', 'app_price_pence'] as $column) {
                if (Schema::hasColumn('ra_products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
