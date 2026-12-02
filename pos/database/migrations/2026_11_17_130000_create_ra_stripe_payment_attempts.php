<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_stripe_payment_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('ra_sale_id')->nullable()->constrained('ra_sales')->nullOnDelete();

            $t->uuid('checkout_token');
            $t->char('request_hash', 64);
            $t->string('mode', 10);
            $t->string('stripe_payment_intent_id', 255)->nullable();
            $t->string('stripe_checkout_session_id', 255)->nullable();
            $t->unsignedBigInteger('amount_pence');
            $t->char('currency', 3)->default('gbp');
            $t->json('cart_snapshot');
            $t->string('status', 32)->default('initiating');
            $t->text('last_error')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();

            $t->unique(['ra_shop_id', 'checkout_token'], 'ra_stripe_shop_token_unique');
            $t->unique('stripe_payment_intent_id', 'ra_stripe_intent_unique');
            $t->unique('stripe_checkout_session_id', 'ra_stripe_session_unique');
            $t->index(['ra_shop_id', 'status']);
            $t->index(['ra_shop_id', 'ra_sale_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stripe_payment_attempts');
    }
};
