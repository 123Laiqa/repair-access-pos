<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The POS layout each shop picked, and the menu order it had in each layout. No row means the standard layout. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_shop_layouts')) return;
        Schema::create('ra_shop_layouts', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->string('layout', 24);
            $t->text('menus')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_layouts');
    }
};
