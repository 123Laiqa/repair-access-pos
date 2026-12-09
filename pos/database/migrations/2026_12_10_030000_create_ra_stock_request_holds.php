<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Q-STK-3: approved stock-request quantities are held at the sending branch until dispatch, cancellation or expiry. Additive. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_stock_request_holds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_stock_request_id');
            $t->unsignedBigInteger('ra_branch_id'); // the sending branch
            $t->unsignedBigInteger('ra_product_id');
            $t->unsignedInteger('quantity');
            $t->string('status', 12)->default('held'); // held, consumed (dispatched), released
            $t->string('released_reason', 20)->nullable(); // cancelled, rejected, expired
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->unique(['ra_stock_request_id', 'ra_product_id'], 'ra_sr_holds_request_product');
            $t->index(['ra_shop_id', 'ra_branch_id', 'ra_product_id', 'status'], 'ra_sr_holds_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stock_request_holds');
    }
};
