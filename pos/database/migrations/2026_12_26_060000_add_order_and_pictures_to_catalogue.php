<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Manage device types, brands and models from the price page (26 Dec 2026): the shop's own order, launch year,
// what is shown, and the picture for a device type or brand. Additive: nothing changes until a shop saves something.
return new class extends Migration {
    public function up(): void
    {
        foreach (['ra_device_types', 'ra_device_brands'] as $table) {
            if (!Schema::hasColumn($table, 'on_page')) Schema::table($table, function (Blueprint $t) {
                $t->boolean('on_page')->default(true);
                $t->text('pictures')->nullable();
            });
        }
        if (!Schema::hasColumn('ra_catalog_devices', 'page_position')) Schema::table('ra_catalog_devices', function (Blueprint $t) {
            $t->unsignedSmallInteger('page_position')->nullable();
            $t->unsignedSmallInteger('release_year')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['ra_device_types', 'ra_device_brands'] as $table) Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['on_page', 'pictures']));
        Schema::table('ra_catalog_devices', fn (Blueprint $t) => $t->dropColumn(['page_position', 'release_year']));
    }
};
