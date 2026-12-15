<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Competitor gaps batch 4: additive tables only, safe to roll back.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_discount_limits', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->string('role', 20); $t->unsignedTinyInteger('max_percent');
            $t->unsignedBigInteger('updated_by')->nullable(); $t->timestamps();
            $t->unique(['ra_shop_id', 'role']);
        });
        Schema::create('ra_promo_codes', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->string('code', 30); $t->string('description', 160)->nullable();
            $t->string('kind', 10); // percent | amount (off each item)
            $t->unsignedInteger('value'); // percent, or pence off each unit
            $t->string('category', 100)->nullable(); // only products in this category, or every product
            $t->unsignedBigInteger('min_spend_pence')->default(0);
            $t->date('starts_on')->nullable(); $t->date('ends_on')->nullable();
            $t->unsignedInteger('max_uses')->nullable(); $t->unsignedInteger('uses')->default(0);
            $t->boolean('active')->default(true); $t->unsignedBigInteger('created_by'); $t->timestamps();
            $t->unique(['ra_shop_id', 'code']);
        });
        Schema::create('ra_sale_discounts', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id'); $t->unsignedBigInteger('ra_sale_id')->unique();
            $t->string('kind', 10); // manual | promo
            $t->unsignedBigInteger('ra_promo_code_id')->nullable(); $t->string('code', 30)->nullable();
            $t->unsignedTinyInteger('percent')->nullable(); $t->string('reason', 200)->nullable();
            $t->unsignedBigInteger('before_pence'); $t->unsignedBigInteger('discount_pence');
            $t->unsignedBigInteger('given_by'); $t->string('given_by_role', 20); $t->timestamps();
            $t->index(['ra_shop_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['ra_sale_discounts', 'ra_promo_codes', 'ra_discount_limits'] as $table) Schema::dropIfExists($table);
    }
};
