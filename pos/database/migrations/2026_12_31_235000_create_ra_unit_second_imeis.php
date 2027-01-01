<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The other IMEI of a phone with two, so either one finds it. Adds one table, changes nothing else. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_unit_second_imeis')) Schema::create('ra_unit_second_imeis', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_serial_unit_id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('imei', 20);
            $t->timestamp('created_at')->nullable();
            $t->unique(['ra_shop_id', 'imei'], 'ra_second_imei_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_unit_second_imeis');
    }
};
