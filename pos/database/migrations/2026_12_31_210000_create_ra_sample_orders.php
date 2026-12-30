<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Orders for the made-up samples on a shop's test website. Kept apart from website orders, so nothing that counts orders can count them. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_sample_orders')) Schema::create('ra_sample_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->uuid('request_key');
            $t->char('fingerprint', 64);
            $t->string('reference', 20)->unique('ra_sample_order_reference');
            $t->string('kind', 10); // buy or sell
            $t->string('customer_name', 160);
            $t->string('customer_email', 200);
            $t->string('customer_phone', 32);
            $t->text('details');
            $t->unsignedInteger('total_pence');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key'], 'ra_sample_order_key');
            $t->index('created_at', 'ra_sample_order_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_sample_orders');
    }
};
