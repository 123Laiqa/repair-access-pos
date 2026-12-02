<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_stripe_stock_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_stripe_payment_attempt_id')
                ->constrained('ra_stripe_payment_attempts', 'id', 'ra_stripe_res_attempt_fk');
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('ra_product_id')->constrained('ra_products');
            $t->string('serial', 120)->nullable();
            $t->unsignedInteger('quantity');
            $t->string('status', 20)->default('reserved');
            $t->timestamp('expires_at');
            $t->timestamps();

            $t->unique(
                ['ra_stripe_payment_attempt_id', 'ra_product_id'],
                'ra_stripe_reservation_attempt_product_unique'
            );
            $t->index(
                ['ra_shop_id', 'ra_branch_id', 'ra_product_id', 'status'],
                'ra_stripe_reservation_stock_index'
            );
            $t->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stripe_stock_reservations');
    }
};
