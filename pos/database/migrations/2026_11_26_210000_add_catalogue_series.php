<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_device_series')) {
            Schema::create('ra_device_series', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->unsignedBigInteger('device_brand_id');
                $table->string('name', 100);
                $table->unique(['ra_shop_id', 'device_brand_id', 'name'], 'ra_series_brand_name');
            });
        }
        if (!Schema::hasColumn('ra_catalog_devices', 'series_id')) {
            Schema::table('ra_catalog_devices', function (Blueprint $table) {
                $table->foreignId('series_id')->nullable()->constrained('ra_device_series')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('ra_catalog_devices', fn (Blueprint $table) => $table->dropConstrainedForeignId('series_id'));
        Schema::dropIfExists('ra_device_series');
    }
};
