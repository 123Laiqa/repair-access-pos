<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_retail_exchanges')) {
            Schema::create('ra_retail_exchanges', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $table->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
                $table->foreignId('original_sale_id')->constrained('ra_sales')->restrictOnDelete();
                $table->foreignId('ra_sale_return_id')->unique()->constrained('ra_sale_returns')->restrictOnDelete();
                $table->foreignId('replacement_sale_id')->unique()->constrained('ra_sales')->restrictOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('refunded_pence');
                $table->unsignedBigInteger('replacement_pence');
                $table->bigInteger('difference_pence');
                $table->json('snapshot');
                $table->char('snapshot_sha256', 64);
                $table->dateTime('created_at');
                $table->index(['ra_shop_id', 'ra_branch_id'], 'ra_exchange_scope_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_retail_exchanges');
    }
};
