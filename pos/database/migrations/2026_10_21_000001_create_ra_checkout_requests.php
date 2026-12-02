<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_checkout_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('token');
            $t->char('request_hash', 64);
            $t->foreignId('ra_sale_id')->nullable()->constrained('ra_sales')->nullOnDelete();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'token'], 'ra_checkout_shop_token_unique');
            $t->index(['ra_shop_id', 'ra_sale_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_checkout_requests');
    }
};
