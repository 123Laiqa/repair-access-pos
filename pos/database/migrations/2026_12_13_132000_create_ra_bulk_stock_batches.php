<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trade POS Bulk Stock Add: one row per confirmed batch, so a repeated confirm never adds stock twice. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_bulk_stock_batches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('actor_id');
            $t->string('fingerprint', 64);
            $t->string('reason', 20);
            $t->unsignedInteger('row_count');
            $t->unsignedInteger('unit_count');
            $t->json('rows');
            $t->timestamp('created_at')->nullable();
            $t->index(['ra_shop_id', 'ra_branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_bulk_stock_batches');
    }
};
