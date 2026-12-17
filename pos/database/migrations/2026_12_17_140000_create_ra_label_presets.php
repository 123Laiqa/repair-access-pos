<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Remaining POS changes (17 Dec): custom label sizes in millimetres saved per printer. Additive; the built-in
// sizes keep working without this table.
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_label_presets')) return;
        Schema::create('ra_label_presets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('printer', 80);
            $t->string('name', 80);
            $t->string('page', 8); // roll or a4
            $t->string('orientation', 10)->default('portrait');
            $t->decimal('w_mm', 6, 1); $t->decimal('h_mm', 6, 1);
            $t->unsignedTinyInteger('cols')->default(1); $t->unsignedTinyInteger('rows')->default(1);
            $t->decimal('top_mm', 5, 1)->default(0); $t->decimal('left_mm', 5, 1)->default(0);
            $t->decimal('gapx_mm', 5, 1)->default(0); $t->decimal('gapy_mm', 5, 1)->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'printer', 'name'], 'ra_label_presets_shop_printer_name_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_label_presets');
    }
};
