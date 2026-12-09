<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** POS-05: optional Box number / Row number (text, leading zeros kept) per branch stock holding and per serialised device. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ra_stocks', 'ra_serial_units'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (!Schema::hasColumn($table, 'box_number')) $t->string('box_number', 40)->nullable();
                if (!Schema::hasColumn($table, 'row_number')) $t->string('row_number', 40)->nullable();
            });
        }
        Schema::table('ra_serial_units', function (Blueprint $t) { $t->index(['ra_shop_id', 'serial'], 'ra_serial_units_shop_serial_idx'); });
        Schema::table('ra_repairs', function (Blueprint $t) { $t->index(['ra_shop_id', 'imei_serial'], 'ra_repairs_shop_imei_idx'); });
    }

    public function down(): void
    {
        Schema::table('ra_repairs', fn (Blueprint $t) => $t->dropIndex('ra_repairs_shop_imei_idx'));
        Schema::table('ra_serial_units', fn (Blueprint $t) => $t->dropIndex('ra_serial_units_shop_serial_idx'));
        foreach (['ra_stocks', 'ra_serial_units'] as $table) Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['box_number', 'row_number']));
    }
};
