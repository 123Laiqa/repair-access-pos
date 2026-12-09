<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 0104 bulk sales: a counter cart saved by one member of staff at one branch.
// Additive only. Rollback drops the table; sales are unaffected.
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_checkout_drafts')) return;
        Schema::create('ra_checkout_drafts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->string('label', 80)->nullable();
            $t->text('items');
            $t->unsignedInteger('line_count')->default(0);
            $t->string('status', 16)->default('open'); // open | posted | discarded
            $t->unsignedBigInteger('ra_sale_id')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status', 'user_id']);
            $t->index(['ra_shop_id', 'ra_branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_checkout_drafts');
    }
};
