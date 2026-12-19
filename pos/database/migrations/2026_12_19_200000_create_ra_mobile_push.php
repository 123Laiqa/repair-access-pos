<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Admin phone app: push tokens per signed-in phone and a log so each event is pushed once. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_mobile_push_tokens', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('token', 200)->unique();
            $t->string('platform', 10);
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_mobile_push_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('kind', 20); // repair, low_stock, trade_order
            $t->string('ref', 60);
            $t->unsignedInteger('sent')->default(0);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'kind', 'ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_mobile_push_log');
        Schema::dropIfExists('ra_mobile_push_tokens');
    }
};
