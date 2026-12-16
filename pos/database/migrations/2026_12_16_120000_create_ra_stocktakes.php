<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_stocktakes')) Schema::create('ra_stocktakes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('name', 120);
            $t->string('status', 12)->default('open'); // open | posted | cancelled
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('summary')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_branch_id', 'status'], 'ra_stocktakes_scope_idx');
        });
        if (!Schema::hasTable('ra_stocktake_lines')) Schema::create('ra_stocktake_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_stocktake_id');
            $t->unsignedBigInteger('ra_product_id');
            $t->unsignedInteger('counted_quantity')->default(0);
            $t->integer('system_first');      // system quantity when this line was first counted
            $t->integer('system_at_count');   // system quantity when the count was last changed
            $t->timestamp('first_counted_at');
            $t->timestamp('counted_at');
            $t->unsignedBigInteger('counted_by');
            $t->timestamps();
            $t->unique(['ra_stocktake_id', 'ra_product_id'], 'ra_stocktake_line_unique');
        });
        if (!Schema::hasTable('ra_stocktake_serials')) Schema::create('ra_stocktake_serials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_stocktake_id');
            $t->unsignedBigInteger('ra_product_id')->nullable(); // null when the serial is not in this shop's stock
            $t->string('serial', 120);
            $t->unsignedBigInteger('scanned_by');
            $t->timestamps();
            $t->unique(['ra_stocktake_id', 'serial'], 'ra_stocktake_serial_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stocktake_serials');
        Schema::dropIfExists('ra_stocktake_lines');
        Schema::dropIfExists('ra_stocktakes');
    }
};
