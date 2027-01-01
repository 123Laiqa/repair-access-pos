<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_product_reviews', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('actor_id');
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('field', 20);
            $t->json('changes');
            $t->timestamp('applied_at')->nullable();
            $t->timestamp('undone_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'actor_id', 'applied_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_product_reviews');
    }
};
